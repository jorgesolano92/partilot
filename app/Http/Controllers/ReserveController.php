<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesLotteryDrawDateGuard;
use App\Mail\ReserveSavedToEntityManagerMail;
use App\Models\Entity;
use App\Models\Lottery;
use App\Models\Reserve;
use App\Rules\ValidCalendarDate;
use App\Services\CommunicationEmailService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReserveController extends Controller
{
    use \App\Http\Controllers\Concerns\AutoSelectsPanelScope;
    use HandlesLotteryDrawDateGuard;

    private function ensureCanManageReserves(): void
    {
        $user = auth()->user();
        if (! $user || (! $user->isSuperAdmin() && ! $user->isAdministration())) {
            abort(403, 'Solo la administración o superadministración puede crear, modificar o eliminar reservas.');
        }
    }

    /**
     * Normaliza números de lotería a 5 dígitos con ceros a la izquierda (ej. "04512").
     *
     * @param  array<int, string|int>  $numbers
     * @return array<int, string>
     */
    private function normalizeReservationNumbers(array $numbers): array
    {
        return array_values(array_map(
            fn ($n) => str_pad((string) intval($n), 5, '0', STR_PAD_LEFT),
            $numbers
        ));
    }

    /**
     * Mostrar lista de reservas
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        $filterAdministration = \App\Support\AdministrationListFilter::resolve($request, $user);
        $entityFilterIdRaw = $request->query('entity_id');
        $entityFilterId = $entityFilterIdRaw !== null && $entityFilterIdRaw !== ''
            ? (int) $entityFilterIdRaw
            : null;

        if ($entityFilterId !== null && ! $user->canAccessEntity((int) $entityFilterId)) {
            abort(403, 'No tienes permisos para gestionar esta entidad.');
        }

        $query = Reserve::with(['entity', 'lottery'])
            ->forUser($user);

        if ($filterAdministration) {
            $query->whereHas('entity', fn ($q) => $q->where('administration_id', $filterAdministration->id));
        }

        if ($entityFilterId !== null) {
            $query->where('entity_id', $entityFilterId);
        }

        $reserves = $query
            ->orderBy('created_at', 'desc')
            ->get();

        $filterEntity = $entityFilterId !== null
            ? Entity::forUser($user)->find($entityFilterId)
            : null;

        return view('reserves.index', compact(
            'reserves',
            'filterAdministration',
            'entityFilterId',
            'filterEntity'
        ));
    }

    /**
     * Mostrar formulario para crear reserva - Paso 1: Seleccionar entidad
     */
    public function create(Request $request)
    {
        $this->ensureCanManageReserves();

        if ($entity = \App\Support\PanelSelectionResolver::resolveEntity($request->user())) {
            return $this->showLotterySelectionAfterEntity($request, $entity);
        }

        $entityFromQuery = $this->resolveEntityFromQuery($request);
        if ($entityFromQuery) {
            return $this->showLotterySelectionAfterEntity($request, $entityFromQuery);
        }

        $entities = Entity::with(['administration', 'manager'])
            ->forUser(auth()->user())
            ->get();

        return view('reserves.add', compact('entities'));
    }

    /**
     * Entidad explícita vía ?entity_id= (acceso directo / filtro del listado).
     */
    private function resolveEntityFromQuery(Request $request): ?Entity
    {
        $entityIdRaw = $request->query('entity_id');
        if ($entityIdRaw === null || $entityIdRaw === '') {
            return null;
        }

        $entity = Entity::with(['administration', 'manager'])
            ->forUser($request->user())
            ->find((int) $entityIdRaw);

        if (! $entity) {
            return null;
        }

        if ((int) $entity->status !== 1) {
            return null;
        }

        return $entity;
    }

    /**
     * Guardar selección de entidad y mostrar formulario de sorteo - Paso 2
     */
    public function store_entity(Request $request)
    {
        $this->ensureCanManageReserves();

        $request->validate([
            'entity_id' => 'required|integer|exists:entities,id',
        ]);

        $entity = Entity::with(['administration', 'manager'])
            ->forUser(auth()->user())
            ->findOrFail($request->entity_id);

        if ($entity->status != 1) {
            return redirect()->back()->with('error', 'Solo se puede seleccionar una entidad activa.');
        }

        $request->session()->put('selected_entity', $entity);
        $request->session()->put('selected_entity_id', $entity->id);

        return $this->showLotterySelectionAfterEntity($request, $entity);
    }

    private function showLotterySelectionAfterEntity(Request $request, Entity $entity)
    {
        $this->putSelectedEntityInSession($request, $entity);
        $request->session()->forget(['selected_lottery', 'selected_lottery_id']);

        $lotteries = Lottery::where('status', 1)
            ->openForOperations()
            ->with(['lotteryType'])
            ->orderBy('draw_date', 'desc')
            ->get();

        return view('reserves.add_lottery', compact('lotteries', 'entity'));
    }

    /**
     * Guardar selección de entidad via AJAX
     */
    public function store_entity_ajax(Request $request)
    {
        $this->ensureCanManageReserves();

        $request->validate([
            'entity_id' => 'required|integer|exists:entities,id',
        ]);

        $entity = Entity::with(['administration', 'manager'])
            ->forUser(auth()->user())
            ->findOrFail($request->entity_id);

        if ($entity->status != 1) {
            return response()->json(['success' => false, 'message' => 'Solo se puede seleccionar una entidad activa.'], 422);
        }

        $request->session()->put('selected_entity', $entity);
        $request->session()->put('selected_entity_id', $entity->id);

        return response()->json(['success' => true]);
    }

    /**
     * Guardar selección de sorteo y mostrar formulario de datos - Paso 3
     */
    public function store_lottery(Request $request)
    {
        $this->ensureCanManageReserves();

        $request->validate([
            'lottery_id' => 'required|integer|exists:lotteries,id',
        ]);

        $entityId = $request->session()->get('selected_entity_id');
        if (! $entityId || ! auth()->user()->canAccessEntity((int) $entityId)) {
            return redirect()->route('reserves.create')
                ->with('error', 'Debe seleccionar una entidad válida antes de elegir el sorteo.');
        }

        $lottery = Lottery::with(['lotteryType'])->findOrFail($request->lottery_id);
        if ($response = $this->redirectIfLotteryDrawDateBlocked($lottery, 'reserves.create')) {
            return $response;
        }
        $request->session()->put('selected_lottery', $lottery);
        $request->session()->put('selected_lottery_id', $lottery->id);

        // Redirigir a la ruta GET donde está el formulario final
        return redirect()->route('reserves.add-information');
    }

    /**
     * Guardar selección de sorteo via AJAX
     */
    public function store_lottery_ajax(Request $request)
    {
        $this->ensureCanManageReserves();

        $request->validate([
            'lottery_id' => 'required|integer|exists:lotteries,id',
        ]);

        $entityId = $request->session()->get('selected_entity_id');
        if (! $entityId || ! auth()->user()->canAccessEntity((int) $entityId)) {
            return response()->json([
                'success' => false,
                'message' => 'Debe seleccionar una entidad válida antes de elegir el sorteo.',
            ], 422);
        }

        $lottery = Lottery::with(['lotteryType'])->findOrFail($request->lottery_id);
        if ($response = $this->jsonIfLotteryDrawDateBlocked($lottery)) {
            return $response;
        }
        $request->session()->put('selected_lottery', $lottery);
        $request->session()->put('selected_lottery_id', $lottery->id);

        return response()->json(['success' => true]);
    }

    /**
     * Validar que la suma de décimos reservados para cada número no exceda el máximo permitido
     *
     * @param  int|null  $excludeReserveId  (opcional, para edición)
     * @return array ['success' => bool, 'messages' => array]
     */
    private function validateReservationTickets(array $reservationNumbers, int $lotteryId, int $reservationTickets, $excludeReserveId = null)
    {
        $lottery = \App\Models\Lottery::with('lotteryType')->find($lotteryId);
        if (! $lottery || ! $lottery->lotteryType) {
            return [
                'success' => false,
                'messages' => ['No se encontró el sorteo o su tipo.'],
            ];
        }
        $series = $lottery->lotteryType->series;
        $maxTicketsPerNumber = $series * 10;
        $messages = [];
        $normalizedNumbers = $this->normalizeReservationNumbers($reservationNumbers);
        foreach ($normalizedNumbers as $number) {
            $unpadded = (string) intval($number);
            $intVal = intval($number);

            // Sumar todos los décimos reservados para este número en este sorteo (excluyendo canceladas)
            $query = Reserve::where('lottery_id', $lotteryId)
                ->where('status', '!=', 2)
                ->where(function ($q) use ($number, $unpadded, $intVal) {
                    $q->whereJsonContains('reservation_numbers', $number);
                    if ($unpadded !== $number) {
                        $q->orWhereJsonContains('reservation_numbers', $unpadded);
                    }
                    $q->orWhereJsonContains('reservation_numbers', $intVal);
                });
            if ($excludeReserveId) {
                $query->where('id', '!=', $excludeReserveId);
            }
            $alreadyReserved = $query->sum('reservation_tickets');
            // Si estamos editando, sumar los tickets de la reserva actual
            $totalAfter = $alreadyReserved + $reservationTickets;
            if ($totalAfter > $maxTicketsPerNumber) {
                $disponibles = max(0, $maxTicketsPerNumber - $alreadyReserved);
                $messages[] = "El número $number solo tiene $disponibles décimos disponibles para reservar en este sorteo.";
            }
        }

        return [
            'success' => count($messages) === 0,
            'messages' => $messages,
        ];
    }

    /**
     * @return array{success: bool, messages: string[]}
     */
    private function validateReservationTicketCap(int $reservationTickets): array
    {
        $maxTickets = (int) config('lottery.max_reservation_tickets', 0);
        if ($maxTickets > 0 && $reservationTickets > $maxTickets) {
            return [
                'success' => false,
                'messages' => ["El máximo de décimos por reserva es {$maxTickets}."],
            ];
        }

        return ['success' => true, 'messages' => []];
    }

    /**
     * Guardar reserva completa - Paso final
     */
    public function store_information(Request $request)
    {
        $this->ensureCanManageReserves();

        $validated = $request->validate([
            'reservation_numbers' => 'required|array|min:1',
            'reservation_numbers.*' => ['required', 'string', 'regex:/^\d{1,5}$/'],
            'reservation_amount' => 'required|numeric|min:0',
            'reservation_tickets' => 'required|integer|min:1',
        ], [
            'reservation_numbers.*.regex' => 'Cada número de la reserva debe tener como máximo 5 dígitos y solo números.',
        ]);
        $validated['reservation_numbers'] = $this->normalizeReservationNumbers($validated['reservation_numbers']);
        if (count($validated['reservation_numbers']) !== count(array_unique($validated['reservation_numbers']))) {
            return back()->withInput()->withErrors(['reservation_numbers.0' => 'No se puede repetir un número en la misma reserva.']);
        }
        $entityId = $request->session()->get('selected_entity_id');
        $lotteryId = $request->session()->get('selected_lottery_id');

        if (! $entityId || ! $lotteryId || ! auth()->user()->canAccessEntity((int) $entityId)) {
            return redirect()->route('reserves.create')
                ->with('error', 'Error: No se encontraron los datos de entidad o sorteo');
        }

        $entity = Entity::forUser(auth()->user())->findOrFail($entityId);
        $lottery = Lottery::with('lotteryType')->findOrFail($lotteryId);
        if ($response = $this->redirectIfLotteryDrawDateBlocked($lottery, 'reserves.create')) {
            return $response;
        }
        // Importe debe ser múltiplo del precio del décimo; siempre redondear al alza
        $ticketPrice = (float) $lottery->ticket_price;
        if ($ticketPrice > 0) {
            $ticketsFromAmount = (int) ceil($validated['reservation_amount'] / $ticketPrice);
            if ($ticketsFromAmount < 1) {
                $ticketsFromAmount = 1;
            }
            $validated['reservation_amount'] = round($ticketsFromAmount * $ticketPrice, 2);
            $validated['reservation_tickets'] = $ticketsFromAmount;
        }
        $capValidation = $this->validateReservationTicketCap((int) $validated['reservation_tickets']);
        if (! $capValidation['success']) {
            return redirect()->back()->withErrors($capValidation['messages'])->withInput();
        }
        // Mantener datos actualizados en sesión para la interfaz
        $request->session()->put('selected_entity', $entity);
        $request->session()->put('selected_lottery', $lottery);

        // Total de la reserva = importe por número × cantidad de números
        $totalTickets = count($validated['reservation_numbers']);
        $totalAmount = round($totalTickets * (float) $validated['reservation_amount'], 2);

        $reserveData = array_merge($validated, [
            'entity_id' => $entity->id,
            'lottery_id' => $lottery->id,
            'total_amount' => $totalAmount,
            'total_tickets' => $totalTickets,
            'status' => 1, // confirmada: la reserva la registra la administración
            'reservation_date' => now(),
            'expiration_date' => now()->addDays(7), // 7 días por defecto
        ]);

        $validationError = null;
        $reserve = DB::transaction(function () use ($lottery, $validated, $reserveData, &$validationError) {
            Lottery::where('id', $lottery->id)->lockForUpdate()->first();

            $validation = $this->validateReservationTickets(
                $validated['reservation_numbers'],
                $lottery->id,
                $validated['reservation_tickets']
            );
            if (! $validation['success']) {
                $validationError = $validation['messages'];
                return null;
            }

            return Reserve::create($reserveData);
        });

        if ($validationError !== null) {
            return redirect()->back()->withErrors($validationError)->withInput();
        }

        // Limpiar sesión
        $request->session()->forget(['selected_entity', 'selected_lottery', 'selected_entity_id', 'selected_lottery_id']);

        $amountFormatted = fmod((float) $reserve->reservation_amount, 1.0) === 0.0
            ? number_format((float) $reserve->reservation_amount, 0, ',', '.')
            : number_format((float) $reserve->reservation_amount, 2, ',', '.');

        return redirect()->route('reserves.index')
            ->with('reserve_created_modal', [
                'reserve_id' => $reserve->id,
                'entity_name' => $entity->name,
                'lottery_name' => $lottery->description ?: $lottery->name,
                'draw_date' => $lottery->draw_date ? $lottery->draw_date->format('d/m/Y') : '—',
                'numbers' => implode(' - ', $reserve->reservation_numbers ?? []),
                'amount' => $amountFormatted,
                'tickets' => (int) $reserve->reservation_tickets,
                'has_email' => (bool) ($entity->manager?->user?->email || $entity->email),
            ]);
    }

    /**
     * Envía el justificante de reserva por correo a la entidad (activado desde el modal de confirmación).
     */
    public function sendReceipt(Reserve $reserve)
    {
        $this->ensureCanManageReserves();
        if (! auth()->user()->canAccessEntity($reserve->entity_id)) {
            return response()->json(['success' => false, 'message' => 'No autorizado.'], 403);
        }

        $reserve->loadMissing(['entity.manager.user', 'lottery']);
        $entity = $reserve->entity;
        $entityManagerUser = $entity?->manager?->user;
        $recipientEmail = trim((string) ($entityManagerUser?->email ?: ($entity?->email ?? '')));

        if ($recipientEmail === '') {
            return response()->json([
                'success' => false,
                'message' => 'La entidad no tiene correo configurado para enviar el justificante.',
            ], 422);
        }

        try {
            app(CommunicationEmailService::class)->sendAndLog(
                recipientEmail: $recipientEmail,
                recipientRole: 'gestor_entidad',
                recipientUser: $entityManagerUser,
                messageType: 'reservation_saved',
                templateKey: null,
                mailClass: ReserveSavedToEntityManagerMail::class,
                mailPayload: ['reserve_id' => $reserve->id],
                context: [
                    'reserve_id' => $reserve->id,
                    'entity_id' => $reserve->entity_id,
                    'lottery_id' => $reserve->lottery_id,
                ],
            );

            return response()->json([
                'success' => true,
                'message' => 'Justificante enviado por correo a ' . $recipientEmail . '.',
            ]);
        } catch (\Throwable $e) {
            \Log::warning('Fallo enviando justificante de reserva a entidad: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'No se pudo enviar el justificante por correo.',
            ], 500);
        }
    }

    /**
     * Mostrar reserva específica
     */
    public function show(Reserve $reserve)
    {
        if (! auth()->user()->canAccessEntity($reserve->entity_id)) {
            abort(403, 'No tienes permisos para ver esta reserva.');
        }

        $reserve->load(['entity', 'lottery']);

        return view('reserves.show', compact('reserve'));
    }

    /**
     * Mostrar formulario para editar reserva
     */
    public function edit(Reserve $reserve)
    {
        $this->ensureCanManageReserves();

        if (! auth()->user()->canAccessEntity($reserve->entity_id)) {
            abort(403, 'No tienes permisos para editar esta reserva.');
        }

        $entities = Entity::forUser(auth()->user())->get();
        $lotteries = Lottery::all();
        $setsUsedAmount = $reserve->usedAmountInSets();
        $minTotalAmount = $setsUsedAmount;

        return view('reserves.edit', compact('reserve', 'entities', 'lotteries', 'setsUsedAmount', 'minTotalAmount'));
    }

    /**
     * Actualizar reserva
     */
    public function update(Request $request, Reserve $reserve)
    {
        $this->ensureCanManageReserves();

        if (! auth()->user()->canAccessEntity($reserve->entity_id)) {
            abort(403, 'No tienes permisos para actualizar esta reserva.');
        }

        $reserve->loadMissing('lottery');
        if ($response = $this->redirectIfReserveLotteryBlocked($reserve)) {
            return $response;
        }

        $validated = $request->validate([
            'reservation_amount' => 'required|numeric|min:0',
            'reservation_tickets' => 'required|integer|min:1',
            'expiration_date' => ValidCalendarDate::rules(true),
        ]);

        $newExpDate = Carbon::parse($validated['expiration_date'])->startOfDay();
        $currentExpDate = $reserve->expiration_date ? Carbon::parse($reserve->expiration_date)->startOfDay() : null;
        if (($currentExpDate === null || ! $newExpDate->equalTo($currentExpDate)) && $newExpDate->lt(now()->startOfDay())) {
            return redirect()->back()
                ->withErrors(['expiration_date' => 'La fecha de caducidad no puede ser anterior a hoy.'])
                ->withInput();
        }
        if ($reserve->lottery?->draw_date && $newExpDate->gt(Carbon::parse($reserve->lottery->draw_date)->startOfDay())) {
            return redirect()->back()
                ->withErrors(['expiration_date' => 'La fecha de caducidad no puede ser posterior a la fecha del sorteo.'])
                ->withInput();
        }

        $reservationNumbers = is_array($reserve->reservation_numbers) ? $reserve->reservation_numbers : [];
        $numNumbers = count($reservationNumbers);
        if ($numNumbers < 1) {
            return redirect()->back()->withErrors(['reservation_amount' => 'La reserva no tiene números válidos.'])->withInput();
        }

        // Importe debe ser múltiplo del precio del décimo; siempre redondear al alza
        $ticketPrice = (float) $reserve->lottery->ticket_price;
        if ($ticketPrice > 0) {
            $ticketsFromAmount = (int) ceil($validated['reservation_amount'] / $ticketPrice);
            if ($ticketsFromAmount < 1) {
                $ticketsFromAmount = 1;
            }
            $validated['reservation_amount'] = round($ticketsFromAmount * $ticketPrice, 2);
            $validated['reservation_tickets'] = $ticketsFromAmount;
        }
        $capValidation = $this->validateReservationTicketCap((int) $validated['reservation_tickets']);
        if (! $capValidation['success']) {
            return redirect()->back()->withErrors($capValidation['messages'])->withInput();
        }

        $newTotalAmount = round($numNumbers * (float) $validated['reservation_amount'], 2);
        $minTotalAmount = $reserve->usedAmountInSets();
        if ($newTotalAmount < $minTotalAmount) {
            return redirect()->back()
                ->withErrors(['reservation_amount' => 'La reserva mínima es '.number_format($minTotalAmount, 2, ',', '.').' €'])
                ->withInput($request->except('reservation_amount', 'reservation_tickets'));
        }

        $validated['total_tickets'] = $numNumbers;
        $validated['total_amount'] = $newTotalAmount;
        $validated['expiration_date'] = $validated['expiration_date'].' 23:59:59';

        $validationError = null;
        DB::transaction(function () use ($reserve, $reservationNumbers, $validated, &$validationError) {
            Lottery::where('id', $reserve->lottery_id)->lockForUpdate()->first();

            $validation = $this->validateReservationTickets(
                $reservationNumbers,
                $reserve->lottery_id,
                $validated['reservation_tickets'],
                $reserve->id
            );
            if (! $validation['success']) {
                $validationError = $validation['messages'];
                return;
            }

            $reserve->update($validated);
        });

        if ($validationError !== null) {
            return redirect()->back()->withErrors($validationError)->withInput();
        }

        return redirect()->route('reserves.show', $reserve->id)
            ->with('success', 'Reserva actualizada exitosamente');
    }

    /**
     * Eliminar reserva
     */
    public function destroy(Request $request, Reserve $reserve)
    {
        $this->ensureCanManageReserves();

        if (! auth()->user()->canAccessEntity($reserve->entity_id)) {
            abort(403, 'No tienes permisos para eliminar esta reserva.');
        }

        if ($response = $this->redirectIfReserveLotteryBlocked($reserve)) {
            return $response;
        }

        if ($reserve->sets()->exists()) {
            return redirect()->back()
                ->with('error', 'La reserva no se puede borrar porque tiene sets asociados.');
        }

        try {
            app(CommunicationEmailService::class)->sendReserveDeletedToEntityManager(
                $reserve,
                $request->input('deletion_reason')
            );
        } catch (\Throwable $e) {
            \Log::warning('Fallo enviando email reserva eliminada: '.$e->getMessage());
        }

        $reserve->delete();

        return redirect()->route('reserves.index')
            ->with('success', 'Reserva eliminada exitosamente');
    }

    /**
     * Cambiar estado de la reserva
     */
    public function changeStatus(Request $request, Reserve $reserve)
    {
        $this->ensureCanManageReserves();

        if (! auth()->user()->canAccessEntity($reserve->entity_id)) {
            abort(403, 'No tienes permisos para actualizar esta reserva.');
        }

        if ($response = $this->redirectIfReserveLotteryBlocked($reserve)) {
            return $response;
        }

        $request->validate([
            'status' => 'required|in:0,1,2,3',
        ]);

        if ((int) $request->status === 2 && $reserve->sets()->exists()) {
            return redirect()->back()
                ->with('error', 'No se puede cancelar la reserva porque tiene sets asociados.');
        }

        $reserve->update(['status' => (int) $request->status]);

        return redirect()->back()
            ->with('success', 'Estado de la reserva actualizado');
    }

    /**
     * Obtener sorteos disponibles para una entidad
     */
    public function getLotteriesByEntity(Request $request)
    {
        $request->validate([
            'entity_id' => 'required|integer|exists:entities,id',
        ]);

        if (! auth()->user()->canAccessEntity((int) $request->entity_id)) {
            return response()->json([], 403);
        }

        $lotteries = Lottery::where('status', 1) // Solo sorteos activos
            ->openForOperations()
            ->with(['lotteryType'])
            ->get();

        return response()->json($lotteries);
    }

    /**
     * Mostrar formulario para agregar información de la reserva (números a reservar)
     */
    public function add_information(Request $request)
    {
        $this->ensureCanManageReserves();

        $entityId = $request->session()->get('selected_entity_id');
        $lotteryId = $request->session()->get('selected_lottery_id');

        if (! $entityId || ! $lotteryId || ! auth()->user()->canAccessEntity((int) $entityId)) {
            return redirect()->route('reserves.create')->with('error', 'Debe seleccionar entidad y sorteo primero.');
        }

        $entity = Entity::forUser(auth()->user())->findOrFail($entityId);
        $lottery = Lottery::with('lotteryType')->findOrFail($lotteryId);
        if ($response = $this->redirectIfLotteryDrawDateBlocked($lottery, 'reserves.create')) {
            return $response;
        }
        $request->session()->put('selected_entity', $entity);
        $request->session()->put('selected_lottery', $lottery);

        return view('reserves.add_information', compact('entity', 'lottery'));
    }
}
