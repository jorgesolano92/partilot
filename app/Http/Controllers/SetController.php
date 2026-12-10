<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesLotteryDrawDateGuard;
use App\Mail\SetCreatedToEntityManagerMail;
use App\Models\Entity;
use App\Models\Participation;
use App\Models\Reserve;
use App\Models\Set;
use App\Rules\ValidCalendarDate;
use App\Services\CommunicationEmailService;
use App\Services\ReserveEconomicStatusService;
use App\Support\SafeXml;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SetController extends Controller
{
    use \App\Http\Controllers\Concerns\AutoSelectsPanelScope;
    use HandlesLotteryDrawDateGuard;

    public function __construct(
        private readonly ReserveEconomicStatusService $reserveEconomicStatus
    ) {}

    /**
     * Mostrar lista de sets
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        $filterAdministration = \App\Support\AdministrationListFilter::resolve($request, $user);
        $entityFilterIdRaw = $request->query('entity_id');
        $entityFilterId = $entityFilterIdRaw !== null && $entityFilterIdRaw !== ''
            ? (int) $entityFilterIdRaw
            : null;
        $reserveFilterIdRaw = $request->query('reserve_id');
        $reserveFilterId = $reserveFilterIdRaw !== null && $reserveFilterIdRaw !== ''
            ? (int) $reserveFilterIdRaw
            : null;

        if ($entityFilterId !== null && ! $user->canAccessEntity((int) $entityFilterId)) {
            abort(403, 'No tienes permisos para gestionar esta entidad.');
        }

        $reserveFilter = null;
        if ($reserveFilterId !== null) {
            $reserveFilter = Reserve::with('entity')->findOrFail($reserveFilterId);
            if (! $user->canAccessEntity((int) $reserveFilter->entity_id)) {
                abort(403, 'No tienes permisos para gestionar esta reserva.');
            }
        }

        $query = Set::with(['entity', 'reserve.lottery', 'designFormats'])
            ->forUser($user);

        if ($filterAdministration) {
            $query->whereHas('entity', fn ($q) => $q->where('administration_id', $filterAdministration->id));
        }

        if ($entityFilterId !== null) {
            $query->where('entity_id', $entityFilterId);
        }

        if ($reserveFilterId !== null) {
            $query->where('reserve_id', $reserveFilterId);
        }

        $sets = $query
            ->orderBy('created_at', 'desc')
            ->get();

        $entitiesForFilter = Entity::forUser($user)
            ->orderBy('name')
            ->get(['id', 'name', 'province', 'city']);

        return view('sets.index', compact(
            'sets',
            'filterAdministration',
            'entitiesForFilter',
            'entityFilterId',
            'reserveFilterId',
            'reserveFilter'
        ));
    }

    /**
     * Mostrar formulario para crear set - Paso 1: Seleccionar entidad
     */
    public function create(Request $request)
    {
        if ($entity = \App\Support\PanelSelectionResolver::resolveEntity($request->user())) {
            return $this->continueSetCreateFromEntity($request, $entity);
        }

        $entityFromQuery = $this->resolveEntityFromQuery($request);
        if ($entityFromQuery) {
            return $this->continueSetCreateFromEntity($request, $entityFromQuery);
        }

        $entities = Entity::with(['administration', 'manager'])
            ->forUser(auth()->user())
            ->get();

        return view('sets.add', compact('entities'));
    }

    /**
     * Entidad explícita vía ?entity_id= (acceso directo / filtro del listado).
     * Si también viene ?reserve_id=, se usa para saltar a datos del set.
     */
    private function resolveEntityFromQuery(Request $request): ?Entity
    {
        $entityIdRaw = $request->query('entity_id');
        $reserveIdRaw = $request->query('reserve_id');

        if (($entityIdRaw === null || $entityIdRaw === '') && ($reserveIdRaw === null || $reserveIdRaw === '')) {
            return null;
        }

        if ($reserveIdRaw !== null && $reserveIdRaw !== '') {
            $reserve = Reserve::with(['entity.administration', 'entity.manager', 'lottery'])
                ->forUser($request->user())
                ->find((int) $reserveIdRaw);

            if ($reserve?->entity && (int) $reserve->entity->status === 1) {
                $request->attributes->set('preselected_reserve_id', (int) $reserve->id);

                return $reserve->entity->loadMissing(['administration', 'manager']);
            }
        }

        if ($entityIdRaw === null || $entityIdRaw === '') {
            return null;
        }

        $entity = Entity::with(['administration', 'manager'])
            ->forUser($request->user())
            ->find((int) $entityIdRaw);

        if (! $entity || (int) $entity->status !== 1) {
            return null;
        }

        return $entity;
    }

    private function continueSetCreateFromEntity(Request $request, Entity $entity)
    {
        $preselectedReserveId = (int) $request->attributes->get('preselected_reserve_id', 0);
        if ($preselectedReserveId <= 0) {
            $reserveIdRaw = $request->query('reserve_id');
            if ($reserveIdRaw !== null && $reserveIdRaw !== '') {
                $preselectedReserveId = (int) $reserveIdRaw;
            }
        }

        if ($preselectedReserveId > 0) {
            $reserve = Reserve::with(['lottery', 'entity'])
                ->forUser($request->user())
                ->where('entity_id', $entity->id)
                ->find($preselectedReserveId);

            if ($reserve && (int) $reserve->status === 1) {
                if ($response = $this->redirectIfReserveLotteryBlocked($reserve, 'sets.create')) {
                    return $response;
                }

                $this->putSelectedEntityInSession($request, $entity);
                $request->session()->put('selected_reserve', $reserve);
                $request->session()->put('selected_reserve_id', $reserve->id);

                return redirect()->route('sets.add-information');
            }
        }

        return $this->showReserveSelectionAfterEntity($request, $entity);
    }

    /**
     * Guardar selección de entidad y mostrar formulario de reserva - Paso 2
     */
    public function store_entity(Request $request)
    {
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
        $request->session()->forget(['selected_reserve', 'selected_reserve_id']);

        return $this->showReserveSelectionAfterEntity($request, $entity);
    }

    private function showReserveSelectionAfterEntity(Request $request, Entity $entity)
    {
        $this->putSelectedEntityInSession($request, $entity);
        $request->session()->forget(['selected_reserve', 'selected_reserve_id']);

        $reserves = Reserve::forUser($request->user())
            ->where('entity_id', $entity->id)
            ->where('status', 1)
            ->whereHas('lottery', fn ($q) => $q->openForOperations())
            ->with(['lottery'])
            ->get()
            ->sortByDesc(function ($reserve) {
                return $reserve->lottery->draw_date ?? now();
            });

        $reserveTotalsAndAvailable = [];
        foreach ($reserves as $reserve) {
            $reserveTotalsAndAvailable[$reserve->id] = $this->reserveTotalAndAvailable($reserve);
        }

        return view('sets.add_reserve', compact('reserves', 'reserveTotalsAndAvailable'));
    }

    /**
     * Admite coma decimal ("0,50") en los importes del set; formatos ambiguos se dejan tal cual para que falle la validación numeric.
     */
    private function normalizeDecimalAmounts(Request $request): void
    {
        $normalized = [];
        foreach (['played_amount', 'donation_amount', 'total_participation_amount', 'total_amount'] as $field) {
            $raw = $request->input($field);
            if (! is_string($raw)) {
                continue;
            }
            $value = str_replace([' ', '€'], '', trim($raw));
            if (str_contains($value, ',') && str_contains($value, '.')) {
                $value = str_replace('.', '', $value);
            }
            $value = str_replace(',', '.', $value);
            if (preg_match('/^\d+(\.\d+)?$/', $value)) {
                $normalized[$field] = $value;
            }
        }
        if ($normalized !== []) {
            $request->merge($normalized);
        }
    }

    /**
     * Total de la reserva y saldo libre para sets (libera cupo por devoluciones históricas entidad→admin).
     *
     * @return array{total: float, available: float}
     */
    private function reserveTotalAndAvailable(Reserve $reserve, ?int $excludeSetId = null): array
    {
        $totals = $this->reserveEconomicStatus->reserveTotalAndAvailable($reserve);
        if ($excludeSetId === null) {
            return ['total' => $totals['total'], 'available' => $totals['available']];
        }

        $excludedAmount = (float) Set::where('reserve_id', $reserve->id)
            ->where('id', $excludeSetId)
            ->sum('total_amount');
        $setsIssuedOthers = max(0.0, round($totals['sets_issued'] - $excludedAmount, 2));
        $available = $this->reserveEconomicStatus->availableForNewSets(
            $totals['total'],
            $setsIssuedOthers,
            $totals['returns_historical']
        );

        return ['total' => $totals['total'], 'available' => $available];
    }

    /**
     * Guardar selección de entidad via AJAX
     */
    public function store_entity_ajax(Request $request)
    {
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
        $request->session()->forget(['selected_reserve', 'selected_reserve_id']);

        return response()->json(['success' => true]);
    }

    /**
     * Mostrar formulario para seleccionar reserva - Paso 2
     */
    public function add_reserve()
    {
        $entityId = session('selected_entity_id');

        if (! $entityId || ! auth()->user()->canAccessEntity((int) $entityId)) {
            return redirect()->route('sets.create')
                ->with('error', 'Error: No se encontró la entidad seleccionada');
        }

        $entity = Entity::with(['administration', 'manager'])
            ->forUser(auth()->user())
            ->findOrFail($entityId);
        session(['selected_entity' => $entity]);

        // Obtener reservas activas de la entidad
        $reserves = Reserve::forUser(auth()->user())
            ->where('entity_id', $entity->id)
            ->where('status', 1) // confirmed
            ->whereHas('lottery', fn ($q) => $q->openForOperations())
            ->with(['lottery'])
            ->get()
            ->sortByDesc(fn ($reserve) => optional($reserve->lottery)->draw_date)
            ->values();

        // Total y disponible por reserva
        $reserveTotalsAndAvailable = [];
        foreach ($reserves as $reserve) {
            $reserveTotalsAndAvailable[$reserve->id] = $this->reserveTotalAndAvailable($reserve);
        }

        return view('sets.add_reserve', compact('reserves', 'reserveTotalsAndAvailable'));
    }

    /**
     * Guardar selección de reserva y mostrar formulario de configuración - Paso 3
     */
    public function store_reserve(Request $request)
    {
        $request->validate([
            'reserve_id' => 'required|integer|exists:reserves,id',
        ]);

        $entityId = session('selected_entity_id');
        if (! $entityId || ! auth()->user()->canAccessEntity((int) $entityId)) {
            return redirect()->route('sets.create')
                ->with('error', 'Error: No se encontraron los datos de entidad o reserva');
        }

        $reserve = Reserve::with(['lottery', 'entity'])
            ->forUser(auth()->user())
            ->findOrFail($request->reserve_id);

        if ($reserve->entity_id !== (int) $entityId) {
            return redirect()->route('sets.create')
                ->with('error', 'La reserva seleccionada no pertenece a la entidad actual.');
        }

        if ($response = $this->redirectIfReserveLotteryBlocked($reserve, 'sets.create')) {
            return $response;
        }

        if ($this->reserveTotalAndAvailable($reserve)['available'] <= 0.009) {
            return redirect()->route('sets.add-reserve')
                ->with('error', 'Esta reserva ya no tiene saldo disponible: todo su importe está asignado a sets.');
        }

        $entity = Entity::with(['administration', 'manager'])
            ->forUser(auth()->user())
            ->findOrFail($entityId);

        $request->session()->put('selected_entity', $entity);
        $request->session()->put('selected_reserve', $reserve);
        $request->session()->put('selected_reserve_id', $reserve->id);

        // return view('sets.add_information', compact('entity', 'reserve'));
        return redirect('sets/add/information');
    }

    /**
     * Guardar selección de reserva via AJAX
     */
    public function store_reserve_ajax(Request $request)
    {
        $request->validate([
            'reserve_id' => 'required|integer|exists:reserves,id',
        ]);

        $entityId = session('selected_entity_id');
        if (! $entityId || ! auth()->user()->canAccessEntity((int) $entityId)) {
            return response()->json([
                'success' => false,
                'message' => 'Debe seleccionar una entidad válida antes de elegir la reserva.',
            ], 422);
        }

        $reserve = Reserve::with(['lottery', 'entity'])
            ->forUser(auth()->user())
            ->findOrFail($request->reserve_id);

        if ($reserve->entity_id !== (int) $entityId) {
            return response()->json([
                'success' => false,
                'message' => 'La reserva seleccionada no pertenece a la entidad actual.',
            ], 422);
        }

        if ($response = $this->jsonIfLotteryDrawDateBlocked($reserve->lottery)) {
            return $response;
        }

        if ($this->reserveTotalAndAvailable($reserve)['available'] <= 0.009) {
            return response()->json([
                'success' => false,
                'message' => 'Esta reserva ya no tiene saldo disponible: todo su importe está asignado a sets.',
            ], 422);
        }

        $entity = Entity::with(['administration', 'manager'])
            ->forUser(auth()->user())
            ->findOrFail($entityId);

        $request->session()->put('selected_entity', $entity);
        $request->session()->put('selected_reserve', $reserve);
        $request->session()->put('selected_reserve_id', $reserve->id);

        return response()->json(['success' => true]);
    }

    /**
     * Mostrar formulario para configurar set - Paso 3
     */
    public function add_information()
    {
        $entityId = session('selected_entity_id');
        $reserveId = session('selected_reserve_id');

        if (! $entityId || ! $reserveId || ! auth()->user()->canAccessEntity((int) $entityId)) {
            return redirect()->route('sets.create')
                ->with('error', 'Error: No se encontraron los datos de entidad o reserva. Por favor, selecciona una entidad y reserva.');
        }

        $entity = Entity::with(['administration', 'manager'])
            ->forUser(auth()->user())
            ->findOrFail($entityId);
        $reserve = Reserve::with(['lottery', 'entity'])
            ->forUser(auth()->user())
            ->findOrFail($reserveId);

        if ($reserve->entity_id !== $entity->id) {
            return redirect()->route('sets.create')
                ->with('error', 'La reserva seleccionada no pertenece a la entidad actual.');
        }

        if ($response = $this->redirectIfReserveLotteryBlocked($reserve, 'sets.create')) {
            return $response;
        }

        session([
            'selected_entity' => $entity,
            'selected_reserve' => $reserve,
        ]);

        $totals = $this->reserveTotalAndAvailable($reserve);
        $availableAmount = $totals['available'];

        // Cargar las relaciones necesarias si no están cargadas
        if (! $reserve->relationLoaded('lottery')) {
            $reserve->load('lottery');
        }
        if (! $entity->relationLoaded('administration')) {
            $entity->load('administration');
        }

        return view('sets.add_information', compact('entity', 'reserve', 'availableAmount'));
    }

    /**
     * Guardar set completo - Paso final
     */
    public function store_information(Request $request)
    {
        // Obtener datos de sesión primero para la validación
        $entityId = $request->session()->get('selected_entity_id');
        $reserveId = $request->session()->get('selected_reserve_id');

        if (! $entityId || ! $reserveId || ! auth()->user()->canAccessEntity((int) $entityId)) {
            return redirect()->route('sets.create')
                ->with('error', 'Error: No se encontraron los datos de entidad o reserva');
        }

        $entity = Entity::with(['administration', 'manager'])
            ->forUser(auth()->user())
            ->findOrFail($entityId);
        $reserve = Reserve::with(['lottery', 'entity'])
            ->forUser(auth()->user())
            ->findOrFail($reserveId);

        if ($reserve->entity_id !== $entity->id) {
            return redirect()->route('sets.create')
                ->with('error', 'La reserva seleccionada no pertenece a la entidad actual.');
        }

        if ($response = $this->redirectIfReserveLotteryBlocked($reserve, 'sets.create')) {
            return $response;
        }

        if ((int) $reserve->status !== 1) {
            return redirect()->route('sets.create')
                ->with('error', 'La reserva seleccionada no está confirmada o ha sido cancelada.');
        }

        $request->session()->put('selected_entity', $entity);
        $request->session()->put('selected_reserve', $reserve);

        $this->normalizeDecimalAmounts($request);

        $validated = $request->validate([
            'set_name' => 'required|string|max:255',
            'played_amount' => 'required|numeric|gt:0',
            'donation_amount' => 'nullable|numeric|min:0',
            'total_participation_amount' => 'nullable|numeric|min:0',
            'total_participations' => 'required|integer|min:1',
            'total_amount' => 'required|numeric|min:0',
            'physical_participations' => 'nullable|integer|min:0',
            'digital_participations' => 'nullable|integer|min:0',
            'deadline_date' => array_merge(ValidCalendarDate::rules(true), [new \App\Rules\DeadlineBeforeLottery($reserve->id)]),
        ], [
            'played_amount.gt' => 'El importe jugado debe ser mayor que 0 €.',
        ]);

        $maxPlayed = (float) ($reserve->reservation_amount ?? 0);
        if ($maxPlayed > 0 && (float) ($validated['played_amount'] ?? 0) > $maxPlayed + 0.001) {
            return back()->withInput()->withErrors([
                'played_amount' => 'El Importe Jugado (Número) no puede ser mayor al importe por número de la reserva ('.number_format($maxPlayed, 2, ',', '.').' €).',
            ]);
        }

        $validated = $this->recalculateSetAmounts($reserve, $validated);
        $physical = (int) ($validated['physical_participations'] ?? 0);
        $digital = (int) ($validated['digital_participations'] ?? 0);
        if ($physical + $digital !== (int) $validated['total_participations']) {
            if ($request->input('participation_type') === 'digital') {
                $digital = (int) $validated['total_participations'];
                $physical = 0;
            } else {
                $physical = (int) $validated['total_participations'];
                $digital = 0;
            }
        }
        $validated['physical_participations'] = $physical;
        $validated['digital_participations'] = $digital;

        $createdAt = now();
        $tickets = \App\Models\Set::generateTickets($entity->id, $reserve->id, $createdAt, $validated['total_participations']);
        $setData = array_merge($validated, [
            'entity_id' => $entity->id,
            'reserve_id' => $reserve->id,
            'status' => 1, // Activo por defecto
            'created_at' => $createdAt,
            'tickets' => $tickets,
        ]);

        $balanceError = null;
        $set = DB::transaction(function () use ($reserve, $validated, $setData, &$balanceError) {
            $lockedReserve = Reserve::where('id', $reserve->id)->lockForUpdate()->first();
            if (! $lockedReserve || (int) $lockedReserve->status !== 1) {
                $balanceError = ['error_msg' => 'La reserva seleccionada ya no está confirmada.'];
                return null;
            }

            $totals = $this->reserveTotalAndAvailable($lockedReserve);
            $reserveTotalAmount = $totals['total'];
            $availableAmount = $totals['available'];
            $usedNet = round($reserveTotalAmount - $availableAmount, 2);
            if ($validated['total_amount'] > $availableAmount) {
                $balanceError = [
                    'availableAmount' => $availableAmount,
                    'message' => 'El importe del set supera el disponible para esta reserva (total reserva: '.number_format($reserveTotalAmount, 2).' €, ya usado neto: '.number_format($usedNet, 2).' €, máximo para este set: '.number_format($availableAmount, 2).' €)',
                ];
                return null;
            }

            return Set::create($setData);
        });

        if ($balanceError !== null) {
            if (isset($balanceError['error_msg'])) {
                return redirect()->route('sets.create')->with('error', $balanceError['error_msg']);
            }
            return back()->withInput()->withErrors(['total_amount' => $balanceError['message']])
                ->with(['availableAmount' => $balanceError['availableAmount'], 'entity' => $entity, 'reserve' => $reserve]);
        }

        // Comunicación pendiente (según especificación): email al gestor principal de la entidad
        // con detalles del set al crearlo.
        try {
            $entityManagerUser = $entity->manager?->user;
            if ($entityManagerUser && ! empty($entityManagerUser->email)) {
                app(CommunicationEmailService::class)->sendAndLog(
                    recipientEmail: (string) $entityManagerUser->email,
                    recipientRole: 'gestor_entidad',
                    recipientUser: $entityManagerUser,
                    messageType: 'set_created',
                    templateKey: null,
                    mailClass: SetCreatedToEntityManagerMail::class,
                    mailPayload: ['set_id' => $set->id],
                    context: ['set_id' => $set->id, 'entity_id' => $entity->id, 'reserve_id' => $reserve->id],
                );
            }
        } catch (\Throwable $e) {
            \Log::warning('Fallo enviando email set a gestor entidad: '.$e->getMessage());
        }

        // Limpiar sesión
        $request->session()->forget(['selected_entity', 'selected_reserve', 'selected_entity_id', 'selected_reserve_id']);

        $fmtAmount = static fn (float $v): string => fmod($v, 1.0) === 0.0
            ? number_format($v, 0, ',', '.')
            : number_format($v, 2, ',', '.');

        $hasPhys = (int) ($set->physical_participations ?? 0) > 0;
        $hasDig = (int) ($set->digital_participations ?? 0) > 0;
        $typeLabel = ($hasPhys && $hasDig) ? 'Físicas y Digitales' : ($hasDig ? 'Digitales' : 'Físicas');

        return redirect()->route('sets.index')
            ->with('success', 'Set creado exitosamente')
            ->with('set_created_modal', [
                'entity_name' => $entity->name,
                'set_name' => $set->set_name,
                'played_amount' => $fmtAmount((float) $set->played_amount),
                'donation_amount' => $fmtAmount((float) ($set->donation_amount ?? 0)),
                'total_participations' => (int) $set->total_participations,
                'type_label' => $typeLabel,
            ]);
    }

    /**
     * Importes del set calculados en el servidor (mismas fórmulas que el formulario); no se fía de los del navegador.
     */
    private function recalculateSetAmounts(Reserve $reserve, array $validated): array
    {
        $numbersCount = is_array($reserve->reservation_numbers) ? count($reserve->reservation_numbers) : 0;
        $played = (float) ($validated['played_amount'] ?? 0);
        $playedPerParticipation = $numbersCount <= 1 ? $played : $played * $numbersCount;
        $validated['total_participation_amount'] = round($playedPerParticipation + (float) ($validated['donation_amount'] ?? 0), 2);
        $validated['total_amount'] = round((int) $validated['total_participations'] * $playedPerParticipation, 2);

        return $validated;
    }

    /**
     * Mostrar set específico
     */
    public function show(Set $set)
    {
        if (! auth()->user()->canAccessEntity($set->entity_id)) {
            abort(403, 'No tienes permisos para ver este set.');
        }

        $set->load(['entity', 'reserve']);

        $ticketCodes = auth()->user()?->isSuperAdmin()
            ? (is_array($set->tickets) ? $set->tickets : [])
            : [];

        return view('sets.show', compact('set', 'ticketCodes'));
    }

    /**
     * Mostrar formulario para editar set
     */
    public function edit(Set $set)
    {
        if (! auth()->user()->canAccessEntity($set->entity_id)) {
            abort(403, 'No tienes permisos para editar este set.');
        }

        $entities = Entity::forUser(auth()->user())->get();
        $reserves = Reserve::forUser(auth()->user())->get();
        $availableAmount = $this->reserveTotalAndAvailable($set->reserve, (int) $set->id)['available'];
        $hasCommittedParticipations = Participation::where('set_id', $set->id)
            ->where('status', '!=', 'disponible')
            ->exists();
        $canEditConfig = ! $set->hasRealDesignWork() && ! $hasCommittedParticipations;

        return view('sets.edit', compact('set', 'entities', 'reserves', 'availableAmount', 'canEditConfig'));
    }

    /**
     * Actualizar set.
     * Sin diseño real: se puede reconfigurar.
     * Con diseño empezado: solo la fecha límite de cierre de venta.
     */
    public function update(Request $request, Set $set)
    {
        if (! auth()->user()->canAccessEntity($set->entity_id)) {
            abort(403, 'No tienes permisos para actualizar este set.');
        }

        if ($response = $this->redirectIfSetLotteryBlocked($set)) {
            return $response;
        }

        $hasCommittedParticipations = Participation::where('set_id', $set->id)
            ->where('status', '!=', 'disponible')
            ->exists();
        $canEditConfig = ! $set->hasRealDesignWork() && ! $hasCommittedParticipations;

        if (! $canEditConfig) {
            $validated = $request->validate([
                'deadline_date' => array_merge(ValidCalendarDate::rules(true), [new \App\Rules\DeadlineBeforeLottery($set->reserve_id)]),
            ]);

            $set->update(['deadline_date' => $validated['deadline_date']]);

            return redirect()->route('sets.show', $set->id)
                ->with('success', 'Fecha límite actualizada correctamente.');
        }

        $this->normalizeDecimalAmounts($request);

        $validated = $request->validate([
            'set_name' => 'required|string|max:255',
            'played_amount' => 'required|numeric|gt:0',
            'donation_amount' => 'nullable|numeric|min:0',
            'total_participation_amount' => 'nullable|numeric|min:0',
            'total_participations' => 'required|integer|min:1',
            'total_amount' => 'required|numeric|min:0',
            'physical_participations' => 'nullable|integer|min:0',
            'digital_participations' => 'nullable|integer|min:0',
            'deadline_date' => array_merge(ValidCalendarDate::rules(true), [new \App\Rules\DeadlineBeforeLottery($set->reserve_id)]),
        ], [
            'played_amount.gt' => 'El importe jugado debe ser mayor que 0 €.',
        ]);

        $reserve = $set->reserve;
        if (! $reserve || (int) $reserve->status !== 1) {
            return back()->withInput()->with('error', 'La reserva asociada no está confirmada.');
        }

        $countBlocking = Participation::where('set_id', $set->id)
            ->where('status', '!=', 'disponible')
            ->count();
        if ($countBlocking > 0) {
            return back()->withInput()->with('error', 'No se puede reconfigurar el set porque ya tiene participaciones asignadas, vendidas, pagadas o devueltas.');
        }

        $validated = $this->recalculateSetAmounts($reserve, $validated);

        $physical = (int) ($validated['physical_participations'] ?? 0);
        $digital = (int) ($validated['digital_participations'] ?? 0);
        if ($physical + $digital !== (int) $validated['total_participations']) {
            // Mantener coherencia: si solo llega uno (radios), repartir al tipo marcado.
            if ($request->input('participation_type') === 'digital') {
                $digital = (int) $validated['total_participations'];
                $physical = 0;
            } else {
                $physical = (int) $validated['total_participations'];
                $digital = 0;
            }
        }

        $balanceError = null;
        DB::transaction(function () use ($set, $reserve, $validated, $physical, $digital, &$balanceError) {
            $lockedReserve = Reserve::where('id', $reserve->id)->lockForUpdate()->first();
            $availableAmount = $this->reserveTotalAndAvailable($lockedReserve, (int) $set->id)['available'];
            if ((float) $validated['total_amount'] > $availableAmount + 0.001) {
                $balanceError = 'El importe del set supera el disponible para esta reserva (máximo: '.number_format($availableAmount, 2).' €).';
                return;
            }

            // Quitar placeholders vacíos antes de regenerar tickets/participaciones.
            $set->purgeEmptyDesignFormats();
            Participation::where('set_id', $set->id)->delete();

            $tickets = Set::generateTickets(
                $set->entity_id,
                $set->reserve_id,
                $set->created_at ?? now(),
                (int) $validated['total_participations']
            );

            $set->update([
                'set_name' => $validated['set_name'],
                'played_amount' => $validated['played_amount'],
                'donation_amount' => $validated['donation_amount'] ?? 0,
                'total_participation_amount' => $validated['total_participation_amount'] ?? null,
                'total_participations' => (int) $validated['total_participations'],
                'total_amount' => $validated['total_amount'],
                'physical_participations' => $physical,
                'digital_participations' => $digital,
                'deadline_date' => $validated['deadline_date'],
                'tickets' => $tickets,
            ]);
        });

        if ($balanceError !== null) {
            return back()->withInput()->withErrors(['total_amount' => $balanceError]);
        }

        return redirect()->route('sets.show', $set->id)
            ->with('success', 'Set actualizado correctamente.');
    }

    /**
     * Eliminar set. Solo se puede eliminar si no hay participaciones asignadas, vendidas o pagadas.
     * Si las hay, el usuario debe realizar la devolución de todas ellas antes de poder eliminar.
     */
    public function destroy(Request $request, Set $set)
    {
        if (! auth()->user()->canAccessEntity($set->entity_id)) {
            abort(403, 'No tienes permisos para eliminar este set.');
        }

        if ($response = $this->redirectIfSetLotteryBlocked($set)) {
            return $response;
        }

        $countBlocking = Participation::where('set_id', $set->id)
            ->where('status', '!=', 'disponible')
            ->count();
        $hasDesignWork = $set->hasRealDesignWork();
        $isSuperAdminForce = auth()->user()?->isSuperAdmin()
            && trim((string) $request->input('force_delete_confirm', '')) === 'ELIMINAR';

        if (($countBlocking > 0 || $hasDesignWork) && ! $isSuperAdminForce) {
            $msg = $countBlocking > 0
                ? 'No se puede eliminar el set: hay participaciones asignadas, vendidas, pagadas o devueltas definitivamente.'
                : 'El set no se puede borrar porque tiene un diseño en curso o ya trabajado.';
            return redirect()->back()->with('error', $msg);
        }

        if ($isSuperAdminForce && ($countBlocking > 0 || $hasDesignWork)) {
            \Log::warning('SuperAdmin forzó eliminación de Set bloqueado desde SetController::destroy', [
                'set_id' => $set->id,
                'user_id' => auth()->id(),
                'blocking_participations' => $countBlocking,
                'has_design_work' => $hasDesignWork,
                'reason' => $request->input('deletion_reason'),
            ]);
            DB::transaction(function () use ($set) {
                Participation::where('set_id', $set->id)->delete();
                \App\Models\DesignFormat::withoutEvents(function () use ($set) {
                    \App\Models\DesignFormat::where('set_id', $set->id)->delete();
                });
            });
        } else {
            $set->purgeEmptyDesignFormats();
            Participation::where('set_id', $set->id)->delete();
        }

        try {
            app(CommunicationEmailService::class)->sendSetDeletedToEntityManager(
                $set,
                $request->input('deletion_reason')
            );
        } catch (\Throwable $e) {
            \Log::warning('Fallo enviando email set eliminado: '.$e->getMessage());
        }

        $set->delete();

        return redirect()->route('sets.index')
            ->with('success', 'Set eliminado exitosamente');
    }

    /**
     * Cambiar estado del set
     */
    public function changeStatus(Request $request, Set $set)
    {
        if (! auth()->user()->canAccessEntity($set->entity_id)) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permisos para actualizar este set.',
            ], 403);
        }

        if ($response = $this->jsonIfSetLotteryBlocked($set)) {
            return $response;
        }

        $request->validate([
            'status' => 'required|in:0,1,2',
        ]);

        $set->update(['status' => (int) $request->status]);

        return response()->json([
            'success' => true,
            'message' => 'Estado del set actualizado exitosamente',
        ]);
    }

    /**
     * Descargar archivo XML con formato parts.xml
     */
    public function downloadXml(Set $set)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403, 'Solo el superadministrador puede descargar el XML del set.');

        if (! auth()->user()->canAccessEntity($set->entity_id)) {
            abort(403, 'No tienes permisos para exportar este set.');
        }

        // Cargar las relaciones necesarias
        $set->load(['entity.administration', 'reserve.lottery', 'reserve']);

        // Obtener datos necesarios
        $entity = $set->entity;
        $administration = $entity->administration;
        $reserve = $set->reserve;
        $lottery = $reserve->lottery;

        // Crear el contenido XML
        $xmlContent = '<?xml version="1.0" encoding="utf-8"?>'."\n";
        $xmlContent .= '<set>'."\n";
        $xmlContent .= '  <titulo><![CDATA['.$entity->name.']]></titulo>'."\n";
        $xmlContent .= '  <precio>'.number_format($set->played_amount, 2).'</precio>'."\n";
        $xmlContent .= '  <donativo>'.number_format($set->donation_amount, 2).'</donativo>'."\n";
        $xmlContent .= '  <fechasorteo>'.$lottery->draw_date->format('d/m/Y').'</fechasorteo>'."\n";

        // Agregar números de reserva con importe por número (Tarea 17)
        if ($reserve->reservation_numbers && count($reserve->reservation_numbers) > 0) {
            $xmlContent .= '  <numeros>';
            $numeroCount = count($reserve->reservation_numbers);
            $importePorNumero = $numeroCount > 0 ? round($set->played_amount / $numeroCount, 2) : 0;

            foreach ($reserve->reservation_numbers as $number) {
                // Formato: <numero importe="X.XX"><![CDATA[numero]]></numero>
                // Compatible con importación existente (lee contenido) y nuevo formato (lee atributo importe)
                $xmlContent .= '<numero importe="'.number_format($importePorNumero, 2).'"><![CDATA['.$number.']]></numero>';
            }
            $xmlContent .= '<importe>'.number_format($reserve->total_amount, 2).'</importe></numeros>'."\n";
        } else {
            $xmlContent .= '  <numeros><importe>'.number_format($reserve->total_amount, 2).'</importe></numeros>'."\n";
        }

        // Tarea 16: Usar valor por defecto si administration->web está vacío
        $webUrl = ! empty($administration->web) ? $administration->web : config('app.url', '');
        $xmlContent .= '  <urlweb><![CDATA['.$webUrl.']]></urlweb>'."\n";
        $xmlContent .= '  <pagoweb>si</pagoweb>'."\n";
        $xmlContent .= '  <pagowebpage><![CDATA[loteria-empresas-parti.php?ref=]]></pagowebpage>'."\n";
        $xmlContent .= '  <participaciones>'."\n";

        // <r> debe ser la referencia del ticket (tickets.r), no el código 1/00001
        $tickets = is_array($set->tickets) ? $set->tickets : [];

        if (count($tickets) > 0) {
            foreach ($tickets as $ticket) {
                $number = $ticket['n'] ?? 0;
                $reference = (string) ($ticket['r'] ?? '');
                if ($reference === '') {
                    continue;
                }
                $xmlContent .= '   <p><s>'.htmlspecialchars((string) $number, ENT_XML1, 'UTF-8').'</s><r>'.htmlspecialchars($reference, ENT_XML1, 'UTF-8').'</r></p>'."\n";
            }
        } else {
            // Sin tickets guardados: no inventar códigos de participación (1/00001)
            for ($i = 1; $i <= (int) $set->total_participations; $i++) {
                $xmlContent .= '   <p><s>'.$i.'</s><r></r></p>'."\n";
            }
        }

        $xmlContent .= '  </participaciones>'."\n";
        $xmlContent .= '</set>';

        // Generar nombre del archivo
        $entityName = str_replace(' ', '_', $entity->name);
        $setName = str_replace(' ', '_', $set->set_name);
        $lotteryName = str_replace(' ', '_', $lottery->name);
        $drawDate = str_replace('/', '-', $lottery->draw_date->format('d-m-Y'));

        $filename = $entityName.'_'.$setName.'_'.$lotteryName.'_'.$drawDate.'.xml';

        // Retornar respuesta de descarga
        return response($xmlContent, 200, [
            'Content-Type' => 'application/xml',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Obtener reservas por entidad
     */
    public function getReservesByEntity(Request $request)
    {
        $request->validate([
            'entity_id' => 'required|integer|exists:entities,id',
        ]);

        if (! auth()->user()->canAccessEntity((int) $request->entity_id)) {
            return response()->json([], 403);
        }

        $reserves = Reserve::forUser(auth()->user())
            ->where('entity_id', $request->entity_id)
            ->where('status', 1) // confirmed
            ->with(['lottery'])
            ->get();

        return response()->json($reserves);
    }

    /**
     * Importar participaciones desde un archivo XML y guardarlas en la columna tickets
     */
    public function importXml(Request $request, $id)
    {
        abort(403, 'La importación de XML de participaciones está deshabilitada. Las referencias se generan al crear el set.');

        $request->validate([
            'xml_file' => 'required|file|mimes:xml',
        ]);

        $set = Set::with('reserve.lottery')
            ->forUser(auth()->user())
            ->findOrFail($id);

        if ($response = $this->redirectIfSetLotteryBlocked($set)) {
            return $response;
        }

        // Leer el archivo XML (sin resolver entidades externas — mitigación XXE)
        $xml = SafeXml::loadFromFile($request->file('xml_file')->getPathname());
        if ($xml === false) {
            return back()->withErrors(['error' => 'El archivo XML no es válido o no se pudo leer.']);
        }

        // Extraer los números de la reserva desde el XML
        $numerosReservaXml = [];
        if (isset($xml->numeros->numero)) {
            foreach ($xml->numeros->numero as $numero) {
                $numerosReservaXml[] = (string) $numero;
            }
        }

        // Números de la reserva en la base de datos
        $numerosReservaDB = is_array($set->reserve->reservation_numbers) ? $set->reserve->reservation_numbers : [];

        // Validar que ambos arrays sean iguales (sin importar el orden)
        if (count($numerosReservaXml) !== count($numerosReservaDB) || array_diff($numerosReservaXml, $numerosReservaDB)) {
            return back()->withErrors(['error' => 'Los números de la reserva en el XML no coinciden con los de la base de datos.']);
        }

        // Extraer participaciones del XML
        $participaciones = [];
        if (isset($xml->participaciones)) {
            foreach ($xml->participaciones->p as $p) {
                $participaciones[] = [
                    'n' => (string) ($p->s ?? ''),
                    'r' => (string) ($p->r ?? ''),
                ];
            }
        }

        // Validar cantidad de participaciones
        if (count($participaciones) != $set->total_participations) {
            return back()->withErrors(['error' => 'La cantidad de participaciones no coincide con el total del set.']);
        }

        // Guardar las participaciones en la columna tickets
        $set->tickets = $participaciones;
        $set->save();

        return redirect()->route('sets.edit', $set->id)->with('success', 'XML importado correctamente.');
    }

    /**
     * Obtener el precio de un set
     */
    public function getPrice(Request $request)
    {
        $request->validate([
            'set_id' => 'required|integer|exists:sets,id',
        ]);

        try {
            $set = Set::forUser(auth()->user())->findOrFail($request->set_id);

            $totalParticipation = $set->total_participation_amount ?? (($set->played_amount ?? 0) + ($set->donation_amount ?? 0));

            return response()->json([
                'success' => true,
                'played_amount' => $set->played_amount ?? 0,
                'total_participation_amount' => (float) $totalParticipation,
                'set_name' => $set->set_name,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener el precio del set: '.$e->getMessage(),
            ], 500);
        }
    }
}
