<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Entity;
use App\Models\Participation;
use App\Models\ParticipationActivityLog;
use App\Models\Set;
use App\Models\Seller;
use App\Models\SellerSettlement;
use App\Models\SellerSettlementPayment;
use App\Models\ParticipationGift;
use App\Models\ParticipationCollection;
use App\Models\ParticipationCollectionItem;
use App\Models\ParticipationDonation;
use App\Models\ParticipationDonationItem;
use App\Models\User;
use App\Models\PendingDigitalSale;
use App\Http\Controllers\ApiController;
use App\Services\CommunicationEmailService;
use App\Mail\ParticipationGiftRecipientMail;
use App\Mail\ParticipationGiftSenderMail;
use App\Mail\DigitalPurchaseConfirmationMail;
use App\Mail\TransferCollectionVerificationMail;
use App\Mail\DonationCodeConfirmationMail;
use App\Services\AppInboxNotificationService;
use App\Services\PendingDigitalSaleService;
use App\Services\ManagementFeeService;
use App\Support\ParticipationListPagination;
use App\Support\ParticipationTicketReference;
use App\Services\ParticipationOwnerService;
use App\Services\ParticipationGiftService;
use App\Services\ParticipationWalletValidityService;
use App\Services\EntityLotteryPrizePaymentService;
use App\Services\UserConsentService;
use App\Models\UserConsent;
use App\Models\EntityLotteryPrizeActivationLog;

class ParticipationController extends Controller
{
    use \App\Http\Controllers\Concerns\AutoSelectsPanelScope;
    use \App\Support\VerifiesActionIdentity;

    /**
     * Calcula resumen de estados para un set.
     * Garantiza coherencia: vendidas + devueltas + anuladas + disponibles = total_configurado.
     * Cualquier estado no contemplado se considera "disponible" a efectos de suma.
     */
    private function getSetStatusSummary(int $setId, int $totalConfigured): array
    {
        // $totalConfigured = total en BD (sin descontar anuladas).
        $counts = \App\Models\Participation::where('set_id', $setId)
            ->select('status', DB::raw('COUNT(*) as c'))
            ->groupBy('status')
            ->pluck('c', 'status');

        $sold = (int) ($counts['vendida'] ?? 0) + (int) ($counts['pagada'] ?? 0);
        $returned = (int) ($counts['devuelta'] ?? 0);
        $cancelled = (int) ($counts['anulada'] ?? 0);

        $knownSum = $sold + $returned + $cancelled;
        $configured = max($totalConfigured, $knownSum);
        $available = max(0, $configured - $knownSum);
        // "total" efectivo (sin anuladas) para importes / Participaciones Totales coherentes.
        $effectiveTotal = max(0, $configured - $cancelled);

        return [
            'total' => $effectiveTotal,
            'sold' => $sold,
            'returned' => $returned,
            'cancelled' => $cancelled,
            'available' => $available,
        ];
    }
    /**
     * Mostrar lista de participaciones
     */
    public function index(Request $request)
    {
        if ($redirect = $this->redirectIfImplicitEntity($request, 'participations.create')) {
            return $redirect;
        }

        $entities = Entity::with(['administration', 'manager'])
            ->forUser(auth()->user())
            ->orderBy('created_at', 'desc')
            ->get(); // Mostrar solo entidades accesibles
        
        return view('participations.index', compact('entities'));
    }

    /**
     * Mostrar formulario para buscar participaciones - Paso 1: Seleccionar entidad
     */
    public function create()
    {
        // Si no hay entidad seleccionada en sesión, redirigir al index
        $entityId = session('selected_entity_id');

        if (!$entityId || !auth()->user()->canAccessEntity((int) $entityId)) {
            return redirect()->route('participations.index');
        }
        
        $entity = Entity::with(['administration', 'manager'])
            ->forUser(auth()->user())
            ->findOrFail($entityId);
        session(['selected_entity' => $entity]);
        
        // Obtener los design_formats de la entidad seleccionada
        $designFormats = \App\Models\DesignFormat::where('entity_id', $entity->id)
            ->with(['set.reserve.lottery', 'set.reserve.lottery.lotteryType', 'set.entity:id,name,image'])
            ->get();
        
        // Procesar cada designFormat para calcular los tacos
        foreach ($designFormats as $designFormat) {
            $this->calculateBooks($designFormat);
            if ($designFormat->set) {
                $totalConfigured = $designFormat->set->configuredTotalParticipations();
                $designFormat->set_stats = $this->getSetStatusSummary((int) $designFormat->set->id, $totalConfigured);
                // Sets digitales: cargar participaciones para mostrar directamente (taco implícito)
                if ($designFormat->set->digital_participations > 0 && (int) ($designFormat->set->physical_participations ?? 0) === 0) {
                    $designFormat->digital_participations_list = $this->getFormattedParticipationsForBook($designFormat->set->id, 1);
                } else {
                    $designFormat->digital_participations_list = null;
                }
            } else {
                $designFormat->set_stats = ['total' => 0, 'sold' => 0, 'returned' => 0, 'cancelled' => 0, 'available' => 0];
                $designFormat->digital_participations_list = null;
            }
        }

        return view('participations.add', compact('entity', 'designFormats'));
    }

    /**
     * Guardar selección de entidad y mostrar formulario de búsqueda - Paso 2
     */
    public function store_entity(Request $request)
    {
        $request->validate([
            'entity_id' => 'required|integer|exists:entities,id'
        ]);

        $entity = Entity::with(['administration', 'manager'])
            ->forUser(auth()->user())
            ->findOrFail($request->entity_id);

        if ($entity->status != 1) {
            return redirect()->back()->with('error', 'Solo se puede seleccionar una entidad activa.');
        }

        $request->session()->put('selected_entity', $entity);
        $request->session()->put('selected_entity_id', $entity->id);

        // Obtener los design_formats de la entidad seleccionada (con entity e image para mostrar imagen en listado)
        $designFormats = \App\Models\DesignFormat::where('entity_id', $entity->id)
            ->with(['set.reserve.lottery', 'set.reserve.lottery.lotteryType', 'set.entity:id,name,image'])
            ->get();

        // Procesar cada designFormat para calcular los tacos
        foreach ($designFormats as $designFormat) {
            $this->calculateBooks($designFormat);
            if ($designFormat->set) {
                $totalConfigured = $designFormat->set->configuredTotalParticipations();
                $designFormat->set_stats = $this->getSetStatusSummary((int) $designFormat->set->id, $totalConfigured);
                if ($designFormat->set->digital_participations > 0 && (int) ($designFormat->set->physical_participations ?? 0) === 0) {
                    $designFormat->digital_participations_list = $this->getFormattedParticipationsForBook($designFormat->set->id, 1);
                } else {
                    $designFormat->digital_participations_list = null;
                }
            } else {
                $designFormat->set_stats = ['total' => 0, 'sold' => 0, 'returned' => 0, 'cancelled' => 0, 'available' => 0];
                $designFormat->digital_participations_list = null;
            }
        }

        return view('participations.add', compact('entity', 'designFormats'));
    }

    /**
     * Mostrar participación específica por ID con todos los datos relacionados
     */
    public function view($id)
    {
        $participation = Participation::with([
            'set.reserve.lottery.lotteryType',
            'set.reserve.entity.administration',
            'seller.user',
            'designFormat'
        ])
        ->forUser(auth()->user())
        ->findOrFail($id);
        
        return view('participations.view', compact('participation'));
    }

    /**
     * Mostrar participación específica
     */
    public function show($id)
    {
        $participation = Participation::with([
            'set.reserve.lottery.lotteryType',
            'set.reserve.entity.administration',
            'seller.user',
            'designFormat',
            'walletOwner',
        ])
        ->forUser(auth()->user())
        ->findOrFail($id);
        
        // Buscar la referencia del ticket en el set (tickets tienen n=1..N por set; participation_number puede ser global en físicos)
        $ticketReference = null;
        if ($participation->set && $participation->set->tickets) {
            $tickets = is_string($participation->set->tickets) ? json_decode($participation->set->tickets, true) : $participation->set->tickets;
            if (is_array($tickets)) {
                $minPn = $participation->set->participations()->min('participation_number');
                $indexInSet = $minPn !== null ? ($participation->participation_number - $minPn + 1) : $participation->participation_number;
                foreach ($tickets as $ticket) {
                    if (isset($ticket['n']) && (int) $ticket['n'] === (int) $indexInSet) {
                        $ticketReference = $ticket['r'] ?? null;
                        break;
                    }
                }
            }
        }

        $pendingDigitalSaleForLinkCode = null;
        $user = auth()->user();
        if ($user && $user->canViewPendingDigitalLinkCode()) {
            $pending = $participation->activePendingDigitalSale();
            if ($pending) {
                $pending->load('seller');
                $pending->ensureLinkCode();
                $pendingDigitalSaleForLinkCode = $pending;
            }
        }

        // Misma regla que ficha de vendedor: la administración no ve datos personales del vendedor.
        $hideSellerPersonalData = $user && $user->isAdministration() && ! $user->isSuperAdmin();

        return view('participations.show', compact(
            'participation',
            'ticketReference',
            'pendingDigitalSaleForLinkCode',
            'hideSellerPersonalData'
        ));
    }

    /**
     * Actualizar solo el comentario/notas de una participación
     */
    public function updateNotes(Request $request, $id)
    {
        $request->validate([
            'notes' => 'nullable|string|max:65535'
        ]);

        $participation = Participation::forUser(auth()->user())->findOrFail($id);
        $participation->update(['notes' => $request->input('notes', '')]);

        return response()->json([
            'success' => true,
            'message' => 'Comentario guardado correctamente'
        ]);
    }

    /**
     * Mostrar participación para vendedor
     */
    public function show_seller($id)
    {
        $participation = Participation::forUser(auth()->user())->findOrFail($id);
        return view('participations.show_seller', compact('participation'));
    }

    /**
     * Calcular los tacos (books) para un designFormat
     */
    private function calculateBooks($designFormat)
    {
        if (!$designFormat->set) {
            $designFormat->books = [];
            return;
        }

        // Obtener el número de participaciones por taco desde el JSON
        $output = is_string($designFormat->output) ? json_decode($designFormat->output, true) : $designFormat->output;
        $totalParticipations = $designFormat->set->configuredTotalParticipations();
        // Sets digitales: un solo "taco" (serie única), no múltiples talonarios
        $isDigitalOnly = $designFormat->set->digital_participations > 0 && (int) ($designFormat->set->physical_participations ?? 0) === 0;
        $participationsPerBook = $isDigitalOnly ? $totalParticipations : (int) ($output['participations_per_book'] ?? 50);
        if ($participationsPerBook <= 0) {
            $participationsPerBook = 50;
        }

        // Calcular cuántos tacos necesitamos
        $totalBooks = ceil($totalParticipations / $participationsPerBook);
        
        // Obtener el número de set (por fecha de creación)
        $setNumber = $this->getSetNumber($designFormat->set);
        
        $books = [];
        for ($i = 1; $i <= $totalBooks; $i++) {
            $expectedTotalInBook = (int) min(
                $participationsPerBook,
                max(0, $totalParticipations - (($i - 1) * $participationsPerBook))
            );

            // Estadísticas del taco por book_number (participation_number es global en BD); pagada = vendida
            $stats = \App\Models\Participation::where('set_id', $designFormat->set->id)
                ->where('book_number', $i)
                ->selectRaw('COUNT(*) as total_db')
                ->selectRaw("SUM(CASE WHEN status IN ('vendida', 'pagada') THEN 1 ELSE 0 END) as sold")
                ->selectRaw("SUM(CASE WHEN status = 'devuelta' THEN 1 ELSE 0 END) as returned")
                ->selectRaw("SUM(CASE WHEN status = 'anulada' THEN 1 ELSE 0 END) as cancelled")
                ->selectRaw('MIN(participation_number) as min_number')
                ->selectRaw('MAX(participation_number) as max_number')
                ->first();

            $salesRegistered = (int) ($stats->sold ?? 0);
            $returnedParticipations = (int) ($stats->returned ?? 0);
            $cancelledParticipations = (int) ($stats->cancelled ?? 0);
            $knownSum = $salesRegistered + $returnedParticipations + $cancelledParticipations;
            $availableParticipations = max(0, $expectedTotalInBook - $knownSum);
            
            // Determinar el estado del taco
            $status = 'Disponible';
            if ($returnedParticipations > 0) {
                $status = 'Con Devoluciones';
            } elseif ($salesRegistered > 0 && $availableParticipations == 0) {
                $status = 'Vendido';
            } elseif ($salesRegistered > 0 && $availableParticipations > 0) {
                $status = 'Parcial';
            }

            // Obtener el vendedor principal: primero el que más ha vendido; si no hay ventas, el que tiene más participaciones asignadas
            $mainSeller = \App\Models\Participation::where('set_id', $designFormat->set->id)
                ->where('book_number', $i)
                ->whereIn('status', ['vendida', 'pagada'])
                ->whereNotNull('seller_id')
                ->select('seller_id', DB::raw('COUNT(*) as c'))
                ->groupBy('seller_id')
                ->orderByDesc('c')
                ->value('seller_id');

            if (!$mainSeller) {
                $mainSeller = \App\Models\Participation::where('set_id', $designFormat->set->id)
                    ->where('book_number', $i)
                    ->whereNotNull('seller_id')
                    ->select('seller_id', DB::raw('COUNT(*) as c'))
                    ->groupBy('seller_id')
                    ->orderByDesc('c')
                    ->value('seller_id');
            }

            $sellerName = 'Sin asignar';
            if ($mainSeller) {
                $seller = \App\Models\Seller::with('user')->find($mainSeller);
                $sellerName = $seller ? $seller->full_name : 'Sin asignar';
            }

            $minNum = (int) ($stats->min_number ?? 0);
            $maxNum = (int) ($stats->max_number ?? 0);
            $rangeText = ($minNum > 0 && $maxNum > 0)
                ? sprintf('%d/%05d - %d/%05d', $setNumber, $minNum, $setNumber, $maxNum)
                : '-';

            $books[] = [
                'book_number' => $i,
                'set_number' => $setNumber,
                'start_participation' => $minNum ?: null,
                'end_participation' => $maxNum ?: null,
                'total_participations' => $expectedTotalInBook,
                'participations_range' => $rangeText,
                'sales_registered' => $salesRegistered,
                'returned_participations' => $returnedParticipations,
                'available_participations' => $availableParticipations,
                'status' => $status,
                'seller' => $sellerName,
            ];
        }
        
        $designFormat->books = $books;
    }

    /**
     * Número de set para mostrar en tacos/participaciones.
     * Usar el set_number del modelo (solo los físicos cuentan 1,2,3...; los digitales muestran 1).
     */
    private function getSetNumber($set)
    {
        return (int) ($set->set_number ?? 1);
    }

    /**
     * Obtener las participaciones de un taco específico
     */
    public function getBookParticipations($set_id, $book_number)
    {
        $set = \App\Models\Set::forUser(auth()->user())->findOrFail($set_id);
        
        // Obtener el designFormat asociado
        $designFormat = \App\Models\DesignFormat::where('set_id', $set_id)->first();
        
        if (!$designFormat) {
            return response()->json(['error' => 'Diseño no encontrado'], 404);
        }
        
        // Calcular los tacos para obtener el rango de participaciones
        $this->calculateBooks($designFormat);
        
        // Encontrar el taco específico
        $book = null;
        foreach ($designFormat->books as $b) {
            if ($b['book_number'] == $book_number) {
                $book = $b;
                break;
            }
        }
        
        if (!$book) {
            return response()->json(['error' => 'Taco no encontrado'], 404);
        }
        
        return response()->json([
            'book' => $book,
            'participations' => $this->getFormattedParticipationsForBook($set_id, $book_number),
        ]);
    }

    /**
     * Lista formateada de participaciones de un set/book (para vista server-side, p. ej. sets digitales).
     */
    private function getFormattedParticipationsForBook($set_id, $book_number)
    {
        $participations = \App\Models\Participation::where('set_id', $set_id)
            ->where('book_number', $book_number)
            ->with(['seller.user'])
            ->orderBy('participation_number')
            ->get();

        return $participations->map(function ($participation) {
            return [
                'id' => $participation->id,
                'participation_number' => $participation->display_participation_code,
                'status' => $participation->status_text ?? $participation->status,
                'status_badge' => $participation->status_badge ?? 'bg-secondary',
                'seller' => $participation->seller ? $participation->seller->full_name : 'Sin asignar',
                'sale_date' => $participation->sale_date ? $participation->sale_date->format('d/m/Y') : '-',
                'sale_time' => $participation->sale_time ? $participation->sale_time->format('H:i') . 'h' : '-',
            ];
        })->values()->all();
    }

    /**
     * API: Marcar participaciones como vendidas (modo manual)
     * Solo para vendedores autenticados. Las participaciones deben estar asignadas al vendedor.
     */
    public function apiSellManual(Request $request)
    {
        $request->validate([
            'set_id' => 'required|integer|exists:sets,id',
            'desde' => 'required|integer|min:1',
            'hasta' => 'required|integer|min:1',
            'payment_method' => 'nullable|string|in:efectivo,bizum,transferencia,omitir,otro',
        ]);

        $user = $request->user();
        if (!$user->isSeller()) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos para realizar esta acción.'], 403);
        }

        $seller = Seller::where('user_id', $user->id)->where('status', Seller::STATUS_ACTIVE)->first();
        if (!$seller) {
            return response()->json(['success' => false, 'message' => 'Vendedor no encontrado o inactivo.'], 403);
        }

        if ($request->desde > $request->hasta) {
            return response()->json(['success' => false, 'message' => 'El rango desde no puede ser mayor que hasta.'], 422);
        }

        try {
            $totalEnRango = $request->hasta - $request->desde + 1;
            $paymentMethod = $request->payment_method;

            DB::beginTransaction();
            $participations = Participation::where('set_id', $request->set_id)
                ->whereBetween('participation_number', [$request->desde, $request->hasta])
                ->where('seller_id', $seller->id)
                ->where('status', 'asignada')
                ->lockForUpdate()
                ->get();

            if ($participations->isEmpty()) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'No hay participaciones asignadas a ti en ese rango o ya están vendidas.'
                ], 422);
            }

            if ($participations->count() < $totalEnRango) {
                DB::rollBack();
                $noAsignadas = $totalEnRango - $participations->count();
                return response()->json([
                    'success' => false,
                    'message' => "Hay {$noAsignadas} participaciones en el rango que no están asignadas a ti o están anuladas."
                ], 422);
            }

            $set = $participations->first()->set()->with('reserve')->first();
            $pricePerParticipation = $set->pricePerParticipation();

            foreach ($participations as $participation) {
                $participation->markAsSold($seller->id, $pricePerParticipation, [], $paymentMethod);
            }
            DB::commit();

            $this->recordSaleConsentIfRequested($request, $user, [
                'channel' => 'manual',
                'set_id' => (int) $request->set_id,
                'seller_id' => $seller->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => "Se marcaron {$participations->count()} participaciones como vendidas.",
                'count' => $participations->count()
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al registrar la venta: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * API: Vender participaciones digitales a un usuario existente.
     * Acepta set_id (venta por set asignado) O entity_id + lottery_id (pool: cualquier vendedor de la entidad vende del total disponible).
     */
    public function apiSellDigital(Request $request)
    {
        $request->validate([
            'set_id' => 'nullable|integer|exists:sets,id',
            'entity_id' => 'nullable|integer|exists:entities,id',
            'lottery_id' => 'nullable|integer|exists:lotteries,id',
            'reserve_id' => 'nullable|integer|exists:reserves,id',
            'quantity' => 'required|integer|min:1',
            'buyer_email' => 'required|email',
            'payment_method' => 'nullable|string|in:efectivo,bizum,transferencia,omitir,otro',
        ]);

        $user = $request->user();
        if (!$user->isSeller()) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos para realizar esta acción.'], 403);
        }

        $buyer = User::where('email', $request->buyer_email)->first();
        if (!$buyer) {
            return response()->json([
                'success' => false,
                'message' => 'El correo no está registrado. Solo se puede vender a usuarios que ya tengan cuenta.',
            ], 422);
        }

        $seller = Seller::where('user_id', $user->id)->where('status', Seller::STATUS_ACTIVE)->first();
        if (!$seller) {
            return response()->json(['success' => false, 'message' => 'Vendedor no encontrado o inactivo.'], 403);
        }

        $pendingService = app(PendingDigitalSaleService::class);
        $usePool = $request->filled('entity_id') && $request->filled('lottery_id');
        $reserveId = $request->filled('reserve_id') ? (int) $request->reserve_id : null;
        $pendingService->releaseExpiredForDigitalContext(
            $usePool ? (int) $request->entity_id : null,
            $usePool ? (int) $request->lottery_id : null,
            $request->filled('set_id') ? (int) $request->set_id : null,
        );

        if ($usePool) {
            if (!$seller->entities()->where('entities.id', $request->entity_id)->exists()) {
                return response()->json(['success' => false, 'message' => 'No tienes acceso a esta entidad.'], 403);
            }
            if ($reserveId) {
                $reserveOk = \App\Models\Reserve::query()
                    ->where('id', $reserveId)
                    ->where('entity_id', $request->entity_id)
                    ->where('lottery_id', $request->lottery_id)
                    ->exists();
                if (! $reserveOk) {
                    return response()->json(['success' => false, 'message' => 'La reserva no pertenece a esta entidad y sorteo.'], 422);
                }
            }
            $participations = $pendingService->selectDigitalParticipations(
                $seller,
                (int) $request->quantity,
                null,
                (int) $request->entity_id,
                (int) $request->lottery_id,
                $reserveId
            );
        } else {
            if (!$request->filled('set_id')) {
                return response()->json(['success' => false, 'message' => 'Indica set_id o entity_id + lottery_id.'], 422);
            }
            $set = \App\Models\Set::with('reserve')->findOrFail($request->set_id);
            if (($set->digital_participations ?? 0) <= 0) {
                return response()->json(['success' => false, 'message' => 'Este set no es de participaciones digitales.'], 422);
            }
            if (! app(ManagementFeeService::class)->allowsDigitalSale($set)) {
                return response()->json([
                    'success' => false,
                    'message' => app(ManagementFeeService::class)->digitalSaleBlockedMessage(),
                    'management_fee_pending' => true,
                ], 422);
            }
            if (! $seller->entities()->where('entities.id', $set->entity_id)->exists()) {
                return response()->json(['success' => false, 'message' => 'No tienes acceso a esta entidad.'], 403);
            }
            $participations = app(PendingDigitalSaleService::class)
                ->queryDigitalDisponibleForSet((int) $request->set_id)
                ->orderBy('participation_number')
                ->limit($request->quantity)
                ->get();
        }

        if ($participations->count() < $request->quantity) {
            return response()->json([
                'success' => false,
                'message' => 'No hay suficientes participaciones digitales disponibles. Disponibles: ' . $participations->count(),
            ], 422);
        }

        $set = $participations->first()->set ?? \App\Models\Set::with('reserve')->find($participations->first()->set_id);
        if (!$set) {
            return response()->json(['success' => false, 'message' => 'Error al obtener el set.'], 500);
        }

        $pricePerParticipation = $set->pricePerParticipation();
        $saleAmount = $participations->count() * $pricePerParticipation;
        $paymentMethod = $request->payment_method;

        try {
            DB::beginTransaction();
            try {
                app(PendingDigitalSaleService::class)->lockStillAvailable($participations);
            } catch (\InvalidArgumentException $e) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
            }
            foreach ($participations as $p) {
                $p->markAsSold($seller->id, $pricePerParticipation, [
                    'user_id' => $buyer->id,
                    'email' => $buyer->email,
                ], $paymentMethod);
            }
            DB::commit();

            $this->recordSaleConsentIfRequested($request, $user, [
                'channel' => 'digital',
                'seller_id' => $seller->id,
                'buyer_id' => $buyer->id,
            ]);

            try {
                app(\App\Services\DigitalParticipationNotificationService::class)->sendPurchaseConfirmation(
                    $buyer,
                    $participations,
                    (float) $saleAmount,
                    ['source' => 'api_sell_digital', 'seller_id' => $seller->id]
                );
            } catch (\Throwable $e) {
                \Log::warning('Fallo enviando confirmación venta digital API: '.$e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => 'Venta digital registrada. ' . $participations->count() . ' participaciones vinculadas al cliente.',
                'count' => $participations->count(),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al registrar la venta: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * API: Reservar venta digital para comprador no registrado y enviar email de registro web.
     */
    public function apiSellDigitalPending(Request $request, PendingDigitalSaleService $pendingService)
    {
        $request->validate([
            'set_id' => 'nullable|integer|exists:sets,id',
            'entity_id' => 'nullable|integer|exists:entities,id',
            'lottery_id' => 'nullable|integer|exists:lotteries,id',
            'reserve_id' => 'nullable|integer|exists:reserves,id',
            'quantity' => 'required|integer|min:1',
            'buyer_email' => 'nullable|email',
            'buyer_phone' => 'nullable|string|max:20',
            'notify_channel' => 'nullable|string|in:email,sms,whatsapp',
            'payment_method' => 'nullable|string|in:efectivo,bizum,transferencia,omitir,otro',
        ]);

        $user = $request->user();
        if (! $user->isSeller()) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos para realizar esta acción.'], 403);
        }

        $seller = Seller::where('user_id', $user->id)->where('status', Seller::STATUS_ACTIVE)->first();
        if (! $seller) {
            return response()->json(['success' => false, 'message' => 'Vendedor no encontrado o inactivo.'], 403);
        }

        $buyerEmail = trim((string) $request->input('buyer_email', ''));
        $buyerPhone = trim((string) $request->input('buyer_phone', ''));
        $notifyChannel = $request->input('notify_channel');

        if ($buyerEmail === '' && $buyerPhone === '') {
            return response()->json([
                'success' => false,
                'message' => 'Debes indicar el email o el teléfono del comprador.',
            ], 422);
        }

        if ($buyerEmail !== '' && User::where('email', $buyerEmail)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'El correo ya está registrado. Usa la venta directa.',
            ], 422);
        }

        if ($request->filled('set_id')) {
            $setForFee = \App\Models\Set::query()->find((int) $request->set_id);
            if ($setForFee && ! app(ManagementFeeService::class)->allowsDigitalSale($setForFee)) {
                return response()->json([
                    'success' => false,
                    'message' => app(ManagementFeeService::class)->digitalSaleBlockedMessage(),
                    'management_fee_pending' => true,
                ], 422);
            }
        }

        try {
            $pending = $pendingService->createPendingSale(
                $seller,
                $user,
                $buyerEmail !== '' ? $buyerEmail : null,
                (int) $request->quantity,
                $request->payment_method,
                $request->set_id ? (int) $request->set_id : null,
                $request->entity_id ? (int) $request->entity_id : null,
                $request->lottery_id ? (int) $request->lottery_id : null,
                $buyerPhone !== '' ? $buyerPhone : null,
                $notifyChannel,
                $request->filled('reserve_id') ? (int) $request->reserve_id : null,
            );

            $initialSmsSent = false;
            try {
                $initialSmsSent = $pendingService->sendInitialSmsIfNeeded($pending);
                $pending->refresh();
            } catch (\Throwable $e) {
                \Log::warning('SMS inicial venta digital #'.$pending->id.': '.$e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => $pending->usesEmailChannel()
                    ? 'Se ha enviado un correo al comprador para completar el registro.'
                    : ($initialSmsSent
                        ? 'Venta registrada y SMS enviado al comprador.'
                        : 'Venta registrada. Envía el mensaje al comprador desde la pantalla de confirmación.'),
                'pending_id' => $pending->id,
                'buyer_registration_url' => $pending->registrationUrlForShare(),
                'valid_until' => $pending->valid_until?->toIso8601String(),
                'quantity' => $pending->quantity,
                'notify_channel' => $pending->notify_channel,
                'masked_buyer_contact' => $pending->maskedBuyerContact(),
                'initial_notify_sent' => $pending->usesEmailChannel() || $initialSmsSent,
                'buyer_sms_sent_count' => (int) ($pending->buyer_sms_sent_count ?? 0),
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \Log::error('apiSellDigitalPending: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error al reservar la venta: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     */
    private function shouldCreateSettlement($paymentMethod): bool
    {
        return in_array($paymentMethod, ['efectivo', 'bizum', 'transferencia'], true);
    }

    /**
     * Crear registro en seller_settlements por venta desde la app.
     * Misma lógica que el backoffice: total_amount, paid_amount, pending_amount, total_participations.
     */
    private function createSellerSettlementFromSale($seller, $participations, $set, $saleAmount, $paymentMethod, $userId)
    {
        $lotteryId = $set->reserve->lottery_id ?? null;
        if (!$lotteryId) {
            return;
        }

        $paymentMethod = in_array($paymentMethod, ['efectivo', 'bizum', 'transferencia'], true) ? $paymentMethod : 'otro';
        $pricePerParticipation = $set->pricePerParticipation();
        $now = now();

        // Obtener TODAS las participaciones (asignada+vendida+pagada) del vendedor para este sorteo
        $allParticipations = Participation::where('seller_id', $seller->id)
            ->whereHas('set.reserve', fn ($q) => $q->where('lottery_id', $lotteryId))
            ->whereIn('status', ['asignada', 'vendida', 'pagada'])
            ->with('set')
            ->get();

        $totalParticipations = $allParticipations->count();
        $totalAmount = $allParticipations->sum(fn ($p) => (float) ($p->set?->pricePerParticipation() ?? 0));

        // Obtener lo ya pagado en liquidaciones previas
        $previousPaid = SellerSettlement::where('seller_id', $seller->id)
            ->where('lottery_id', $lotteryId)
            ->sum('paid_amount');

        $totalPaidWithNew = $previousPaid + $saleAmount;
        $pendingAmount = $totalAmount - $totalPaidWithNew;
        $calculatedParticipations = $pricePerParticipation > 0 ? round($saleAmount / $pricePerParticipation, 2) : 0;

        $settlement = SellerSettlement::create([
            'seller_id' => $seller->id,
            'lottery_id' => $lotteryId,
            'user_id' => $userId,
            'total_amount' => $totalAmount,
            'paid_amount' => $saleAmount,
            'pending_amount' => $pendingAmount,
            'total_participations' => $totalParticipations,
            'calculated_participations' => $calculatedParticipations,
            'settlement_date' => $now->format('Y-m-d'),
            'settlement_time' => $now->format('H:i:s'),
            'notes' => 'Venta registrada desde app'
        ]);

        SellerSettlementPayment::create([
            'seller_settlement_id' => $settlement->id,
            'amount' => $saleAmount,
            'payment_method' => $paymentMethod,
            'notes' => 'Venta - ' . ucfirst($paymentMethod),
            'payment_date' => $now
        ]);
    }

    /**
     * API: Marcar participación como vendida por escaneo QR
     * La referencia proviene del código QR de la participación física.
     */
    public function apiSellByQr(Request $request)
    {
        $request->validate([
            'referencia' => 'required|string',
            'desde' => 'nullable|integer|min:1',
            'hasta' => 'nullable|integer|min:1',
            'payment_method' => 'nullable|string|in:efectivo,bizum,transferencia,omitir,otro',
        ]);

        $user = $request->user();
        if (!$user->isSeller()) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos para realizar esta acción.'], 403);
        }

        $seller = Seller::where('user_id', $user->id)->where('status', Seller::STATUS_ACTIVE)->first();
        if (!$seller) {
            return response()->json(['success' => false, 'message' => 'Vendedor no encontrado o inactivo.'], 403);
        }

        // Buscar set y participación por referencia (contenido del QR)
        $set = \App\Models\Set::whereNotNull('tickets')->get()->first(function ($s) use ($request) {
            if (!is_array($s->tickets)) {
                return false;
            }
            foreach ($s->tickets as $ticket) {
                if (isset($ticket['r']) && $ticket['r'] == $request->referencia) {
                    return true;
                }
            }
            return false;
        });

        if (!$set) {
            return response()->json([
                'success' => false,
                'message' => 'Referencia no encontrada. Verifica que el código QR sea correcto.'
            ], 404);
        }

        // Si se proporciona rango desde/hasta, vender las libres y avisar si alguna ya estaba vendida/no disponible
        if ($request->filled('desde') && $request->filled('hasta')) {
            if ($request->desde > $request->hasta) {
                return response()->json(['success' => false, 'message' => 'El rango desde no puede ser mayor que hasta.'], 422);
            }

            try {
                $paymentMethod = $request->payment_method;
                DB::beginTransaction();

                $rangeParticipations = Participation::where('set_id', $set->id)
                    ->whereBetween('participation_number', [$request->desde, $request->hasta])
                    ->orderBy('participation_number')
                    ->lockForUpdate()
                    ->get();

                $sellable = $rangeParticipations->filter(
                    fn ($p) => (int) $p->seller_id === (int) $seller->id && $p->status === 'asignada'
                )->values();

                $skippedCodes = $rangeParticipations
                    ->reject(fn ($p) => (int) $p->seller_id === (int) $seller->id && $p->status === 'asignada')
                    ->map(fn ($p) => $p->display_participation_code ?: (string) $p->participation_number)
                    ->values()
                    ->all();

                if ($sellable->isEmpty()) {
                    DB::rollBack();
                    $detail = $skippedCodes !== []
                        ? ' Participaciones no disponibles o ya vendidas: '.implode(', ', $skippedCodes).'.'
                        : '';
                    return response()->json([
                        'success' => false,
                        'message' => 'No hay participaciones disponibles asignadas a ti en ese rango.'.$detail,
                        'skipped_codes' => $skippedCodes,
                    ], 422);
                }

                $set = $sellable->first()->set()->with('reserve')->first();
                $pricePerParticipation = $set->pricePerParticipation();

                foreach ($sellable as $participation) {
                    $participation->markAsSold($seller->id, $pricePerParticipation, [], $paymentMethod);
                }
                DB::commit();

                $this->recordSaleConsentIfRequested($request, $user, [
                    'channel' => 'qr_range',
                    'set_id' => (int) $set->id,
                    'seller_id' => $seller->id,
                    'referencia' => $request->referencia,
                ]);

                $soldNumbers = $sellable->pluck('participation_number')->map(fn ($n) => (int) $n)->all();
                $warningMessage = null;
                if ($skippedCodes !== []) {
                    $warningMessage = 'Aviso: las participaciones '.implode(', ', $skippedCodes).' ya estaban vendidas o no disponibles. Se han vendido solo las '.$sellable->count().' restantes libres para que puedas añadir otra si lo deseas.';
                }

                return response()->json([
                    'success' => true,
                    'message' => $warningMessage ?? "Se marcaron {$sellable->count()} participaciones como vendidas.",
                    'warning_message' => $warningMessage,
                    'count' => $sellable->count(),
                    'sold_numbers' => $soldNumbers,
                    'skipped_codes' => $skippedCodes,
                ]);
            } catch (\Exception $e) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
            }
        }

        // Marcar solo la participación escaneada
        $participationNumber = $set->participationNumberForReference((string) $request->referencia);

        if (!$participationNumber) {
            return response()->json(['success' => false, 'message' => 'Referencia no encontrada en el set.'], 404);
        }

        try {
            $paymentMethod = $request->payment_method;
            DB::beginTransaction();
            $participation = Participation::where('set_id', $set->id)
                ->where('participation_number', $participationNumber)
                ->where('seller_id', $seller->id)
                ->where('status', 'asignada')
                ->lockForUpdate()
                ->first();

            if (!$participation) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Esta participación no está asignada a ti o ya está vendida.'
                ], 422);
            }

            $set = $participation->set()->with('reserve')->first();
            $pricePerParticipation = $set->pricePerParticipation();

            $participation->markAsSold($seller->id, $pricePerParticipation, [], $paymentMethod);
            DB::commit();

            $this->recordSaleConsentIfRequested($request, $user, [
                'channel' => 'qr',
                'set_id' => (int) $set->id,
                'seller_id' => $seller->id,
                'referencia' => $request->referencia,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Participación marcada como vendida.',
                'participation' => [
                    'id' => $participation->id,
                    'participation_code' => $participation->display_participation_code,
                ]
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * API: Digitalizar participación escaneando QR (solo obtener información, no vender)
     * La referencia proviene del código QR de la participación física.
     */
    public function apiDigitalize(Request $request)
    {
        $request->validate([
            'referencia' => 'required|string',
        ]);

        $user = $request->user();
        if (!$user->isSeller()) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos para realizar esta acción.'], 403);
        }

        $seller = Seller::where('user_id', $user->id)->where('status', Seller::STATUS_ACTIVE)->first();
        if (!$seller) {
            return response()->json(['success' => false, 'message' => 'Vendedor no encontrado o inactivo.'], 403);
        }

        // Buscar set y participación por referencia (contenido del QR)
        $set = \App\Models\Set::whereNotNull('tickets')->get()->first(function ($s) use ($request) {
            if (!is_array($s->tickets)) {
                return false;
            }
            foreach ($s->tickets as $ticket) {
                if (isset($ticket['r']) && $ticket['r'] == $request->referencia) {
                    return true;
                }
            }
            return false;
        });

        if (!$set) {
            return response()->json([
                'success' => false,
                'message' => 'Referencia no encontrada. Verifica que el código QR sea correcto.'
            ], 404);
        }

        $participationNumber = $set->participationNumberForReference((string) $request->referencia);

        if (!$participationNumber) {
            return response()->json(['success' => false, 'message' => 'Referencia no encontrada en el set.'], 404);
        }

        // Buscar la participación asignada al vendedor
        $participation = Participation::where('set_id', $set->id)
            ->where('participation_number', $participationNumber)
            ->where('seller_id', $seller->id)
            ->where('status', 'asignada')
            ->with(['set.reserve.lottery.lotteryType', 'set.entity', 'set.designFormats'])
            ->first();

        if (!$participation) {
            return response()->json([
                'success' => false,
                'message' => 'Esta participación no está asignada a ti o ya está vendida.'
            ], 422);
        }

        // Obtener información de la participación
        $set = $participation->set;
        $reserve = $set->reserve ?? null;
        $lottery = $reserve ? $reserve->lottery : null;
        $entity = $set->entity ?? null;
        $designFormat = $set->designFormats->first();

        // Obtener snapshot_path del design format
        $snapshotPath = null;
        if ($designFormat && $designFormat->snapshot_path) {
            $snapshotPath = asset('storage/' . $designFormat->snapshot_path);
        }

        $reservedDisplay = $this->formatReservedNumbersForDisplay($reserve);
        $numeroReservado = $reservedDisplay['numeroReservado'];
        $numerosReservados = $reservedDisplay['numerosReservados'];

        $amounts = $this->resolveSetParticipationAmounts($set);
        $totalPerParticipation = $amounts['total'];
        $donationPerParticipation = $amounts['donativo'];
        $playedPerParticipation = $amounts['jugado'];

        return response()->json([
            'success' => true,
            'message' => 'Participación digitalizada correctamente.',
            'participation' => [
                'id' => $participation->id,
                'participation_code' => $participation->display_participation_code,
                'numero' => $participation->participation_number,
                'referencia' => $request->referencia,
                'entity_name' => $entity ? $entity->name : '—',
                'entidad' => $entity ? $entity->name : '—',
                'draw_date' => $lottery && $lottery->draw_date ? $lottery->draw_date->format('Y-m-d') : null,
                'fechaSorteo' => $lottery && $lottery->draw_date ? $lottery->draw_date->format('d/m/y') : '—',
                'played_amount' => $playedPerParticipation,
                'importeJugado' => $playedPerParticipation,
                'donation_amount' => $donationPerParticipation,
                'donativo' => $donationPerParticipation,
                'amount' => $totalPerParticipation,
                'importeTotal' => $totalPerParticipation,
                'numeroReservado' => $numeroReservado,
                'numerosReservados' => $numerosReservados,
                'image' => $snapshotPath,
                'snapshot_path' => $snapshotPath,
                'set' => [
                    'id' => $set->id,
                    'reserve' => $reserve ? [
                        'entity' => $entity ? [
                            'name' => $entity->name
                        ] : null
                    ] : null
                ]
            ]
        ]);
    }

    /**
     * API: Historial de ventas del vendedor autenticado (para app móvil).
     * Devuelve las participaciones vendidas por el vendedor en formato listado para el historial.
     */
    public function apiGetMySales(Request $request)
    {
        $user = $request->user();
        if (!$user->isSeller()) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos para esta acción.'], 403);
        }

        $seller = Seller::where('user_id', $user->id)->where('status', Seller::STATUS_ACTIVE)->first();
        if (!$seller) {
            return response()->json(['success' => false, 'message' => 'Vendedor no encontrado.'], 403);
        }

        $pagination = ParticipationListPagination::parseFromRequest($request);
        $salesLimit = $pagination['enabled'] ? null : 200;
        $pendingLimit = $pagination['enabled'] ? null : 50;

        $participationsQuery = Participation::where('seller_id', $seller->id)
            ->where('status', 'vendida')
            ->with(['set.entity', 'set.reserve.lottery.lotteryType', 'set.designFormats'])
            ->orderBy('sale_date', 'desc')
            ->orderBy('sale_time', 'desc');

        if ($salesLimit !== null) {
            $participationsQuery->limit($salesLimit);
        }

        $participations = $participationsQuery->get();

        $historial = $participations->map(function ($p) use ($seller) {
            $set = $p->set;
            if (!$set) {
                return null;
            }
            $entity = $set->entity ?? null;
            $reserve = $set->reserve ?? null;
            $lottery = $reserve ? $reserve->lottery : null;
            $entidadNombre = $entity ? $entity->name : '—';
            $fechaSorteo = $lottery && $lottery->draw_date
                ? $lottery->draw_date->format('d/m/y')
                : '—';
            $amounts = $this->resolveSetParticipationAmounts($set);
            $importeJugado = $amounts['jugado'];
            $donativo = $amounts['donativo'];
            $importeTotal = $amounts['total'];
            // sale_date/sale_time se guardan en hora local de la aplicación: se envían con su desfase real.
            $saleDateTime = $p->sale_date
                ? \Carbon\Carbon::parse(
                    $p->sale_date->format('Y-m-d') . ' ' . ($p->sale_time ? (is_object($p->sale_time) ? $p->sale_time->format('H:i:s') : substr((string) $p->sale_time, 0, 8)) : '00:00:00'),
                    config('app.timezone')
                )->toIso8601String()
                : $p->updated_at->toIso8601String();

            // Obtener snapshot_path del design format
            $snapshotPath = null;
            $designFormat = $set->designFormats->first();
            if ($designFormat && $designFormat->snapshot_path) {
                $snapshotPath = asset('storage/' . $designFormat->snapshot_path);
            }

            $reservedDisplay = $this->formatReservedNumbersForDisplay($reserve);
            $numeroReservado = $reservedDisplay['numeroReservado'];
            $numerosReservados = $reservedDisplay['numerosReservados'];

            // Obtener número de referencia desde set.tickets (n en tickets es 1..N por set; participation_number puede ser global)
            $numeroReferencia = null;
            if ($set->tickets) {
                $tickets = is_array($set->tickets) ? $set->tickets : json_decode($set->tickets, true);
                if (is_array($tickets)) {
                    $minPn = $set->participations()->min('participation_number');
                    $indexInSet = $minPn !== null ? ($p->participation_number - $minPn + 1) : $p->participation_number;
                    foreach ($tickets as $ticket) {
                        if (isset($ticket['n']) && (int) $ticket['n'] === (int) $indexInSet) {
                            $numeroReferencia = $ticket['r'] ?? null;
                            break;
                        }
                    }
                }
            }

            // Método de pago: solo el registrado en la participación (sin asumir 'efectivo' ni copiar liquidaciones)
            $formaPago = is_string($p->payment_method) && trim($p->payment_method) !== ''
                ? trim($p->payment_method)
                : null;

            $isDigitalSet = $this->setIsDigitalOnly($set);
            $setLabel = $this->setHistorialLabel($set);
            $sorteoLabel = $this->lotteryHistorialLabel($lottery);

            return [
                'id' => $p->id,
                'tipo' => $isDigitalSet ? 'venta-digital' : 'venta',
                'fecha' => $saleDateTime,
                'formaPago' => $formaPago,
                'descripcion' => 'Participación ' . $entidadNombre,
                'sorteo' => $sorteoLabel,
                'fechaSorteo' => $fechaSorteo,
                'participacion' => [
                    'entidad' => $entidadNombre,
                    'sorteo' => $sorteoLabel,
                    'numero' => $numeroReservado,
                    'numeroReservado' => $numeroReservado,
                    'numerosReservados' => $numerosReservados,
                    'fechaSorteo' => $fechaSorteo,
                    'importeJugado' => $importeJugado,
                    'donativo' => $donativo > 0 ? $donativo : null,
                    'importeTotal' => $importeTotal,
                    'numeroParticipacion' => $p->display_participation_code ?? $p->participation_code ?? $p->participation_number . '/' . str_pad($p->participation_number, 4, '0', STR_PAD_LEFT),
                    'numeroReferencia' => $numeroReferencia ?? str_pad((string) $p->id, 19, '0', STR_PAD_LEFT),
                    'snapshotPath' => $snapshotPath,
                    'esDigital' => $isDigitalSet,
                    'setLabel' => $setLabel,
                    'set_number' => $set->set_number ?? null,
                ],
            ];
        })->filter()->values()->all();

        $pendingQuery = PendingDigitalSale::where('seller_id', $seller->id)
            ->pendingNotExpired()
            ->with(['entity', 'lottery.lotteryType', 'set', 'participations.set'])
            ->orderByDesc('created_at');

        if ($pendingLimit !== null) {
            $pendingQuery->limit($pendingLimit);
        }

        $pendingHistorial = $pendingQuery->get()
            ->map(function (PendingDigitalSale $p) {
                $smsNotify = app(\App\Services\DigitalSaleSmsService::class);
                $entity = $p->entity;
                $lottery = $p->lottery;
                $set = $p->set;
                if (! $set && $p->participations->isNotEmpty()) {
                    $set = $p->participations->first()->set;
                }
                if (! $lottery && $set) {
                    $set->loadMissing('reserve.lottery.lotteryType');
                    $lottery = $set->reserve?->lottery;
                }
                $entidadNombre = $entity ? $entity->name : '—';
                $fechaSorteo = $lottery && $lottery->draw_date
                    ? $lottery->draw_date->format('d/m/y')
                    : '—';
                $qty = (int) $p->quantity;
                $amounts = $this->resolveSetParticipationAmounts($set);
                $importeJugado = $amounts['jugado'];
                $donativo = $amounts['donativo'];
                $importeTotal = round($amounts['total'] * max(1, $qty), 2);
                $setLabel = $this->setHistorialLabel($set);
                $sorteoLabel = $this->lotteryHistorialLabel($lottery);

                return [
                    'id' => 'p-' . $p->id,
                    'pending_id' => $p->id,
                    'tipo' => 'venta-digital',
                    'fecha' => $p->created_at->toIso8601String(),
                    'formaPago' => $p->payment_method,
                    'quantity' => $qty,
                    'descripcion' => 'Venta digital ' . $entidadNombre . ' · Pendiente de registro',
                    'pendienteRegistro' => true,
                    'notify_channel' => $p->notify_channel,
                    'masked_buyer_contact' => $p->maskedBuyerContact(),
                    'valid_until' => $p->valid_until?->toIso8601String(),
                    'buyer_registration_url' => $p->registrationUrlForShare(),
                    'buyer_sms_sent_count' => (int) ($p->buyer_sms_sent_count ?? 0),
                    'buyer_sms_can_send' => $p->usesPhoneChannel() && $smsNotify->isEnabled() && $smsNotify->canSendToBuyer($p),
                    'buyer_sms_sends_remaining' => $p->usesPhoneChannel() ? $smsNotify->sendsRemaining($p) : 0,
                    'can_resend_email' => $p->usesEmailChannel() && $p->email && $p->isStillValid(),
                    'setLabel' => $setLabel,
                    'sorteo' => $sorteoLabel,
                    'fechaSorteo' => $fechaSorteo,
                    'participacion' => [
                        'entidad' => $entidadNombre,
                        'sorteo' => $sorteoLabel,
                        'numero' => $qty . ' dig.',
                        'fechaSorteo' => $fechaSorteo,
                        'importeJugado' => $importeJugado,
                        'donativo' => $donativo > 0 ? $donativo : null,
                        'importeTotal' => $importeTotal,
                        'clienteContactoEnmascarado' => $p->maskedBuyerContact(),
                        'notify_channel' => $p->notify_channel,
                        'pendienteRegistro' => true,
                        'validUntil' => $p->valid_until?->format('d/m/Y'),
                        'esDigital' => true,
                        'setLabel' => $setLabel,
                        'set_number' => $set?->set_number,
                        'buyer_registration_url' => $p->registrationUrlForShare(),
                    ],
                ];
            })
            ->all();

        $historial = collect($historial)
            ->concat($pendingHistorial)
            ->sortByDesc(fn (array $i) => $i['fecha'] ?? '')
            ->values()
            ->all();

        $listed = ParticipationListPagination::apply($historial, $pagination, 'fecha');
        $historial = $listed['data'];

        $notify = app(\App\Services\DigitalSaleBuyerNotifyService::class);

        $payload = array_merge([
            'success' => true,
            'historial' => $historial,
        ], $notify->configPayload());

        if ($listed['meta'] !== null) {
            $payload['meta'] = $listed['meta'];
        }

        return response()->json($payload);
    }

    public function apiWhatsAppConfig()
    {
        return response()->json(array_merge(
            ['success' => true],
            app(\App\Services\DigitalSaleBuyerNotifyService::class)->configPayload()
        ));
    }

    /**
     * Envía SMS al comprador vía httpSMS (si está activo).
     */
    public function apiSendPendingDigitalNotify(Request $request, int $pendingId)
    {
        return $this->handleSendPendingDigitalNotify($request, $pendingId);
    }

    /**
     * Reenvía el correo de registro al email fijado en la venta pendiente.
     */
    public function apiResendPendingDigitalEmail(Request $request, int $pendingId, PendingDigitalSaleService $pendingService)
    {
        $user = $request->user();
        if (! $user->isSeller()) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos para esta acción.'], 403);
        }

        $seller = Seller::where('user_id', $user->id)->where('status', Seller::STATUS_ACTIVE)->first();
        if (! $seller) {
            return response()->json(['success' => false, 'message' => 'Vendedor no encontrado.'], 403);
        }

        $pending = PendingDigitalSale::query()
            ->where('seller_id', $seller->id)
            ->where('id', $pendingId)
            ->pendingNotExpired()
            ->first();

        if (! $pending) {
            return response()->json([
                'success' => false,
                'message' => 'Venta pendiente no encontrada o caducada.',
            ], 422);
        }

        try {
            $pendingService->resendRegistrationEmail($pending);

            return response()->json([
                'success' => true,
                'message' => 'Correo reenviado al comprador.',
                'masked_buyer_contact' => $pending->maskedBuyerContact(),
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \Log::error('apiResendPendingDigitalEmail: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'No se pudo reenviar el correo.',
            ], 500);
        }
    }

    /**
     * Enlace wa.me para reenvío manual (teléfono fijado en la venta; no editable).
     */
    public function apiGetPendingDigitalWhatsAppLink(Request $request, int $pendingId)
    {
        $user = $request->user();
        if (! $user->isSeller()) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos.'], 403);
        }

        $seller = Seller::where('user_id', $user->id)->where('status', Seller::STATUS_ACTIVE)->first();
        if (! $seller) {
            return response()->json(['success' => false, 'message' => 'Vendedor no encontrado.'], 403);
        }

        $pending = PendingDigitalSale::query()
            ->where('seller_id', $seller->id)
            ->where('id', $pendingId)
            ->pendingNotExpired()
            ->first();

        if (! $pending || ! $pending->buyer_phone) {
            return response()->json([
                'success' => false,
                'message' => 'Venta pendiente no encontrada o sin teléfono registrado.',
            ], 422);
        }

        $digits = ltrim((string) $pending->buyer_phone, '+');
        $message = \App\Services\DigitalSaleBuyerMessageBuilder::build($pending);
        $url = 'https://wa.me/'.$digits.'?text='.rawurlencode($message);

        return response()->json([
            'success' => true,
            'whatsapp_url' => $url,
            'masked_buyer_contact' => $pending->maskedBuyerContact(),
        ]);
    }

    /**
     * @deprecated Usar apiSendPendingDigitalNotify (alias histórico).
     */
    public function apiSendPendingDigitalWhatsApp(Request $request, int $pendingId)
    {
        return $this->handleSendPendingDigitalNotify($request, $pendingId);
    }

    private function handleSendPendingDigitalNotify(Request $request, int $pendingId)
    {
        $user = $request->user();
        if (! $user->isSeller()) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos para esta acción.'], 403);
        }

        $seller = Seller::where('user_id', $user->id)->where('status', Seller::STATUS_ACTIVE)->first();
        if (! $seller) {
            return response()->json(['success' => false, 'message' => 'Vendedor no encontrado.'], 403);
        }

        $request->validate([
            'phone' => 'nullable|string|max:20',
        ]);

        $notify = app(\App\Services\DigitalSaleBuyerNotifyService::class);
        if ($notify->preferredChannel() === 'manual') {
            return response()->json([
                'success' => false,
                'message' => 'SMS no está configurado. Activa DIGITAL_SALE_SMS_ENABLED y httpSMS (HTTPSMS_API_KEY, HTTPSMS_FROM_NUMBER) en el servidor.',
            ], 503);
        }

        try {
            $pending = $notify->findPendingForSeller($seller, $pendingId);
            if (! $pending) {
                return response()->json([
                    'success' => false,
                    'message' => 'Venta pendiente no encontrada, caducada o ya reclamada.',
                ], 422);
            }

            $phone = trim((string) $request->input('phone', ''));
            if ($phone === '') {
                $phone = (string) ($pending->buyer_phone ?? '');
            }
            if ($phone === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta venta no tiene teléfono de comprador registrado.',
                ], 422);
            }

            $result = $notify->sendToBuyer($seller, $pendingId, $phone);

            return response()->json([
                'success' => true,
                'message' => 'SMS enviado al comprador correctamente.',
                'channel' => $result['channel'],
                'message_sid' => $result['message_sid'],
                'buyer_sms_sent_count' => $result['buyer_sms_sent_count'] ?? null,
                'buyer_sms_sends_remaining' => $result['buyer_sms_sends_remaining'] ?? null,
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \Log::error('apiSendPendingDigitalNotify: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Búsqueda global por número de referencia (desplegable del topbar).
     * Solo busca si el término tiene al menos config('partilot.search_min_chars') caracteres.
     */
    public function searchByReference(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:100']);
        $q = trim((string) $request->input('q', ''));
        $minChars = (int) config('partilot.search_min_chars', 6);
        if ($q === '' || strlen($q) < $minChars) {
            return response()->json(['results' => []]);
        }
        $maxResults = 20;
        $candidates = [];
        $sets = \App\Models\Set::whereNotNull('tickets')->get();
        foreach ($sets as $set) {
            if (!is_array($set->tickets)) {
                continue;
            }
            foreach ($set->tickets as $ticket) {
                $ref = $ticket['r'] ?? null;
                if ($ref !== null && (str_starts_with((string) $ref, $q) || str_contains((string) $ref, $q))) {
                    $candidates[] = [
                        'set_id' => $set->id,
                        'participation_number' => $set->participationNumberForTicket($ticket),
                        'referencia' => (string) $ref,
                    ];
                    if (count($candidates) >= $maxResults * 2) {
                        break 2;
                    }
                }
            }
        }
        $results = [];
        $user = auth()->user();
        foreach (array_slice($candidates, 0, $maxResults) as $c) {
            if ($c['participation_number'] === null) {
                continue;
            }
            $participation = Participation::where('set_id', $c['set_id'])
                ->where('participation_number', $c['participation_number'])
                ->forUser($user)
                ->with(['set.reserve.lottery', 'set.entity', 'set.designFormats'])
                ->first();
            if (!$participation) {
                continue;
            }
            $row = $this->formatParticipationForWallet($participation, $c['referencia']);
            $row['status'] = $participation->status;
            $row['status_text'] = $participation->status_text;
            $row['detail_url'] = route('participations.show', $participation->id);
            $results[] = $row;
        }
        return response()->json(['results' => $results]);
    }

    /**
     * Buscar set y número de participación por referencia (campo 'r' del ticket).
     */
    private function findSetAndParticipationNumberByReference(string $referencia, ?string $signature = null): ?array
    {
        $referencia = ParticipationTicketReference::normalize($referencia) ?? '';
        if ($referencia === '' || ParticipationTicketReference::authenticationError($referencia, $signature) !== null) {
            return null;
        }

        $set = \App\Models\Set::whereNotNull('tickets')->get()->first(function ($s) use ($referencia) {
            if (!is_array($s->tickets)) {
                return false;
            }
            foreach ($s->tickets as $ticket) {
                if (isset($ticket['r']) && $ticket['r'] == $referencia) {
                    return true;
                }
            }
            return false;
        });
        if (!$set) {
            return null;
        }
        $participationNumber = $set->participationNumberForReference($referencia);
        return $participationNumber !== null ? ['set' => $set, 'participation_number' => $participationNumber] : null;
    }

    private function setHistorialLabel(?\App\Models\Set $set): ?string
    {
        if (! $set) {
            return null;
        }
        $name = trim((string) ($set->set_name ?? ''));
        if ($name !== '') {
            return $name;
        }
        $num = (int) ($set->set_number ?? 0);

        return $num > 0 ? 'Set '.$num : null;
    }

    private function setIsDigitalOnly(?\App\Models\Set $set): bool
    {
        if (! $set) {
            return false;
        }

        return ($set->digital_participations ?? 0) > 0
            && (int) ($set->physical_participations ?? 0) <= 0;
    }

    private function lotteryHistorialLabel(?\App\Models\Lottery $lottery): string
    {
        return $lottery ? $lottery->displayLabel() : '—';
    }

    /**
     * Números de la reserva para mostrar en cartera/detalle.
     * Cada participación juega TODOS los números de la reserva (no 1:1 por índice).
     *
     * @return array{numeroReservado: string, numerosReservados: array<int, string>}
     */
    private function formatReservedNumbersForDisplay($reserve): array
    {
        $nums = [];
        if ($reserve && $reserve->reservation_numbers) {
            $raw = is_array($reserve->reservation_numbers)
                ? $reserve->reservation_numbers
                : json_decode($reserve->reservation_numbers, true);
            if (is_array($raw)) {
                foreach ($raw as $n) {
                    $s = trim((string) $n);
                    if ($s !== '') {
                        $nums[] = $s;
                    }
                }
            }
        }

        return [
            'numeroReservado' => count($nums) > 0 ? implode(' - ', $nums) : '—',
            'numerosReservados' => $nums,
        ];
    }

    /**
     * Formatear participación para respuesta de cartera/detalle (entidad, fecha, importes, nº referencia).
     */
    /**
     * Calcula importe jugado, donativo y total por participación teniendo en cuenta sets multinúmero.
     */
    private function resolveSetParticipationAmounts(Set $set): array
    {
        $total = round($set->pricePerParticipation(), 2);
        $donativo = round((float) ($set->donation_amount ?? 0), 2);
        $jugado = max(0.0, round($total - $donativo, 2));

        return [
            'jugado' => $jugado,
            'donativo' => $donativo,
            'total' => $total,
        ];
    }

    private function formatParticipationForWallet(Participation $participation, string $referencia): array
    {
        $set = $participation->set()->with(['reserve.lottery', 'entity.administration', 'designFormats'])->first();
        $reserve = $set->reserve ?? null;
        $lottery = $reserve ? $reserve->lottery : null;
        $entity = $set->entity ?? null;
        $publicCheck = app(\App\Services\ParticipationPublicCheckService::class);
        $designFormat = $set ? $publicCheck->resolveDesignForSet($set) : null;
        $snapshotPath = null;
        if ($designFormat && $designFormat->snapshot_path) {
            $snapshotPath = asset('storage/'.ltrim((string) $designFormat->snapshot_path, '/'));
        }
        $previewImageUrl = url('/comprobar-participaciones/imagen?ref='.urlencode($referencia));
        $reservedDisplay = $this->formatReservedNumbersForDisplay($reserve);
        $numeroReservado = $reservedDisplay['numeroReservado'];
        $numerosReservados = $reservedDisplay['numerosReservados'];
        $numeroReferencia = $referencia;
        if ($set->tickets) {
            $tickets = is_array($set->tickets) ? $set->tickets : json_decode($set->tickets, true);
            if (is_array($tickets)) {
                $minPn = $set->participations()->min('participation_number');
                $indexInSet = $minPn !== null ? ($participation->participation_number - $minPn + 1) : $participation->participation_number;
                foreach ($tickets as $ticket) {
                    if (isset($ticket['n']) && (int) $ticket['n'] === (int) $indexInSet) {
                        $numeroReferencia = $ticket['r'] ?? $referencia;
                        break;
                    }
                }
            }
        }
        $amounts = $this->resolveSetParticipationAmounts($set);
        $importeJugado = $amounts['jugado'];
        $donativo = $amounts['donativo'];
        $importeTotal = $amounts['total'];
        $participationCode = $participation->participation_code ?? '';
        $isDigital = str_starts_with($participationCode, '1D/') || $this->setIsDigitalOnly($set);
        $administration = $entity?->administration;
        $prepagoService = app(\App\Services\PrepagoCodigosService::class);
        $drawStatus = $publicCheck->resolveDrawStatus($lottery);
        $prizeInfo = app(ApiController::class)->getPrizeInfoForReference($numeroReferencia);

        $prizeAmount = (float) ($prizeInfo['prize_amount'] ?? 0);
        $gate = ($drawStatus === 'completed' && ! empty($prizeInfo['has_won']) && $prizeAmount > 0)
            ? $this->prizePaymentService()->evaluateOnlineCollection($participation, $prizeAmount)
            : [];

        return array_merge([
            'id' => $participation->id,
            'referencia' => $referencia,
            'entidad' => $entity ? $entity->name : '—',
            'entity_id' => $entity ? (int) $entity->id : null,
            'administration_id' => $administration ? (int) $administration->id : null,
            'can_generate_recharge_code' => $prepagoService->canGenerateCodes($administration) || $prepagoService->hasOrphanFallbackAvailable(),
            'can_donate' => (bool) ($entity?->is_non_profit ?? false),
            'can_issue_donation_certificate' => (bool) ($entity?->is_non_profit ?? false),
            'can_gift' => app(ParticipationGiftService::class)->isGiftableBeforeDraw($participation)
                && ! $participation->collected_at
                && ! $participation->donated_at
                && ! $participation->isWalletStorage(),
            'sorteo' => $this->lotteryHistorialLabel($lottery),
            'numero' => $participation->participation_number,
            'numeroReservado' => $numeroReservado,
            'numerosReservados' => $numerosReservados,
            'fechaSorteo' => $lottery && $lottery->draw_date ? $lottery->draw_date->format('d/m/y') : '—',
            'importeJugado' => $importeJugado,
            'donativo' => $donativo,
            'importeTotal' => $importeTotal,
            'numeroParticipacion' => $participation->display_participation_code ?? $participation->participation_code ?? ($participation->participation_number . '/0001'),
            'numeroReferencia' => $numeroReferencia,
            'snapshot_path' => $snapshotPath,
            'preview_image_url' => $previewImageUrl,
            'image' => $previewImageUrl ?: $snapshotPath,
            'draw_status' => $drawStatus,
            'draw_status_label' => $publicCheck->drawStatusLabel($drawStatus),
            'prize_info' => $prizeInfo,
            'premio' => (float) ($prizeInfo['prize_amount'] ?? 0),
            'premio_desglose' => $prizeInfo['breakdown'] ?? [],
            'has_won' => (bool) ($prizeInfo['has_won'] ?? false),
            'is_digital' => $isDigital,
            'esDigital' => $isDigital,
            'wallet_mode' => $participation->wallet_mode ?? ($participation->buyerNameIsWalletUserId() ? Participation::WALLET_MODE_DIGITAL : null),
            'is_storage' => $participation->isWalletStorage(),
            'requires_online_collection' => $participation->requiresOnlinePrizeCollection(),
            'storage_message' => $participation->isWalletStorage()
                ? \App\Services\LotteryDigitalizationService::STORAGE_WALLET_MESSAGE
                : null,
            'setLabel' => $this->setHistorialLabel($set),
            'set_number' => $set->set_number ?? null,
        ], $gate);
    }

    /**
     * API: Listar participaciones en la cartera del usuario (propias + recibidas como regalo).
     */
    public function apiGetWalletParticipations(Request $request)
    {
        $user = $request->user();
        // Modo Usuario de la app: cualquier cuenta autenticada (cliente, vendedor o gestor).
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }
        $pagination = ParticipationListPagination::parseFromRequest($request);
        $includeExpired = $pagination['enabled'] && $pagination['includeExpired'];
        $userId = (string) $user->id;
        $items = [];

        // Propias (buyer_name = user)
        $participations = Participation::where('buyer_name', $userId)
            ->with(['set.reserve.lottery', 'set.entity', 'set.designFormats', 'gift.toUser'])
            ->orderBy('updated_at', 'desc')
            ->get();

        $donationItemsByParticipationId = ParticipationDonationItem::query()
            ->whereIn('participation_id', $participations->pluck('id'))
            ->with('donation')
            ->get()
            ->keyBy('participation_id');

        $acceptedReceivedByParticipationId = ParticipationGift::query()
            ->where('to_user_id', $user->id)
            ->where('status', ParticipationGift::STATUS_ACCEPTED)
            ->with('fromUser')
            ->get()
            ->keyBy('participation_id');

        $apiController = app(ApiController::class);
        $giftService = app(ParticipationGiftService::class);
        foreach ($participations as $p) {
            $ref = $this->getReferenceFromParticipation($p);
            $item = $this->formatParticipationForWallet($p, $ref);
            $item['estado'] = 'activa';
            $item['gifted_to_email'] = null;
            if ($p->collected_at) {
                $item['estado'] = 'cobrada';
            } elseif ($p->donated_at) {
                $item['estado'] = 'donada';
                $donation = $donationItemsByParticipationId->get($p->id)?->donation;
                $donAmt = (float) ($donation?->importe_donacion ?? 0);
                $codAmt = (float) ($donation?->importe_codigo ?? 0);
                if ($donAmt > 0 && $codAmt > 0) {
                    $item['donation_modality'] = 'mixto';
                } elseif ($codAmt > 0 && $donAmt <= 0) {
                    $item['donation_modality'] = 'codigo';
                } else {
                    $item['donation_modality'] = 'donada';
                }
            } elseif ($acceptedReceived = $acceptedReceivedByParticipationId->get($p->id)) {
                $item['estado'] = 'regalada';
                $item = array_merge($item, $giftService->walletGiftFields($acceptedReceived, 'recipient'));
            } elseif ($p->relationLoaded('gift') && $p->gift && in_array($p->gift->status, [ParticipationGift::STATUS_PENDING, ParticipationGift::STATUS_ACCEPTED], true)) {
                $item['estado'] = 'regalada';
                $item = array_merge($item, $giftService->walletGiftFields($p->gift, 'sender'));
            }
            $prizeInfo = $apiController->getPrizeInfoForReference($ref);
            $item['premio'] = $prizeInfo['has_won'] ? $prizeInfo['prize_amount'] : null;
            $item['premio_desglose'] = $prizeInfo['breakdown'] ?? [];
            $item['prize_info'] = $prizeInfo;
            $item = $this->applyPrizePaymentGateToWalletItem($item, $p, $prizeInfo['prize_amount'] ?? null);
            $item = $this->applyWalletValidityToWalletItem($item, $p);
            if (! empty($item['wallet_expired']) && ! $includeExpired) {
                continue;
            }
            $item['fecha'] = $p->updated_at->toIso8601String();
            $items[] = $item;
        }

        // Pendientes de aceptar (aún no son propiedad del destinatario)
        $userEmail = strtolower((string) $user->email);
        $giftsReceived = ParticipationGift::query()
            ->where('status', ParticipationGift::STATUS_PENDING)
            ->where(function ($q) use ($user, $userEmail) {
                $q->where('to_user_id', $user->id)
                    ->orWhere(function ($q2) use ($userEmail) {
                        $q2->whereNull('to_user_id')
                            ->whereRaw('LOWER(to_email) = ?', [$userEmail]);
                    });
            })
            ->with(['participation.set.reserve.lottery', 'participation.set.entity', 'participation.set.designFormats', 'fromUser'])
            ->orderBy('created_at', 'desc')
            ->get();

        foreach ($giftsReceived as $gift) {
            $p = $gift->participation;
            if (! $p) {
                continue;
            }
            $ref = $this->getReferenceFromParticipation($p);
            $item = $this->formatParticipationForWallet($p, $ref);
            if ($p->collected_at) {
                $item['estado'] = 'cobrada';
            } elseif ($p->donated_at) {
                $item['estado'] = 'donada';
                $donation = $donationItemsByParticipationId->get($p->id)?->donation;
                $donAmt = (float) ($donation?->importe_donacion ?? 0);
                $codAmt = (float) ($donation?->importe_codigo ?? 0);
                if ($donAmt > 0 && $codAmt > 0) {
                    $item['donation_modality'] = 'mixto';
                } elseif ($codAmt > 0 && $donAmt <= 0) {
                    $item['donation_modality'] = 'codigo';
                } else {
                    $item['donation_modality'] = 'donada';
                }
            } else {
                $item['estado'] = 'pendiente_regalo';
            }
            $item = array_merge($item, $giftService->walletGiftFields($gift, 'recipient'));
            $item['gifted_to_email'] = null;
            $prizeInfo = $apiController->getPrizeInfoForReference($ref);
            $item['premio'] = $prizeInfo['has_won'] ? $prizeInfo['prize_amount'] : null;
            $item['premio_desglose'] = $prizeInfo['breakdown'] ?? [];
            $item['prize_info'] = $prizeInfo;
            $item = $this->applyPrizePaymentGateToWalletItem($item, $p, $prizeInfo['prize_amount'] ?? null);
            $item = $this->applyWalletValidityToWalletItem($item, $p);
            if (! empty($item['wallet_expired']) && ! $includeExpired) {
                continue;
            }
            $item['fecha'] = $gift->created_at->toIso8601String();
            $items[] = $item;
        }

        usort($items, function ($a, $b) {
            return ($b['id'] ?? 0) <=> ($a['id'] ?? 0);
        });

        $activeIds = array_values(array_map(static fn ($it) => $it['id'] ?? null, $items));
        $incremental = false;

        if ($request->filled('since') && ! $pagination['enabled']) {
            try {
                $since = \Carbon\Carbon::parse((string) $request->query('since'));
                $latestResultAt = \App\Models\LotteryResult::max('updated_at');
                $resultsChangedAfterSince = $latestResultAt
                    ? \Carbon\Carbon::parse((string) $latestResultAt)->gt($since)
                    : false;

                // Si ningún resultado de lotería cambió después de since, enviamos solo participaciones nuevas/actualizadas.
                if (! $resultsChangedAfterSince) {
                    $items = array_values(array_filter($items, static function ($it) use ($since) {
                        if (empty($it['fecha'])) {
                            return true;
                        }
                        try {
                            return \Carbon\Carbon::parse((string) $it['fecha'])->gt($since);
                        } catch (\Throwable $e) {
                            return true;
                        }
                    }));
                    $incremental = true;
                }
            } catch (\Throwable $e) {
                // Fallback a respuesta completa si since es inválido
            }
        }

        $listed = ParticipationListPagination::apply($items, $pagination, 'fecha');
        $payload = [
            'success' => true,
            'participations' => $listed['data'],
            'active_ids' => $activeIds,
            'incremental' => $incremental,
            'server_time' => now()->toIso8601String(),
        ];
        if ($listed['meta'] !== null) {
            $payload['meta'] = $listed['meta'];
        }

        return response()->json($payload);
    }

    /**
     * API: Participaciones cobrables/donables (tienen premio, no cobradas ni donadas).
     * Incluye propias del usuario (no regaladas) y las recibidas como regalo.
     */
    public function apiGetCobrables(Request $request)
    {
        $user = $request->user();
        // Permitir tanto usuarios (client) como vendedores (seller) cuando acceden como usuarios normales
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }
        $userId = (string) $user->id;
        $apiController = app(ApiController::class);
        $items = [];
        $addedIds = [];
        $reservedIds = ParticipationCollection::reservedParticipationIds();

        // 1) Propias (buyer_name = user), no regaladas, no cobradas, no donadas, con premio
        $participations = Participation::where('buyer_name', $userId)
            ->whereNull('collected_at')
            ->whereNull('donated_at')
            ->when(!empty($reservedIds), fn ($q) => $q->whereNotIn('id', $reservedIds))
            ->with(['set.reserve.lottery', 'set.entity.administration', 'set.designFormats', 'gift'])
            ->orderBy('updated_at', 'desc')
            ->get();

        foreach ($participations as $p) {
            if ($p->isWalletStorage()) {
                continue;
            }
            if ($p->relationLoaded('gift') && $p->gift && in_array($p->gift->status, [ParticipationGift::STATUS_PENDING, ParticipationGift::STATUS_ACCEPTED], true)) {
                continue; // regalada pendiente o aceptada por el destinatario
            }
            if (app(ParticipationWalletValidityService::class)->isParticipationWalletExpired($p)) {
                continue;
            }
            $ref = $this->getReferenceFromParticipation($p);
            $prizeInfo = $apiController->getPrizeInfoForReference($ref);
            if (!($prizeInfo['has_won'] && $prizeInfo['prize_amount'] > 0)) {
                continue; // sin premio
            }
            $item = $this->formatParticipationForWallet($p, $ref);
            $item['premio'] = $prizeInfo['prize_amount'];
            $gate = $this->prizePaymentService()->evaluateOnlineCollection($p, (float) $prizeInfo['prize_amount']);
            if (! $gate['cobrable']) {
                continue;
            }
            $item = array_merge($item, $gate);
            $items[] = $item;
            $addedIds[$p->id] = true;
        }

        // 2) Recibidas y aceptadas (buyer_name = user tras aceptar)
        $giftsReceived = ParticipationGift::where('to_user_id', $user->id)
            ->where('status', ParticipationGift::STATUS_ACCEPTED)
            ->with(['participation.set.reserve.lottery', 'participation.set.entity', 'participation.set.designFormats'])
            ->get();

        foreach ($giftsReceived as $gift) {
            $p = $gift->participation;
            if (! $p || isset($addedIds[$p->id])) {
                continue;
            }
            if ((string) $p->buyer_name !== $userId) {
                continue;
            }
            if ($p->collected_at || $p->donated_at) {
                continue;
            }
            if ($p->isWalletStorage()) {
                continue;
            }
            if (app(ParticipationWalletValidityService::class)->isParticipationWalletExpired($p)) {
                continue;
            }
            $ref = $this->getReferenceFromParticipation($p);
            $prizeInfo = $apiController->getPrizeInfoForReference($ref);
            if (!($prizeInfo['has_won'] && $prizeInfo['prize_amount'] > 0)) {
                continue;
            }
            $item = $this->formatParticipationForWallet($p, $ref);
            $item['premio'] = $prizeInfo['prize_amount'];
            $item['recibida_regalo'] = true;
            $gate = $this->prizePaymentService()->evaluateOnlineCollection($p, (float) $prizeInfo['prize_amount']);
            if (! $gate['cobrable']) {
                continue;
            }
            $item = array_merge($item, $gate);
            $items[] = $item;
            $addedIds[$p->id] = true;
        }

        return response()->json(['success' => true, 'participations' => $items]);
    }

    /**
     * API: Registrar cobro (marca participaciones como cobradas).
     * Valida nombre, apellidos, NIF e IBAN (formato español).
     */
    public function apiRegistrarCobro(Request $request)
    {
        $request->validate([
            'participation_ids' => 'required|array',
            'participation_ids.*' => 'integer|exists:participations,id',
            'nombre' => 'required|string|max:255',
            'apellidos' => 'required|string|max:255',
            'nif' => ['required', 'string', 'max:20', new \App\Rules\SpanishDocument],
            'iban' => ['required', 'string', new \App\Rules\SpanishIban],
            'importe_total' => 'required|numeric|min:0.01',
            'confirmacion_cobro_irreversible' => 'required|accepted',
        ], [
            'confirmacion_cobro_irreversible.accepted' => 'Debe confirmar que entiende que el cobro es irreversible.',
        ]);

        $user = $request->user();
        // Permitir tanto usuarios (client) como vendedores (seller) cuando acceden como usuarios normales
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }
        $userId = (string) $user->id;

        $allowedIds = $this->getParticipationIdsOwnedOrReceivedByUser($user);
        $reservedIds = array_merge(
            ParticipationCollection::reservedParticipationIds(),
            $this->pendingGiftParticipationIds()
        );
        $participations = Participation::whereIn('id', $request->participation_ids)
            ->whereIn('id', $allowedIds)
            ->whereNull('collected_at')
            ->when(!empty($reservedIds), fn ($q) => $q->whereNotIn('id', $reservedIds))
            ->get();

        if ($participations->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Ninguna participación válida para cobrar.'], 422);
        }

        $participations->load('set.reserve.lottery');
        $walletValidity = app(ParticipationWalletValidityService::class);
        foreach ($participations as $p) {
            if ($walletValidity->isParticipationWalletExpired($p)) {
                return $this->walletExpiredJsonResponse();
            }
            if ($p->isWalletStorage()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Las participaciones en almacén no se pueden cobrar online.',
                ], 422);
            }
        }

        // Multientidad: permitido solo si todas las entidades están habilitadas para cobro online
        $participations->load('set.entity');
        $multiCheck = $this->prizePaymentService()->canGroupMultientityTransfer(
            $participations->pluck('id')->all()
        );
        if (! $multiCheck['allowed']) {
            return response()->json(['success' => false, 'message' => $multiCheck['message']], 422);
        }

        $walletGuard = app(\App\Services\PrizeWalletOperationGuardService::class);
        if ($message = $walletGuard->assertEntitiesActive($participations)) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        $apiController = app(ApiController::class);
        $prizeInfoResolver = function ($p) use ($apiController) {
            $ref = $this->getReferenceFromParticipation($p);

            return $apiController->getPrizeInfoForReference($ref);
        };
        if ($message = $walletGuard->assertAllParticipationsHavePrize($participations, $prizeInfoResolver)) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        foreach ($participations as $p) {
            $ref = $this->getReferenceFromParticipation($p);
            $prizeInfo = $apiController->getPrizeInfoForReference($ref);
            $gate = $this->prizePaymentService()->evaluateOnlineCollection(
                $p,
                (float) ($prizeInfo['prize_amount'] ?? 0)
            );
            if (! $gate['cobrable']) {
                return response()->json([
                    'success' => false,
                    'message' => $gate['user_message'] ?? 'El cobro online no está habilitado para esta participación.',
                ], 422);
            }
        }

        $importeTotal = round((float) $request->importe_total, 2);
        if ($message = $walletGuard->assertPositiveAmount($importeTotal)) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }
        if ($message = $walletGuard->assertWithinGlobalCap($importeTotal)) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }
        if ($message = $walletGuard->assertAmountMatchesParticipations(
            $importeTotal,
            $participations,
            fn ($p) => $this->resolveParticipationWalletAmount($p)
        )) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        // Usar el importe total validado en servidor
        $participationIds = $participations->pluck('id')->toArray();
        $firstEntity = $participations->first()?->set?->entity;
        app(\App\Services\LegalAcceptanceService::class)->recordPrizeCollectionConfirmation(
            $user,
            $request,
            [
                'modalidad' => 'TRANSFERENCIA',
                'importe' => $importeTotal,
                'participation_ids' => $participationIds,
                'destino' => 'IBAN',
                'iban_last4' => substr(preg_replace('/\s+/', '', (string) $request->iban), -4),
                'entity_id' => $firstEntity?->id,
                'administration_id' => $firstEntity?->administration_id,
            ]
        );

        $token = ParticipationCollection::generateConfirmationToken();
        $expiresAt = now()->addHours(ParticipationCollection::verificationExpiryHours());

        $verificationMethod = (string) $request->input('verification_method', '');
        $verifiedInApp = false;

        if ($verificationMethod === 'password') {
            $password = (string) $request->input('password', '');
            if ($password === '' || ! \Illuminate\Support\Facades\Hash::check($password, (string) $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'La contraseña introducida no es correcta.',
                ], 422);
            }
            $verifiedInApp = true;
        } elseif ($verificationMethod === 'biometric') {
            if (! $request->boolean('biometric_confirmed')) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se ha podido verificar tu identidad biométrica.',
                ], 422);
            }
            $verifiedInApp = true;
        }

        try {
            // Transacción con bloqueo pesimista para evitar doble solicitud por doble clic concurrente
            $collection = DB::transaction(function () use ($participationIds, $participations, $user, $request, $importeTotal, $token, $expiresAt, $apiController, $verifiedInApp) {
                $locked = Participation::query()
                    ->whereIn('id', $participationIds)
                    ->lockForUpdate()
                    ->get(['id', 'status', 'collected_at']);

                foreach ($locked as $lp) {
                    if ($lp->collected_at !== null || $lp->status === 'pagada') {
                        throw new \RuntimeException('Una o más participaciones ya han sido cobradas.');
                    }
                }

                $alreadyReserved = ParticipationCollection::reservedParticipationIds();
                if (array_intersect($participationIds, $alreadyReserved) !== []) {
                    throw new \RuntimeException('Ya existe una solicitud de cobro pendiente de confirmación para alguna de estas participaciones.');
                }

                // Crear solicitud pendiente de verificación (doble opt-in por email)
                $col = ParticipationCollection::create([
                    'user_id' => $user->id,
                    'nombre' => $request->nombre,
                    'apellidos' => $request->apellidos,
                    'nif' => $request->nif,
                    'iban' => $request->iban,
                    'importe_total' => $importeTotal,
                    'status' => ParticipationCollection::STATUS_PENDING_VERIFICATION,
                    'confirmation_token' => $token,
                    'confirmation_sent_at' => now(),
                    'expires_at' => $expiresAt,
                    'collected_at' => null,
                ]);

                // Reservar participaciones (sin marcar collected_at hasta confirmar email)
                foreach ($participations as $p) {
                    $ref = $this->getReferenceFromParticipation($p);
                    $prizeInfo = $apiController->getPrizeInfoForReference($ref);
                    ParticipationCollectionItem::create([
                        'collection_id' => $col->id,
                        'participation_id' => $p->id,
                        'entity_id' => $p->set?->entity_id ?? $p->entity_id,
                        'amount' => (float) ($prizeInfo['prize_amount'] ?? 0),
                    ]);
                }

                return $col;
            });
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        if ($verifiedInApp) {
            try {
                $collection->confirmVerification();
            } catch (\Throwable $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return response()->json([
                'success' => true,
                'message' => 'Tu solicitud de cobro ha sido verificada y registrada correctamente.',
                'pending_verification' => false,
                'collected_count' => count($participationIds),
            ]);
        }

        // Flujo legacy sin verificación in-app: Email con enlace de confirmación / cancelación
        try {
            $collection->load('user');
            app(CommunicationEmailService::class)->sendAndLog(
                recipientEmail: (string) $user->email,
                recipientRole: 'usuario',
                recipientUser: $user,
                messageType: 'transfer_collection_verification',
                templateKey: null,
                mailClass: TransferCollectionVerificationMail::class,
                mailPayload: ['collection_id' => $collection->id],
                context: ['source' => 'api', 'user_id' => $user->id],
            );
        } catch (\Throwable $e) {
            \Log::warning('Fallo enviando email de verificación de cobro: '.$e->getMessage());
        }

        app(\App\Services\PaymentOperationAuditService::class)->log(
            operationType: \App\Models\PaymentOperationAuditLog::OP_COLLECTION_REQUESTED,
            userId: (int) $user->id,
            amount: $importeTotal,
            referenceType: 'participation_collection',
            referenceId: (int) $collection->id,
            context: ['participation_ids' => $participationIds],
            request: $request,
        );

        return response()->json([
            'success' => true,
            'message' => 'Revisa tu email y confirma la solicitud de cobro. Hasta entonces no se procesará el pago.',
            'pending_verification' => true,
            'collected_count' => 0,
        ]);
    }

    /**
     * API: Registrar donación (marca participaciones como donadas y genera código de recarga si aplica).
     * Valida participation_ids, importe_donacion, importe_codigo, y datos personales opcionales.
     */
    public function apiRegistrarDonacion(Request $request)
    {
        $request->validate([
            'participation_ids' => 'required|array',
            'participation_ids.*' => 'integer|exists:participations,id',
            'importe_donacion' => 'required|numeric|min:0',
            'importe_codigo' => 'required|numeric|min:0',
            'nombre' => 'nullable|string|max:255',
            'apellidos' => 'nullable|string|max:255',
            'nif' => ['nullable', 'string', 'max:20', new \App\Rules\SpanishDocument],
            'email' => 'nullable|email|max:255',
            'direccion' => 'nullable|string|max:255',
            'codigo_postal' => 'nullable|string|max:20',
            'ciudad' => 'nullable|string|max:120',
            'provincia' => 'nullable|string|max:120',
            'confirmacion_operacion_irreversible' => 'required|accepted',
            'confirmacion_donacion_irreversible' => (float) $request->input('importe_donacion', 0) > 0
                ? 'required|accepted'
                : 'nullable',
            'certificado_fiscal' => 'nullable|boolean',
        ], [
            'confirmacion_operacion_irreversible.accepted' => 'Debe confirmar que entiende que la operación es irreversible.',
            'confirmacion_donacion_irreversible.accepted' => 'Debe confirmar la donación de premio.',
        ]);

        $user = $request->user();
        // Permitir tanto usuarios (client) como vendedores (seller) cuando acceden como usuarios normales
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }
        $userId = (string) $user->id;

        $allowedIds = $this->getParticipationIdsOwnedOrReceivedByUser($user);
        $reservedIds = array_merge(
            ParticipationCollection::reservedParticipationIds(),
            $this->pendingGiftParticipationIds()
        );
        $participations = Participation::whereIn('id', $request->participation_ids)
            ->whereIn('id', $allowedIds)
            ->whereNull('collected_at')
            ->whereNull('donated_at')
            ->when(!empty($reservedIds), fn ($q) => $q->whereNotIn('id', $reservedIds))
            ->get();

        if ($participations->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Ninguna participación válida para donar.'], 422);
        }

        $participations->load('set.reserve.lottery');
        $walletValidity = app(ParticipationWalletValidityService::class);
        foreach ($participations as $p) {
            if ($walletValidity->isParticipationWalletExpired($p)) {
                return $this->walletExpiredJsonResponse();
            }
            if ($p->isWalletStorage()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Las participaciones en almacén no se pueden donar.',
                ], 422);
            }
        }

        // Todas las participaciones deben ser de la misma entidad
        $participations->load('set.entity.administration');
        $entityIds = $participations->map(fn ($p) => $p->set?->entity_id ?? $p->entity_id)->filter()->unique()->values();
        if ($entityIds->count() > 1) {
            return response()->json(['success' => false, 'message' => 'Solo puedes donar participaciones de la misma entidad.'], 422);
        }

        $walletGuard = app(\App\Services\PrizeWalletOperationGuardService::class);
        $entity = Entity::with('administration')->find($entityIds->first());
        if ($message = $walletGuard->assertEntityActive($entity)) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        $apiController = app(ApiController::class);
        $prizeInfoResolver = function ($p) use ($apiController) {
            $ref = $this->getReferenceFromParticipation($p);

            return $apiController->getPrizeInfoForReference($ref);
        };
        if ($message = $walletGuard->assertAllParticipationsHavePrize($participations, $prizeInfoResolver)) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        foreach ($participations as $p) {
            $ref = $this->getReferenceFromParticipation($p);
            $prizeInfo = $apiController->getPrizeInfoForReference($ref);
            $gate = $this->prizePaymentService()->evaluateOnlineCollection(
                $p,
                (float) ($prizeInfo['prize_amount'] ?? 0)
            );
            if (! $gate['cobrable']) {
                return response()->json([
                    'success' => false,
                    'message' => $gate['user_message'] ?? 'El cobro online no está habilitado para esta participación.',
                ], 422);
            }
        }

        $importeDonacion = round((float) $request->importe_donacion, 2);
        $importeCodigo = round((float) $request->importe_codigo, 2);
        $importeTotal = $importeDonacion + $importeCodigo;

        if ($importeDonacion > 0 && ! ($entity?->is_non_profit ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Esta entidad no puede emitir certificado de donación.',
            ], 422);
        }

        if ($request->boolean('certificado_fiscal') && ! ($entity?->is_non_profit ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Esta entidad no puede emitir certificado de donación.',
            ], 422);
        }

        if ($message = $walletGuard->assertPositiveAmount($importeTotal)) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }
        if ($message = $walletGuard->assertWithinGlobalCap($importeTotal)) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }
        if ($message = $walletGuard->assertAmountMatchesParticipations(
            $importeTotal,
            $participations,
            fn ($p) => $this->resolveParticipationWalletAmount($p)
        )) {
            return response()->json([
                'success' => false,
                'message' => 'La suma de donación y código no coincide con el importe total de las participaciones.',
            ], 422);
        }

        $administration = $entity?->administration;
        $prepagoService = app(\App\Services\PrepagoCodigosService::class);

        if ($importeCodigo > 0 && ! $prepagoService->canGenerateCodes($administration) && ! $prepagoService->hasOrphanFallbackAvailable()) {
            return response()->json([
                'success' => false,
                'message' => 'No hay ninguna administración disponible para generar códigos de recarga en este momento. Dona el importe total sin generar código.',
            ], 422);
        }

        if ($denyIdentity = $this->verifyActionIdentityIfPresent($request, $user)) {
            return $denyIdentity;
        }

        $certificadoFiscal = (bool) $request->boolean('certificado_fiscal');
        if ($importeDonacion > 0 && $certificadoFiscal) {
            $request->validate([
                'nombre' => 'required|string|max:255',
                'apellidos' => 'required|string|max:255',
                'nif' => ['required', 'string', 'max:20', new \App\Rules\SpanishDocument],
            ], [
                'nombre.required' => 'Indique su nombre para el certificado fiscal.',
                'apellidos.required' => 'Indique sus apellidos para el certificado fiscal.',
                'nif.required' => 'Indique su NIF/NIE para el certificado fiscal.',
            ]);
        }

        $participationIds = $participations->pluck('id')->toArray();
        $modalidad = $importeDonacion > 0 && $importeCodigo > 0
            ? 'DONACION_CODIGO'
            : ($importeDonacion > 0 ? 'DONACION' : 'CODIGO_RECARGA');

        // Generar código de recarga y persistir donación bajo lock por usuario + transacción atómica (anti doble clic / doble código)
        $userLock = Cache::lock('wallet_donate_user_' . $userId, 20);
        if (! $userLock->get()) {
            return response()->json([
                'success' => false,
                'message' => 'Ya hay una operación en curso para tu usuario. Espera unos segundos.',
            ], 429);
        }

        try {
            $txResult = DB::transaction(function () use (
                $request,
                $user,
                $entity,
                $administration,
                $prepagoService,
                $participationIds,
                $modalidad,
                $importeTotal,
                $importeDonacion,
                $importeCodigo,
                $certificadoFiscal
            ) {
                $lockedCount = Participation::whereIn('id', $participationIds)
                    ->whereNull('collected_at')
                    ->whereNull('donated_at')
                    ->lockForUpdate()
                    ->count();

                if ($lockedCount !== count($participationIds)) {
                    return [
                        'error' => response()->json([
                            'success' => false,
                            'message' => 'Alguna de las participaciones ya ha sido cobrada o donada.',
                        ], 422),
                    ];
                }

                $codigoRecarga = null;
                $targetAdministration = $administration;
                $isOrphanCode = false;
                $orphanStatus = null;
                $orphanAssignedAt = null;

                if ($importeCodigo > 0) {
                    if ($prepagoService->canGenerateCodes($administration)) {
                        $codigoRecarga = $prepagoService->generateCode($administration, $importeCodigo);
                        if ($codigoRecarga === null) {
                            return [
                                'error' => response()->json([
                                    'success' => false,
                                    'message' => 'No se pudo generar el código de recarga. Compruebe la configuración del servicio de códigos prepago o intente de nuevo más tarde.',
                                ], 502),
                            ];
                        }
                    } else {
                        $isOrphanCode = true;
                        $settings = \App\Models\PartilotBillingSetting::current();
                        $mode = $settings->orphan_code_routing_mode ?: \App\Models\PartilotBillingSetting::ORPHAN_MODE_BUHO_LOTERO;

                        if ($mode === \App\Models\PartilotBillingSetting::ORPHAN_MODE_MANUAL) {
                            $targetAdministration = null;
                            $orphanStatus = 'pending';
                        } elseif ($mode === \App\Models\PartilotBillingSetting::ORPHAN_MODE_AUTO_DISCRIMINATIVE) {
                            $targetAdministration = $prepagoService->pickDiscriminativeAdministration()
                                ?? $prepagoService->resolveBuhoLoteroAdministration($settings);
                            $codigoRecarga = $prepagoService->generateCode($targetAdministration, $importeCodigo);
                            if ($codigoRecarga === null) {
                                return [
                                    'error' => response()->json([
                                        'success' => false,
                                        'message' => 'No se pudo generar el código de recarga en la administración asignada. Intente de nuevo más tarde.',
                                    ], 502),
                                ];
                            }
                            $orphanStatus = 'assigned';
                            $orphanAssignedAt = now();
                        } else {
                            $targetAdministration = $prepagoService->resolveBuhoLoteroAdministration($settings);
                            $codigoRecarga = $prepagoService->generateCode($targetAdministration, $importeCodigo);
                            if ($codigoRecarga === null) {
                                return [
                                    'error' => response()->json([
                                        'success' => false,
                                        'message' => 'No se pudo generar el código de recarga en la administración por defecto. Intente de nuevo más tarde.',
                                    ], 502),
                                ];
                            }
                            $orphanStatus = 'assigned';
                            $orphanAssignedAt = now();
                        }
                    }
                }

                app(\App\Services\LegalAcceptanceService::class)->recordPrizeCollectionConfirmation(
                    $user,
                    $request,
                    [
                        'modalidad' => $modalidad,
                        'importe' => $importeTotal,
                        'participation_ids' => $participationIds,
                        'entity_id' => $entity?->id,
                        'administration_id' => $administration?->id,
                    ]
                );

                if ($importeDonacion > 0) {
                    app(\App\Services\LegalAcceptanceService::class)->recordPrizeDonationConfirmation(
                        $user,
                        $request,
                        [
                            'modalidad' => 'DONACION',
                            'importe_donado' => $importeDonacion,
                            'participation_ids' => $participationIds,
                            'certificado_fiscal' => $certificadoFiscal,
                            'entity_id' => $entity?->id,
                            'administration_id' => $administration?->id,
                            'entity_name' => $entity?->name,
                        ]
                    );
                }

                // Determinar si es anónima (sin datos personales completos)
                $anonima = empty($request->nombre) || empty($request->apellidos) || empty($request->nif);
                if ($certificadoFiscal && (
                    $anonima
                    || empty(trim((string) $request->input('email', '')))
                    || empty(trim((string) $request->input('direccion', '')))
                    || empty(trim((string) $request->input('codigo_postal', '')))
                    || empty(trim((string) $request->input('ciudad', '')))
                    || empty(trim((string) $request->input('provincia', '')))
                )) {
                    throw new \RuntimeException('Para emitir el certificado fiscal y presentarlo en Hacienda (Modelo 182) son obligatorios nombre, apellidos, NIF/NIE, email y dirección completa (calle, código postal, localidad y provincia).');
                }

                // Crear registro de donación
                $donation = ParticipationDonation::create([
                    'user_id' => $user->id,
                    'entity_id' => $entity?->id,
                    'target_administration_id' => $targetAdministration?->id,
                    'nombre' => $request->nombre,
                    'apellidos' => $request->apellidos,
                    'nif' => $request->nif,
                    'email' => $request->email,
                    'direccion' => $request->direccion,
                    'codigo_postal' => $request->codigo_postal,
                    'ciudad' => $request->ciudad,
                    'provincia' => $request->provincia,
                    'importe_donacion' => $importeDonacion,
                    'importe_codigo' => $importeCodigo,
                    'codigo_recarga' => $codigoRecarga,
                    'is_orphan_code' => $isOrphanCode,
                    'orphan_status' => $orphanStatus,
                    'orphan_assigned_at' => $orphanAssignedAt,
                    'anonima' => $anonima,
                    'certificado_fiscal' => $certificadoFiscal,
                ]);

                // Marcar participaciones como donadas en la tabla participations
                Participation::whereIn('id', $participationIds)->update(['donated_at' => now()]);

                // Asociar cada participación al registro de donación
                foreach ($participationIds as $pid) {
                    ParticipationDonationItem::create([
                        'donation_id' => $donation->id,
                        'participation_id' => $pid,
                    ]);
                }

                return [
                    'donation' => $donation,
                    'codigoRecarga' => $codigoRecarga,
                    'targetAdministration' => $targetAdministration,
                    'orphanStatus' => $orphanStatus,
                ];
            });
        } finally {
            optional($userLock)->release();
        }

        if (isset($txResult['error'])) {
            return $txResult['error'];
        }

        $donation = $txResult['donation'];
        $codigoRecarga = $txResult['codigoRecarga'];
        $targetAdministration = $txResult['targetAdministration'];
        $orphanStatus = $txResult['orphanStatus'];

        // Donación/código recarga: email de confirmación
        try {
            $donation->load('user');
            app(CommunicationEmailService::class)->sendAndLog(
                recipientEmail: (string) $user->email,
                recipientRole: 'usuario',
                recipientUser: $user,
                messageType: 'donation_code_confirmation',
                templateKey: null,
                mailClass: DonationCodeConfirmationMail::class,
                mailPayload: ['donation_id' => $donation->id],
                context: ['source' => 'api', 'user_id' => $user->id],
            );
        } catch (\Throwable $e) {
            \Log::warning('Fallo enviando email donación/código: '.$e->getMessage());
        }

        app(\App\Services\PaymentOperationAuditService::class)->log(
            operationType: \App\Models\PaymentOperationAuditLog::OP_DONATION,
            userId: (int) $user->id,
            amount: $importeTotal,
            entityId: $entity ? (int) $entity->id : null,
            administrationId: $administration ? (int) $administration->id : null,
            referenceType: 'participation_donation',
            referenceId: (int) $donation->id,
            context: [
                'participation_ids' => $participationIds,
                'importe_donacion' => $importeDonacion,
                'importe_codigo' => $importeCodigo,
            ],
            request: $request,
        );

        return response()->json([
            'success' => true,
            'message' => $orphanStatus === 'pending'
                ? 'Solicitud registrada. Tu código de recarga está pendiente de asignación por el administrador.'
                : 'Donación registrada correctamente.',
            'donation_id' => $donation->id,
            'codigo_recarga' => $codigoRecarga,
            'codigo_pendiente' => $orphanStatus === 'pending',
            'administracion_nombre' => $targetAdministration?->name ?? ($orphanStatus === 'pending' ? 'Pendiente de asignación' : $entity?->administration?->name),
            'administracion_web' => $targetAdministration?->web,
            'importe_donacion' => $importeDonacion,
            'importe_codigo' => $importeCodigo,
        ]);
    }

    /**
     * API: Historial del usuario (digitalizaciones, regalos enviados; cobros pendiente).
     * Solo clientes. Ordenado por fecha descendente.
     */
    public function apiGetUserHistorial(Request $request)
    {
        $user = $request->user();
        // Modo Usuario de la app: cualquier cuenta autenticada (cliente, vendedor o gestor).
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }
        $pagination = ParticipationListPagination::parseFromRequest($request);
        $userId = (string) $user->id;
        $historial = [];

        // 1. Participaciones vinculadas a la cartera (buyer_name = user): digitalizaciones o ventas digitales recibidas
        $participations = Participation::where('buyer_name', $userId)
            ->with(['set.reserve.lottery', 'set.entity', 'set.designFormats', 'pendingDigitalSales'])
            ->orderBy('updated_at', 'desc')
            ->get();

        // Separar: digitales (set con digital_participations > 0) vs físicas (digitalización por QR)
        $digitales = $participations->filter(fn ($p) => $p->set && ($p->set->digital_participations ?? 0) > 0);
        $fisicas = $participations->filter(fn ($p) => !$p->set || ($p->set->digital_participations ?? 0) <= 0);

        // Digitalizaciones (físicas escaneadas): una entrada por participación
        foreach ($fisicas as $p) {
            $ref = $this->getReferenceFromParticipation($p);
            $participacion = $this->formatParticipationForWallet($p, $ref);
            $historial[] = [
                'id' => 'd-' . $p->id,
                'tipo' => 'digitalizacion',
                'fecha' => $p->updated_at->toIso8601String(),
                'participacion' => $participacion,
                'descripcion' => 'Participación ' . ($participacion['entidad'] ?? 'digitalizada'),
            ];
        }

        // Ventas digitales recibidas: agrupar por canje/lote y usar la fecha en que el usuario canjeó el código (completed_at)
        $resolveDigitalClaimAt = function ($part) use ($user) {
            $completed = $part->pendingDigitalSales
                ->where('status', \App\Models\PendingDigitalSale::STATUS_COMPLETED)
                ->filter(fn ($s) => (int) $s->completed_user_id === (int) $user->id && $s->completed_at !== null)
                ->sortByDesc('completed_at')
                ->first();

            return $completed?->completed_at ?? $part->sale_date ?? $part->updated_at;
        };

        foreach ($digitales->groupBy(function ($part) use ($user, $resolveDigitalClaimAt) {
            $completed = $part->pendingDigitalSales
                ->where('status', \App\Models\PendingDigitalSale::STATUS_COMPLETED)
                ->filter(fn ($s) => (int) $s->completed_user_id === (int) $user->id && $s->completed_at !== null)
                ->sortByDesc('completed_at')
                ->first();
            if ($completed) {
                return 'pds-' . $completed->id;
            }
            return ($part->set_id ?? 0) . '-' . $resolveDigitalClaimAt($part)->format('Y-m-d');
        }) as $grupo) {
            $p = $grupo->first();
            $claimAt = $resolveDigitalClaimAt($p);
            $participaciones = [];
            foreach ($grupo as $part) {
                $ref = $this->getReferenceFromParticipation($part);
                $participaciones[] = $this->formatParticipationForWallet($part, $ref);
            }
            $count = $grupo->count();
            $entidad = $p->set?->entity?->name ?? $participaciones[0]['entidad'] ?? '—';
            $historial[] = [
                'id' => 'vd-' . $p->id . '-' . $grupo->count(),
                'tipo' => 'venta_digital_recibida',
                'fecha' => $claimAt->toIso8601String(),
                'participacion' => $participaciones[0],
                'participaciones' => $participaciones,
                'descripcion' => 'Has recibido ' . $count . ' participación(es) digital(es) - ' . $entidad,
            ];
        }

        // 2. Regalos enviados (participation_gifts donde from_user_id = user)
        $giftsSent = ParticipationGift::where('from_user_id', $user->id)
            ->with(['participation.set.reserve.lottery', 'participation.set.entity', 'participation.set.designFormats', 'toUser'])
            ->orderBy('created_at', 'desc')
            ->get();

        foreach ($giftsSent as $gift) {
            $p = $gift->participation;
            if (!$p) continue;
            $ref = $this->getReferenceFromParticipation($p);
            $participacion = $this->formatParticipationForWallet($p, $ref);
            $historial[] = [
                'id' => 'r-env-' . $gift->id,
                'tipo' => 'regalo',
                'fecha' => $gift->created_at->toIso8601String(),
                'participacion' => $participacion,
                'emailDestinatario' => $gift->toUser->email ?? null,
                'destinatario' => $gift->toUser->email ?? null,
                'direccion' => 'enviado',
                'descripcion' => 'Participación regalada a ' . ($gift->toUser->email ?? '—'),
            ];
        }

        // 2b. Regalos recibidos (participation_gifts donde to_user_id = user)
        $giftsReceived = ParticipationGift::where('to_user_id', $user->id)
            ->with(['participation.set.reserve.lottery', 'participation.set.entity', 'participation.set.designFormats', 'fromUser'])
            ->orderBy('created_at', 'desc')
            ->get();

        foreach ($giftsReceived as $gift) {
            $p = $gift->participation;
            if (!$p) continue;
            $ref = $this->getReferenceFromParticipation($p);
            $participacion = $this->formatParticipationForWallet($p, $ref);
            $historial[] = [
                'id' => 'r-rec-' . $gift->id,
                'tipo' => 'regalo',
                'fecha' => $gift->created_at->toIso8601String(),
                'participacion' => $participacion,
                'emailRemitente' => $gift->fromUser->email ?? null,
                'remitente' => $gift->fromUser->email ?? null,
                'direccion' => 'recibido',
                'descripcion' => 'Participación recibida de ' . ($gift->fromUser->email ?? '—'),
            ];
        }

        // 3. Cobros: solicitudes del usuario (verificadas y pendientes de confirmación)
        $collections = ParticipationCollection::where('user_id', $user->id)
            ->whereIn('status', [
                ParticipationCollection::STATUS_VERIFIED,
                ParticipationCollection::STATUS_PAID,
                ParticipationCollection::STATUS_PENDING_VERIFICATION,
            ])
            ->with(['items.participation.set.reserve.lottery', 'items.participation.set.entity', 'items.participation.set.designFormats'])
            ->orderByRaw('COALESCE(collected_at, created_at) DESC')
            ->get();

        foreach ($collections as $collection) {
            $participaciones = [];
            foreach ($collection->items as $item) {
                $p = $item->participation;
                if (!$p) continue;
                $ref = $this->getReferenceFromParticipation($p);
                $participaciones[] = $this->formatParticipationForWallet($p, $ref);
            }
            
            if (!empty($participaciones)) {
                $fecha = $collection->collected_at ?? $collection->created_at;
                $historial[] = [
                    'id' => 'c-' . $collection->id,
                    'tipo' => 'cobro',
                    'fecha' => $fecha->toIso8601String(),
                    'participaciones' => $participaciones,
                    'importeTotal' => (float) $collection->importe_total,
                    'estado' => $collection->isPendingVerification() ? 'pendiente_verificacion' : 'confirmado',
                    'datosPersonales' => [
                        'nombre' => $collection->nombre,
                        'apellidos' => $collection->apellidos,
                        'nif' => $collection->nif,
                    ],
                    'iban' => $collection->iban,
                    'descripcion' => ($collection->isPendingVerification()
                        ? 'Cobro pendiente de confirmación por email'
                        : ($collection->status === ParticipationCollection::STATUS_PAID
                            ? 'Transferencia realizada de ' . count($participaciones) . ' participación(es)'
                            : 'Cobro de ' . count($participaciones) . ' participación(es)')) . ' - €' . number_format($collection->importe_total, 2, ',', '.'),
                ];
            }
        }

        // 4. Donaciones: participaciones donadas por el usuario
        $donations = ParticipationDonation::where('user_id', $user->id)
            ->with(['entity.administration', 'targetAdministration', 'items.participation.set.reserve.lottery', 'items.participation.set.entity', 'items.participation.set.designFormats'])
            ->orderByRaw('COALESCE(donated_at, created_at) DESC')
            ->get();

        foreach ($donations as $donation) {
            $participaciones = [];
            $adminWeb = $donation->entity?->administration?->web;
            if ($donation->items && $donation->items->count() > 0) {
                foreach ($donation->items as $item) {
                    if ($item->participation) {
                        $p = $item->participation;
                        $ref = $this->getReferenceFromParticipation($p);
                        $participaciones[] = $this->formatParticipationForWallet($p, $ref);
                        if (! $adminWeb && $p->set?->entity?->administration?->web) {
                            $adminWeb = $p->set->entity->administration->web;
                        }
                    }
                }
            }

            $fechaDonacion = $donation->donated_at ? $donation->donated_at->toIso8601String() : ($donation->created_at ? $donation->created_at->toIso8601String() : now()->toIso8601String());
            $importeDonacion = (float) ($donation->importe_donacion ?? 0);
            $importeCodigo = (float) ($donation->importe_codigo ?? 0);

            if ($importeDonacion > 0 || $importeCodigo <= 0) {
                $historial[] = [
                    'id' => 'don-' . $donation->id,
                    'tipo' => 'donacion',
                    'fecha' => $fechaDonacion,
                    'participacion' => $participaciones[0] ?? null,
                    'participaciones' => $participaciones,
                    'importeDonacion' => $importeDonacion,
                    'importeTotal' => $importeDonacion,
                    'datosPersonales' => $donation->anonima ? null : [
                        'nombre' => $donation->nombre,
                        'apellidos' => $donation->apellidos,
                        'nif' => $donation->nif,
                    ],
                    'anonima' => (bool) $donation->anonima,
                    'descripcion' => 'Donación' .
                        (count($participaciones) > 0 ? ' de ' . count($participaciones) . ' participación(es)' : '') .
                        ($importeDonacion > 0 ? ' - €' . number_format($importeDonacion, 2, ',', '.') : ''),
                ];
            }

            if ($importeCodigo > 0) {
                $effectiveWeb = $donation->targetAdministration?->web ?? $adminWeb;
                $isPendingOrphan = $donation->orphan_status === 'pending' && empty($donation->codigo_recarga);
                $historial[] = [
                    'id' => 'cod-' . $donation->id,
                    'tipo' => 'codigo-recarga',
                    'fecha' => $fechaDonacion,
                    'participacion' => $participaciones[0] ?? null,
                    'participaciones' => $participaciones,
                    'importeCodigo' => $importeCodigo,
                    'importeTotal' => $importeCodigo,
                    'codigoRecarga' => $isPendingOrphan ? 'Pendiente de asignación' : ($donation->codigo_recarga ?? null),
                    'codigoPendiente' => $isPendingOrphan,
                    'urlWeb' => $isPendingOrphan ? null : $effectiveWeb,
                    'descripcion' => 'Código de Recarga' .
                        (count($participaciones) > 0 ? ' de ' . count($participaciones) . ' participación(es)' : '') .
                        ' - €' . number_format($importeCodigo, 2, ',', '.'),
                ];
            }
        }

        // Ordenar por fecha descendente
        usort($historial, function ($a, $b) {
            $fechaA = $a['fecha'] ?? '';
            $fechaB = $b['fecha'] ?? '';
            return strcmp($fechaB, $fechaA);
        });

        $incremental = false;
        if ($request->filled('since') && ! $pagination['enabled']) {
            try {
                $since = \Carbon\Carbon::parse((string) $request->query('since'));
                $historial = array_values(array_filter($historial, static function ($it) use ($since) {
                    if (empty($it['fecha'])) {
                        return true;
                    }
                    try {
                        return \Carbon\Carbon::parse((string) $it['fecha'])->gt($since);
                    } catch (\Throwable $e) {
                        return true;
                    }
                }));
                $incremental = true;
            } catch (\Throwable $e) {
                // Fallback a lista completa
            }
        }

        $listed = ParticipationListPagination::apply($historial, $pagination, 'fecha');
        $payload = [
            'success' => true,
            'historial' => $listed['data'],
            'incremental' => $incremental,
            'server_time' => now()->toIso8601String(),
        ];
        if ($listed['meta'] !== null) {
            $payload['meta'] = $listed['meta'];
        }

        return response()->json($payload);
    }

    /**
     * Datos de cartera para un usuario (uso web admin). Misma lógica que apiGetWalletParticipations pero para User $user.
     */
    public function getWalletDataForUser(User $user): array
    {
        $userId = (string) $user->id;
        $items = [];

        $participations = Participation::where('buyer_name', $userId)
            ->with(['set.reserve.lottery', 'set.entity', 'set.designFormats', 'gift.toUser'])
            ->orderBy('updated_at', 'desc')
            ->get();

        $donationItemsByParticipationId = ParticipationDonationItem::query()
            ->whereIn('participation_id', $participations->pluck('id'))
            ->with('donation')
            ->get()
            ->keyBy('participation_id');

        foreach ($participations as $p) {
            $ref = $this->getReferenceFromParticipation($p);
            $item = $this->formatParticipationForWallet($p, $ref);
            $item['estado'] = 'activa';
            $item['gifted_to_email'] = null;
            if ($p->collected_at) {
                $item['estado'] = 'cobrada';
            } elseif ($p->donated_at) {
                $item['estado'] = 'donada';
                $donation = $donationItemsByParticipationId->get($p->id)?->donation;
                $donAmt = (float) ($donation?->importe_donacion ?? 0);
                $codAmt = (float) ($donation?->importe_codigo ?? 0);
                if ($donAmt > 0 && $codAmt > 0) {
                    $item['donation_modality'] = 'mixto';
                } elseif ($codAmt > 0 && $donAmt <= 0) {
                    $item['donation_modality'] = 'codigo';
                } else {
                    $item['donation_modality'] = 'donada';
                }
            } elseif ($p->relationLoaded('gift') && $p->gift) {
                $item['estado'] = 'regalada';
                $item['gifted_to_email'] = $p->gift->toUser->email ?? null;
            }
            $item['premio'] = null;
            $items[] = $item;
        }

        $giftsReceived = ParticipationGift::where('to_user_id', $user->id)
            ->with(['participation.set.reserve.lottery', 'participation.set.entity', 'participation.set.designFormats', 'fromUser'])
            ->orderBy('created_at', 'desc')
            ->get();

        foreach ($giftsReceived as $gift) {
            $p = $gift->participation;
            if (!$p) continue;
            $ref = $this->getReferenceFromParticipation($p);
            $item = $this->formatParticipationForWallet($p, $ref);
            $item['estado'] = $p->collected_at ? 'cobrada' : ($p->donated_at ? 'donada' : 'recibida');
            $item['received_from_email'] = $gift->fromUser->email ?? null;
            $item['gifted_to_email'] = null;
            $item['premio'] = null;
            $items[] = $item;
        }

        usort($items, function ($a, $b) {
            return ($b['id'] ?? 0) <=> ($a['id'] ?? 0);
        });

        return $items;
    }

    /**
     * Datos de historial para un usuario (uso web admin). Misma lógica que apiGetUserHistorial pero para User $user.
     */
    public function getHistorialDataForUser(User $user): array
    {
        $userId = (string) $user->id;
        $historial = [];

        $participations = Participation::where('buyer_name', $userId)
            ->with(['set.reserve.lottery', 'set.entity', 'set.designFormats'])
            ->orderBy('updated_at', 'desc')
            ->get();

        foreach ($participations as $p) {
            $ref = $this->getReferenceFromParticipation($p);
            $participacion = $this->formatParticipationForWallet($p, $ref);
            $historial[] = [
                'id' => 'd-' . $p->id,
                'tipo' => 'digitalizacion',
                'fecha' => $p->updated_at->toIso8601String(),
                'participacion' => $participacion,
                'descripcion' => 'Participación ' . ($participacion['entidad'] ?? 'digitalizada'),
            ];
        }

        $giftsSent = ParticipationGift::where('from_user_id', $user->id)
            ->with(['participation.set.reserve.lottery', 'participation.set.entity', 'participation.set.designFormats', 'toUser'])
            ->orderBy('created_at', 'desc')
            ->get();

        foreach ($giftsSent as $gift) {
            $p = $gift->participation;
            if (!$p) continue;
            $ref = $this->getReferenceFromParticipation($p);
            $participacion = $this->formatParticipationForWallet($p, $ref);
            $historial[] = [
                'id' => 'r-env-' . $gift->id,
                'tipo' => 'regalo',
                'fecha' => $gift->created_at->toIso8601String(),
                'participacion' => $participacion,
                'destinatario' => $gift->toUser->email ?? '—',
                'direccion' => 'enviado',
                'descripcion' => 'Participación regalada a ' . ($gift->toUser->email ?? '—'),
            ];
        }

        $giftsReceived = ParticipationGift::where('to_user_id', $user->id)
            ->with(['participation.set.reserve.lottery', 'participation.set.entity', 'participation.set.designFormats', 'fromUser'])
            ->orderBy('created_at', 'desc')
            ->get();

        foreach ($giftsReceived as $gift) {
            $p = $gift->participation;
            if (!$p) continue;
            $ref = $this->getReferenceFromParticipation($p);
            $participacion = $this->formatParticipationForWallet($p, $ref);
            $historial[] = [
                'id' => 'r-rec-' . $gift->id,
                'tipo' => 'regalo',
                'fecha' => $gift->created_at->toIso8601String(),
                'participacion' => $participacion,
                'remitente' => $gift->fromUser->email ?? '—',
                'direccion' => 'recibido',
                'descripcion' => 'Participación recibida de ' . ($gift->fromUser->email ?? '—'),
            ];
        }

        $collections = ParticipationCollection::where('user_id', $user->id)
            ->whereIn('status', ParticipationCollection::COLLECTED_STATUSES)
            ->whereNotNull('collected_at')
            ->with(['items.participation.set.reserve.lottery', 'items.participation.set.entity', 'items.participation.set.designFormats'])
            ->orderBy('collected_at', 'desc')
            ->get();

        foreach ($collections as $collection) {
            $participaciones = [];
            foreach ($collection->items as $item) {
                $p = $item->participation;
                if (!$p) continue;
                $ref = $this->getReferenceFromParticipation($p);
                $participaciones[] = $this->formatParticipationForWallet($p, $ref);
            }
            if (!empty($participaciones)) {
                $historial[] = [
                    'id' => 'c-' . $collection->id,
                    'tipo' => 'cobro',
                    'fecha' => $collection->collected_at->toIso8601String(),
                    'participaciones' => $participaciones,
                    'importeTotal' => (float) $collection->importe_total,
                    'descripcion' => 'Cobro de ' . count($participaciones) . ' participación(es) - €' . number_format($collection->importe_total, 2, ',', '.'),
                ];
            }
        }

        $donations = ParticipationDonation::where('user_id', $user->id)
            ->with(['targetAdministration', 'items.participation.set.reserve.lottery', 'items.participation.set.entity.administration', 'items.participation.set.designFormats'])
            ->orderByRaw('COALESCE(donated_at, created_at) DESC')
            ->get();

        foreach ($donations as $donation) {
            $participaciones = [];
            $adminWeb = null;
            if ($donation->items && $donation->items->count() > 0) {
                foreach ($donation->items as $item) {
                    if ($item->participation) {
                        $ref = $this->getReferenceFromParticipation($item->participation);
                        $participaciones[] = $this->formatParticipationForWallet($item->participation, $ref);
                        if ($adminWeb === null) {
                            $adminWeb = $item->participation->set?->entity?->administration?->web ?? null;
                        }
                    }
                }
            }
            $fechaDonacion = $donation->donated_at ? $donation->donated_at->toIso8601String() : ($donation->created_at ? $donation->created_at->toIso8601String() : now()->toIso8601String());
            $importeDonacion = (float) ($donation->importe_donacion ?? 0);
            $importeCodigo = (float) ($donation->importe_codigo ?? 0);

            if ($importeDonacion > 0 || $importeCodigo <= 0) {
                $historial[] = [
                    'id' => 'don-' . $donation->id,
                    'tipo' => 'donacion',
                    'fecha' => $fechaDonacion,
                    'participacion' => $participaciones[0] ?? null,
                    'participaciones' => $participaciones,
                    'importeDonacion' => $importeDonacion,
                    'importeTotal' => $importeDonacion,
                    'anonima' => (bool) ($donation->anonima ?? false),
                    'datosPersonales' => [
                        'nombre' => $donation->nombre,
                        'apellidos' => $donation->apellidos,
                        'nif' => $donation->nif,
                    ],
                    'descripcion' => 'Donación' . (count($participaciones) > 0 ? ' de ' . count($participaciones) . ' participación(es)' : '') . ($importeDonacion > 0 ? ' - €' . number_format($importeDonacion, 2, ',', '.') : ''),
                ];
            }

            if ($importeCodigo > 0) {
                $effectiveWeb = $donation->targetAdministration?->web ?? $adminWeb;
                $isPendingOrphan = $donation->orphan_status === 'pending' && empty($donation->codigo_recarga);
                $historial[] = [
                    'id' => 'cod-' . $donation->id,
                    'tipo' => 'codigo-recarga',
                    'fecha' => $fechaDonacion,
                    'participacion' => $participaciones[0] ?? null,
                    'participaciones' => $participaciones,
                    'importeCodigo' => $importeCodigo,
                    'importeTotal' => $importeCodigo,
                    'codigoRecarga' => $isPendingOrphan ? 'Pendiente de asignación' : ($donation->codigo_recarga ?? null),
                    'codigoPendiente' => $isPendingOrphan,
                    'urlWeb' => $isPendingOrphan ? null : $effectiveWeb,
                    'descripcion' => 'Código de Recarga' . (count($participaciones) > 0 ? ' de ' . count($participaciones) . ' participación(es)' : '') . ' - €' . number_format($importeCodigo, 2, ',', '.'),
                ];
            }
        }

        usort($historial, function ($a, $b) {
            return strcmp($b['fecha'] ?? '', $a['fecha'] ?? '');
        });

        return $historial;
    }

    /**
     * Importe que la cartera usa para cobro/donación: premio si la participación tiene premio; si no, jugado + donativo del set.
     */
    private function resolveParticipationWalletAmount(Participation $participation): float
    {
        $participation->loadMissing('set');

        $ref = $this->getReferenceFromParticipation($participation);
        if ($ref !== '') {
            $prizeInfo = app(ApiController::class)->getPrizeInfoForReference($ref);
            if (($prizeInfo['has_won'] ?? false) && (float) ($prizeInfo['prize_amount'] ?? 0) > 0) {
                return (float) $prizeInfo['prize_amount'];
            }
        }

        $set = $participation->set;
        if ($set) {
            return $set->pricePerParticipation();
        }

        return (float) ($participation->sale_amount ?? 0);
    }

    private function getReferenceFromParticipation(Participation $p): string
    {
        if (!$p->set) {
            return '';
        }
        return $p->set->referenceForParticipationNumber((int) $p->participation_number) ?? '';
    }

    /**
     * IDs de participaciones que el usuario puede cobrar/donar: propias (buyer_name) o recibidas como regalo.
     */
    /** @return array<int, int> */
    private function pendingGiftParticipationIds(): array
    {
        return ParticipationGift::where('status', ParticipationGift::STATUS_PENDING)
            ->pluck('participation_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function getParticipationIdsOwnedOrReceivedByUser(User $user): \Illuminate\Support\Collection
    {
        $userId = (string) $user->id;
        $ownedIds = Participation::where('buyer_name', $userId)->pluck('id');
        $receivedIds = ParticipationGift::where('to_user_id', $user->id)
            ->where('status', ParticipationGift::STATUS_ACCEPTED)
            ->pluck('participation_id');

        return $ownedIds->merge($receivedIds)->unique()->values();
    }

    /**
     * API: Consultar participación por referencia (para usuario, antes de vincular).
     * Devuelve: can_link + datos, o status: already_mine | already_other | not_found.
     */
    public function apiCheckByReference(Request $request)
    {
        $request->validate(['referencia' => 'required|string', 'sig' => 'nullable|string']);
        $user = $request->user();
        // Permitir tanto usuarios (client) como vendedores (seller) cuando acceden como usuarios normales
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }
        if ($authError = ParticipationTicketReference::authenticationError(
            $request->referencia,
            $request->input('sig')
        )) {
            return response()->json(['success' => false, 'message' => $authError], 400);
        }
        $userId = (string) $user->id;
        $found = $this->findSetAndParticipationNumberByReference($request->referencia, $request->input('sig'));
        if (!$found) {
            return response()->json([
                'success' => false,
                'status' => 'not_found',
                'message' => 'No se encuentra la participación. Comprueba la referencia o el código QR.',
            ], 404);
        }
        $participation = Participation::where('set_id', $found['set']->id)
            ->where('participation_number', $found['participation_number'])
            ->with(['set.reserve.lottery', 'set.entity', 'set.designFormats'])
            ->first();
        if (!$participation) {
            return response()->json([
                'success' => false,
                'status' => 'not_found',
                'message' => 'No se encuentra la participación.',
            ], 404);
        }
        // Solo se puede vincular si está disponible o asignada (no devuelta, vendida, anulada, etc.)
        if (!in_array($participation->status, ['disponible', 'asignada', 'vendida'], true)) {
            return response()->json([
                'success' => false,
                'status' => 'not_linkable',
                'message' => 'Esta participación no se puede vincular. No se encuentra disponible.',
            ], 422);
        }
        $currentBuyer = $participation->buyer_name;
        $lottery = $participation->set?->reserve?->lottery;
        $digitalizationService = app(\App\Services\LotteryDigitalizationService::class);
        $formatted = $this->formatParticipationForWallet($participation, $request->referencia);
        $drawStatus = (string) ($formatted['draw_status'] ?? 'pending_celebration');
        $hasWon = (bool) ($formatted['has_won'] ?? false);
        $walletOptions = $digitalizationService->walletRegistrationOptions(
            $participation,
            $lottery,
            $hasWon,
            $drawStatus
        );
        if ($currentBuyer !== null && $currentBuyer !== '') {
            if ($currentBuyer === $userId) {
                return response()->json([
                    'success' => true,
                    'status' => 'already_mine',
                    'message' => 'Ya la posees en tu cartera.',
                    'participation' => $formatted,
                    'wallet_options' => $walletOptions,
                    'digitalization_notice' => \App\Services\LotteryDigitalizationService::IRREVERSIBLE_NOTICE,
                    'storage_notice' => \App\Services\LotteryDigitalizationService::STORAGE_NOTICE,
                ]);
            }
            return response()->json([
                'success' => true,
                'status' => 'already_other',
                'message' => 'Ya está digitalizada por otro usuario. Solo puedes consultar si tiene premio; no puedes guardarla en tu cartera.',
                'participation' => $formatted,
                'wallet_options' => $walletOptions,
            ]);
        }

        $canAct = $walletOptions['can_digitalize']
            || $walletOptions['can_store_in_warehouse']
            || $walletOptions['can_manage'];

        if (! $canAct) {
            $message = $walletOptions['notice']
                ?? 'Esta participación no se puede registrar en la app.';
            if (! $digitalizationService->isPhysicalParticipation($participation)) {
                $message = 'Las participaciones digitales nativas no se digitalizan desde este flujo.';
            }

            // Aun sin acción: devolver datos (estado sorteo, importes, imagen) para consulta.
            return response()->json([
                'success' => true,
                'status' => 'view_only',
                'message' => $message,
                'participation' => $formatted,
                'wallet_options' => $walletOptions,
                'digitalization_notice' => \App\Services\LotteryDigitalizationService::IRREVERSIBLE_NOTICE,
                'storage_notice' => \App\Services\LotteryDigitalizationService::STORAGE_NOTICE,
            ]);
        }

        return response()->json([
            'success' => true,
            'status' => 'can_link',
            'participation' => $formatted,
            'wallet_options' => $walletOptions,
            'digitalization_notice' => \App\Services\LotteryDigitalizationService::IRREVERSIBLE_NOTICE,
            'storage_notice' => \App\Services\LotteryDigitalizationService::STORAGE_NOTICE,
        ]);
    }

    /**
     * API: Vincular participación a la cartera del usuario (guardar user id en buyer_name).
     */
    public function apiLinkToWallet(Request $request)
    {
        $request->validate([
            'referencia' => 'required|string',
            'sig' => 'nullable|string',
            'for_manage' => 'nullable|boolean',
        ]);
        $user = $request->user();
        // Permitir tanto usuarios (client) como vendedores (seller) cuando acceden como usuarios normales
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }
        if ($authError = ParticipationTicketReference::authenticationError(
            $request->referencia,
            $request->input('sig')
        )) {
            return response()->json(['success' => false, 'message' => $authError], 400);
        }
        $userId = (string) $user->id;
        $found = $this->findSetAndParticipationNumberByReference($request->referencia, $request->input('sig'));
        if (!$found) {
            return response()->json([
                'success' => false,
                'message' => 'No se encuentra la participación.',
            ], 404);
        }
        $participation = Participation::where('set_id', $found['set']->id)
            ->where('participation_number', $found['participation_number'])
            ->first();
        if (!$participation) {
            return response()->json(['success' => false, 'message' => 'No se encuentra la participación.'], 404);
        }
        if (!in_array($participation->status, ['disponible', 'asignada','vendida'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Esta participación no se puede vincular. No se encuentra disponible.',
            ], 422);
        }
        if ($participation->buyer_name !== null && $participation->buyer_name !== '') {
            if ($participation->buyer_name === $userId) {
                return response()->json([
                    'success' => true,
                    'message' => 'Ya la tienes en tu cartera.',
                    'participation' => $this->formatParticipationForWallet($participation->load('set'), $request->referencia),
                ]);
            }
            return response()->json([
                'success' => false,
                'message' => 'La participación no se puede vincular porque ya se encuentra leída por otro usuario.',
            ], 422);
        }

        $participation->load('set.reserve.lottery');
        $lottery = $participation->set?->reserve?->lottery;
        $digitalizationService = app(\App\Services\LotteryDigitalizationService::class);
        $forManage = $request->boolean('for_manage');
        $publicCheck = app(\App\Services\ParticipationPublicCheckService::class);
        $drawStatus = $publicCheck->resolveDrawStatus($lottery);
        $prizeInfo = app(ApiController::class)->getPrizeInfoForReference($request->referencia);

        try {
            if (! $digitalizationService->isPhysicalParticipation($participation)) {
                throw new \InvalidArgumentException('Solo se pueden digitalizar participaciones físicas.');
            }
            if ($forManage) {
                if ($drawStatus !== 'completed' || ! ($prizeInfo['has_won'] ?? false)) {
                    throw new \InvalidArgumentException(
                        'Solo se puede gestionar una participación tras el sorteo cuando tiene premio.'
                    );
                }
            } elseif ($lottery) {
                if ($drawStatus === 'completed') {
                    throw new \InvalidArgumentException(
                        'El sorteo ya se ha celebrado. Usa «Gestionar participación» si hay premio.'
                    );
                }
                $digitalizationService->assertCanRegisterInWallet($lottery);
            }
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        \App\Services\ParticipationOwnerService::assignOwner($participation, $user);
        $participation->wallet_mode = Participation::WALLET_MODE_DIGITAL;
        $participation->save();

        try {
            app(\App\Services\DigitalParticipationNotificationService::class)->sendWalletLinked(
                $user,
                $participation->fresh(['set.entity', 'set.reserve.lottery']),
                'api_link_wallet'
            );
        } catch (\Throwable $e) {
            \Log::warning('Fallo enviando email vinculación cartera: '.$e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => $forManage
                ? 'Participación añadida a tu cartera para gestionar el premio.'
                : 'Participación añadida a tu cartera.',
            'participation' => $this->formatParticipationForWallet($participation->load(['set.reserve.lottery', 'set.entity', 'set.designFormats']), $request->referencia),
        ]);
    }

    /**
     * API: Guardar participación física en almacén (solo consulta, sin digitalizar).
     */
    public function apiStoreInWarehouse(Request $request)
    {
        $request->validate(['referencia' => 'required|string', 'sig' => 'nullable|string']);
        $user = $request->user();
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }

        if ($denyIdentity = $this->verifyActionIdentityIfPresent($request, $user)) {
            return $denyIdentity;
        }
        if ($authError = ParticipationTicketReference::authenticationError(
            $request->referencia,
            $request->input('sig')
        )) {
            return response()->json(['success' => false, 'message' => $authError], 400);
        }
        $userId = (string) $user->id;
        $found = $this->findSetAndParticipationNumberByReference($request->referencia, $request->input('sig'));
        if (! $found) {
            return response()->json([
                'success' => false,
                'message' => 'No se encuentra la participación.',
            ], 404);
        }
        $participation = Participation::where('set_id', $found['set']->id)
            ->where('participation_number', $found['participation_number'])
            ->first();
        if (! $participation) {
            return response()->json(['success' => false, 'message' => 'No se encuentra la participación.'], 404);
        }
        if (! in_array($participation->status, ['disponible', 'asignada', 'vendida'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Esta participación no se puede guardar en almacén.',
            ], 422);
        }
        if ($participation->buyer_name !== null && $participation->buyer_name !== '') {
            if ($participation->buyer_name === $userId) {
                return response()->json([
                    'success' => true,
                    'message' => 'Ya la tienes en tu almacén.',
                    'participation' => $this->formatParticipationForWallet($participation->load('set'), $request->referencia),
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'La participación ya está registrada por otro usuario.',
            ], 422);
        }

        $participation->load('set.reserve.lottery');
        $lottery = $participation->set?->reserve?->lottery;
        $digitalizationService = app(\App\Services\LotteryDigitalizationService::class);

        try {
            if ($lottery) {
                $digitalizationService->assertCanRegisterInWallet($lottery);
            }
            if (! $digitalizationService->isPhysicalParticipation($participation)) {
                throw new \InvalidArgumentException('Solo se pueden guardar participaciones físicas en almacén.');
            }
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        \App\Services\ParticipationOwnerService::assignOwner($participation, $user);
        $participation->wallet_mode = Participation::WALLET_MODE_STORAGE;
        $participation->save();

        return response()->json([
            'success' => true,
            'message' => 'Participación guardada en almacén.',
            'participation' => $this->formatParticipationForWallet(
                $participation->load(['set.reserve.lottery', 'set.entity', 'set.designFormats']),
                $request->referencia
            ),
        ]);
    }

    /**
     * API: Vincular venta digital pendiente por código (comprador registrado sin email correcto).
     */
    public function apiClaimPendingDigitalByCode(Request $request, PendingDigitalSaleService $pendingService)
    {
        $request->validate([
            'link_code' => 'required|string|min:5|max:12',
        ], [
            'link_code.required' => 'Introduce el código de vinculación.',
        ]);

        $user = $request->user();
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }

        if ($denyIdentity = $this->verifyActionIdentityIfPresent($request, $user)) {
            return $denyIdentity;
        }

        try {
            $pending = $pendingService->claimByLinkCode($user, (string) $request->link_code);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \Log::error('apiClaimPendingDigitalByCode: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'No se pudo vincular las participaciones.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Se han añadido '.$pending->quantity.' participación(es) a tu cartera.',
            'quantity' => $pending->quantity,
            'entity' => $pending->entity?->name,
            'lottery' => $pending->lottery?->name,
        ]);
    }

    /**
     * API: Regalar participación a otro usuario por email.
     * La participación sigue en la cartera del que regala con estado regalada; el destinatario la ve en la suya.
     */
    public function apiGiftToUser(Request $request, ParticipationGiftService $giftService)
    {
        $request->validate([
            'participation_id' => 'required|integer|exists:participations,id',
            'email' => 'required|email',
            'message' => 'nullable|string|max:2000',
        ]);

        $user = $request->user();
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }

        if ($denyIdentity = $this->verifyActionIdentityIfPresent($request, $user)) {
            return $denyIdentity;
        }

        $userId = (string) $user->id;
        $participation = Participation::find($request->participation_id);
        if (! $participation || $participation->buyer_name !== $userId) {
            return response()->json(['success' => false, 'message' => 'La participación no está en tu cartera.'], 404);
        }

        if (ParticipationGift::where('participation_id', $participation->id)
            ->whereIn('status', [ParticipationGift::STATUS_PENDING, ParticipationGift::STATUS_ACCEPTED])
            ->exists()) {
            return response()->json(['success' => false, 'message' => 'Esta participación ya ha sido regalada.'], 422);
        }
        if ($participation->collected_at) {
            return response()->json(['success' => false, 'message' => 'No se puede regalar una participación ya cobrada.'], 422);
        }
        if (in_array((int) $participation->id, array_map('intval', ParticipationCollection::reservedParticipationIds()), true)) {
            return response()->json(['success' => false, 'message' => 'Esta participación tiene una solicitud de cobro en curso.'], 422);
        }
        if ($participation->donated_at) {
            return response()->json(['success' => false, 'message' => 'No se puede regalar una participación ya donada.'], 422);
        }
        if ($participation->isWalletStorage()) {
            return response()->json(['success' => false, 'message' => 'Las participaciones en almacén no se pueden regalar.'], 422);
        }
        if (app(ParticipationWalletValidityService::class)->isParticipationWalletExpired($participation)) {
            return $this->walletExpiredJsonResponse();
        }
        try {
            $giftService->assertGiftableBeforeDraw($participation);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        try {
            $result = $giftService->createGift(
                $user,
                $participation,
                $request->email,
                $request->input('message')
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Participación enviada con éxito. El destinatario debe aceptarla para que pase a su cartera.',
            'gifted_to_email' => $result['gifted_to_email'],
            'gift_id' => $result['gift']->id,
            'gift_status' => $result['gift']->status,
        ]);
    }

    /**
     * API: Aceptar participación regalada.
     */
    public function apiAcceptGift(Request $request, int $giftId, ParticipationGiftService $giftService)
    {
        $user = $request->user();
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }

        if ($denyIdentity = $this->verifyActionIdentityIfPresent($request, $user)) {
            return $denyIdentity;
        }

        $giftService->attachPendingGiftsToUser($user);

        $gift = ParticipationGift::find($giftId);
        if (! $gift) {
            return response()->json(['success' => false, 'message' => 'Regalo no encontrado.'], 404);
        }

        try {
            $gift = $giftService->acceptGift($gift, $user);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Participación aceptada. Ya forma parte de tu cartera.',
            'gift_id' => $gift->id,
        ]);
    }

    /**
     * API: Rechazar participación regalada.
     */
    public function apiRejectGift(Request $request, int $giftId, ParticipationGiftService $giftService)
    {
        $user = $request->user();
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }

        if ($denyIdentity = $this->verifyActionIdentityIfPresent($request, $user)) {
            return $denyIdentity;
        }

        $giftService->attachPendingGiftsToUser($user);

        $gift = ParticipationGift::find($giftId);
        if (! $gift) {
            return response()->json(['success' => false, 'message' => 'Regalo no encontrado.'], 404);
        }

        try {
            $giftService->rejectGift($gift, $user);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Has rechazado el regalo. La participación vuelve al remitente.',
        ]);
    }

    /**
     * API: El remitente cancela un regalo aún no aceptado; la participación sigue en su cartera.
     */
    public function apiCancelGift(Request $request, int $giftId, ParticipationGiftService $giftService)
    {
        $user = $request->user();
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }

        if ($denyIdentity = $this->verifyActionIdentityIfPresent($request, $user)) {
            return $denyIdentity;
        }

        $gift = ParticipationGift::find($giftId);
        if (! $gift) {
            return response()->json(['success' => false, 'message' => 'Regalo no encontrado.'], 404);
        }

        try {
            $giftService->cancelGift($gift, $user);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Regalo cancelado. La participación sigue en tu cartera.',
        ]);
    }

    /**
     * API: Regalos pendientes de aceptar (para aviso al entrar en la app).
     */
    public function apiPendingGifts(Request $request)
    {
        $user = $request->user();
        if ($deny = $this->denyUnlessPersonalAppUser($user)) {
            return $deny;
        }

        if ($denyIdentity = $this->verifyActionIdentityIfPresent($request, $user)) {
            return $denyIdentity;
        }

        app(ParticipationGiftService::class)->attachPendingGiftsToUser($user);

        $userEmail = strtolower((string) $user->email);
        $gifts = ParticipationGift::query()
            ->where('status', ParticipationGift::STATUS_PENDING)
            ->where(function ($q) use ($user, $userEmail) {
                $q->where('to_user_id', $user->id)
                    ->orWhere(function ($q2) use ($userEmail) {
                        $q2->whereNull('to_user_id')->whereRaw('LOWER(to_email) = ?', [$userEmail]);
                    });
            })
            ->with(['fromUser', 'participation.set.entity'])
            ->orderByDesc('created_at')
            ->get();

        $items = $gifts->map(function (ParticipationGift $gift) {
            return [
                'gift_id' => $gift->id,
                'participation_id' => $gift->participation_id,
                'from_name' => $gift->fromUser?->name ?? $gift->fromUser?->email,
                'from_email' => $gift->fromUser?->email,
                'message' => $gift->message,
                'gifted_at' => $gift->created_at?->toIso8601String(),
                'entidad' => $gift->participation?->set?->entity?->name,
            ];
        });

        return response()->json([
            'success' => true,
            'count' => $items->count(),
            'gifts' => $items,
        ]);
    }

    /**
     * API Gestor: Entidades para la pantalla de Pago (solo las que el usuario gestiona como gestor).
     * Usa getManagerEntityIds() para que un gestor con una sola entidad vea solo esa;
     * si no tiene registros en managers (ej. admin), usa entidades accesibles.
     */
    public function apiGetEntitiesForPayment()
    {
        $user = auth()->user();
        $entityIds = $user->getManagerEntityIds();
        if (empty($entityIds)) {
            $entityIds = $user->accessibleEntityIds();
        }
        if (empty($entityIds)) {
            return response()->json(['success' => true, 'entities' => []]);
        }

        $entities = Entity::with('administration')
            ->whereIn('id', $entityIds)
            ->where('status', 1)
            ->get()
            ->map(function ($entity) {
                return [
                    'id' => $entity->id,
                    'name' => $entity->name,
                    'image' => $entity->image,
                    'province' => $entity->province ?? 'N/A',
                    'city' => $entity->city ?? 'N/A',
                    'administration_name' => $entity->administration->name ?? 'Sin administración',
                    'status' => $entity->status ? 'activo' : 'inactivo',
                ];
            });

        return response()->json([
            'success' => true,
            'entities' => $entities,
        ]);
    }

    /**
     * API Gestor: Validar participaciones para pago (solo con premio tras escrutinio).
     * Parámetros: entity_id, lottery_id, set_id, desde?, hasta?, referencia?.
     * Devuelve solo participaciones con premio, no pagadas, de la entidad del gestor.
     */
    public function apiValidateParticipationsForPayment(Request $request)
    {
        $data = $request->validate([
            'entity_id' => 'required|exists:entities,id',
            'lottery_id' => 'required|exists:lotteries,id',
            'set_id' => 'nullable|exists:sets,id',
            'desde' => 'nullable|integer',
            'hasta' => 'nullable|integer',
            'referencia' => 'nullable|string',
        ]);

        if (!auth()->user()->canAccessEntity((int) $data['entity_id'])) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos para esta entidad.'], 403);
        }

        $apiController = app(ApiController::class);
        $participations = [];

        if (!empty($data['referencia'])) {
            $req = new Request([
                'entity_id' => $data['entity_id'],
                'lottery_id' => $data['lottery_id'],
                'referencia' => $data['referencia'],
            ]);
            $resp = app(DevolutionsController::class)->validateParticipations($req);
            $content = $resp->getData(true);
            if (!$content['success'] || empty($content['participations'])) {
                return response()->json(['success' => true, 'participations' => []]);
            }
            $participations = $content['participations'];
        } else {
            if (empty($data['set_id'])) {
                return response()->json(['success' => false, 'message' => 'Falta set_id o referencia.'], 422);
            }
            $req = new Request(array_merge($data, ['set_id' => $data['set_id']]));
            $resp = app(DevolutionsController::class)->validateParticipations($req);
            $content = $resp->getData(true);
            if (!$content['success'] || empty($content['participations'])) {
                return response()->json(['success' => true, 'participations' => []]);
            }
            $participations = $content['participations'];
        }

        $entityId = (int) $data['entity_id'];
        $out = [];
        $rejected = [];
        foreach ($participations as $item) {
            $id = $item['id'] ?? null;
            if (!$id) {
                continue;
            }
            $p = Participation::with(['set.reserve.lottery', 'entity'])
                ->forUser(auth()->user())
                ->where('entity_id', $entityId)
                ->where('id', $id)
                ->where('status', '!=', 'pagada')
                ->first();
            if (!$p) {
                $rejected[] = [
                    'participation_code' => $item['participation_code'] ?? $item['code'] ?? null,
                    'reason' => 'not_found',
                    'message' => 'Participación no encontrada o sin permisos.',
                ];
                continue;
            }
            $ref = $this->getReferenceFromParticipation($p);
            $prizeInfo = $apiController->getPrizeInfoForReference($ref);
            if (!($prizeInfo['has_won'] && $prizeInfo['prize_amount'] > 0)) {
                $rejected[] = [
                    'participation_code' => $p->display_participation_code,
                    'reason' => 'no_prize',
                    'message' => 'La participación no tiene premio.',
                ];
                continue;
            }
            $presencialGate = $this->prizePaymentService()->evaluatePresencialPayment(
                $p,
                (float) $prizeInfo['prize_amount']
            );
            if (! $presencialGate['allowed']) {
                $rejected[] = [
                    'participation_code' => $p->display_participation_code,
                    'reason' => $presencialGate['reason'],
                    'message' => $presencialGate['message'],
                ];
                continue;
            }
            $out[] = [
                'id' => $p->id,
                'participation_code' => $p->display_participation_code,
                'participation_number' => $p->participation_number,
                'set_id' => $p->set_id,
                'set_name' => $p->set->set_name ?? ('Set ' . ($p->set->set_number ?? '')),
                'entity_name' => $p->entity->name ?? '',
                'lottery_name' => $p->set && $p->set->reserve && $p->set->reserve->lottery ? $p->set->reserve->lottery->name : '',
                'premio' => $prizeInfo['prize_amount'],
                'premio_categoria' => $prizeInfo['prize_category'] ?? null,
            ];
        }

        return response()->json([
            'success' => true,
            'participations' => $out,
            'rejected' => $rejected,
        ]);
    }

    /**
     * API Gestor: Registrar pago de participaciones (pasan a pagada y se registra en historial).
     */
    public function apiRegisterPayment(Request $request)
    {
        $request->validate([
            'participation_ids' => 'required|array|min:1',
            'participation_ids.*' => 'integer|exists:participations,id',
        ]);

        $user = auth()->user();
        $apiController = app(ApiController::class);
        $valid = [];
        $firstBlockMessage = null;
        foreach ($request->participation_ids as $id) {
            $p = Participation::with('set.entity')
                ->forUser($user)
                ->where('id', $id)
                ->where('status', '!=', 'pagada')
                ->first();
            if (!$p || !$user->canAccessEntity((int) $p->entity_id)) {
                $firstBlockMessage = $firstBlockMessage ?? 'Una o más participaciones no son válidas para tu entidad.';
                continue;
            }
            $ref = $this->getReferenceFromParticipation($p);
            $prizeInfo = $apiController->getPrizeInfoForReference($ref);
            if (!$prizeInfo['has_won'] || $prizeInfo['prize_amount'] <= 0) {
                $firstBlockMessage = $firstBlockMessage ?? 'Una o más participaciones no tienen premio.';
                continue;
            }
            $presencialGate = $this->prizePaymentService()->evaluatePresencialPayment(
                $p,
                (float) $prizeInfo['prize_amount']
            );
            if (! $presencialGate['allowed']) {
                $firstBlockMessage = $presencialGate['message'] ?? 'Pago presencial no permitido.';
                continue;
            }
            $valid[] = $p;
        }

        if (empty($valid)) {
            return response()->json([
                'success' => false,
                'message' => $firstBlockMessage ?? 'Ninguna participación válida para pagar (deben tener premio y no estar ya pagadas).',
            ], 422);
        }

        $now = now();
        foreach ($valid as $p) {
            $oldStatus = $p->status;
            $p->update([
                'status' => 'pagada',
                'collected_at' => $now,
            ]);
            \App\Models\ParticipationActivityLog::log($p->id, 'paid', [
                'user_id' => $user->id,
                'entity_id' => $p->entity_id,
                'old_status' => $oldStatus,
                'new_status' => 'pagada',
                'description' => 'Pago de premio registrado por el gestor.',
            ]);

            $lotteryId = (int) ($p->set?->reserve?->lottery_id ?? 0);
            $setting = $lotteryId
                ? $this->prizePaymentService()->getSettings((int) $p->entity_id, $lotteryId)
                : null;
            if ($setting) {
                EntityLotteryPrizeActivationLog::query()->create([
                    'entity_lottery_prize_setting_id' => $setting->id,
                    'event' => 'payment_registered_presencial',
                    'payload' => ['participation_id' => $p->id],
                    'user_id' => $user->id,
                    'created_at' => now(),
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Pago registrado con éxito.',
            'count' => count($valid),
        ]);
    }

    /**
     * Marca caducidad en ítem de cartera (3 meses desde fecha del sorteo).
     */
    protected function applyWalletValidityToWalletItem(array $item, Participation $participation): array
    {
        $validity = app(ParticipationWalletValidityService::class);
        $item['wallet_valid_until'] = $validity->walletValidUntilIso($participation);

        if ($validity->isParticipationWalletExpired($participation)
            && ! in_array($item['estado'] ?? '', ['cobrada', 'donada'], true)) {
            $item['estado'] = 'caducada';
            $item['wallet_expired'] = true;
        }

        return $item;
    }

    protected function applyPrizePaymentGateToWalletItem(
        array $item,
        Participation $participation,
        ?float $prizeAmount
    ): array {
        if ($participation->isWalletStorage()) {
            $item['cobrable'] = false;
            $item['payment_blocked'] = false;
            $item['block_reason'] = 'storage';
            $item['user_message'] = null;
            $item['storage_message'] = \App\Services\LotteryDigitalizationService::STORAGE_WALLET_MESSAGE;
            if ($prizeAmount !== null && $prizeAmount > 0) {
                $item['presencial_orientative_prize'] = $prizeAmount;
                $entityId = (int) ($participation->entity_id ?? $participation->set?->entity_id ?? 0);
                $lotteryId = (int) ($participation->set?->reserve?->lottery_id ?? 0);
                if ($entityId && $lotteryId) {
                    $setting = $this->prizePaymentService()->getSettings($entityId, $lotteryId);
                    if ($setting && $setting->isModePresencial()) {
                        $item['presencial_contact'] = $this->prizePaymentService()->presencialContactPayload($setting);
                    }
                }
            }

            return $item;
        }

        if ($prizeAmount === null || $prizeAmount <= 0) {
            $item['cobrable'] = false;
            $item['payment_blocked'] = false;
            $item['block_reason'] = null;
            $item['user_message'] = null;

            return $item;
        }

        $gate = $this->prizePaymentService()->evaluateOnlineCollection($participation, $prizeAmount);
        $item = array_merge($item, $gate);

        if ($prizeAmount > 0) {
            $entityId = (int) ($participation->entity_id ?? $participation->set?->entity_id ?? 0);
            $lotteryId = (int) ($participation->set?->reserve?->lottery_id ?? 0);
            if ($entityId && $lotteryId) {
                $setting = $this->prizePaymentService()->getSettings($entityId, $lotteryId);
                $needsContact = $setting && (
                    ($gate['block_reason'] ?? null) === 'high_decimo_prize'
                    || (
                        $setting->isModePresencial()
                        && ! $participation->requiresOnlinePrizeCollection()
                    )
                );
                if ($needsContact) {
                    $item['presencial_contact'] = $this->prizePaymentService()->presencialContactPayload($setting);
                }
            }
        }

        return $item;
    }

    protected function prizePaymentService(): EntityLotteryPrizePaymentService
    {
        return app(EntityLotteryPrizePaymentService::class);
    }

    protected function walletExpiredJsonResponse(): \Illuminate\Http\JsonResponse
    {
        $months = (int) config('digital_sale.wallet_validity_months_after_draw', 3);

        return response()->json([
            'success' => false,
            'message' => "Esta participación ha caducado (plazo de {$months} meses desde la fecha del sorteo).",
        ], 422);
    }

    /**
     * Modo Usuario (cartera/historial): cualquier cuenta autenticada.
     * El switch Usuario/Vendedor/Gestor de la app no cambia users.role; un gestor
     * en modo Usuario antes recibía 403 al exigir solo role=client o seller.
     */
    private function denyUnlessPersonalAppUser(?User $user): ?\Illuminate\Http\JsonResponse
    {
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'No autenticado.'], 401);
        }

        return null;
    }

    private function recordSaleConsentIfRequested(Request $request, User $user, array $context = []): void
    {
        if (! $request->boolean('accept_terms')) {
            return;
        }

        app(UserConsentService::class)->record(
            $user,
            UserConsent::TYPE_DIGITAL_SALE_TERMS,
            $request,
            $context
        );
    }

    /**
     * Muestra la pantalla dedicada de Anulación de Participaciones (diseño por rango / unidad).
     */
    public function showCancelPage(Request $request, ?Entity $entity = null)
    {
        $user = auth()->user();
        if ($user && $user->isPanelAccount() && $user->panel_account_type === 'entity') {
            abort(403, 'La cuenta de solo lectura de la entidad no puede anular participaciones.');
        }

        if (!$entity) {
            $sessionEntity = $request->session()->get('selected_entity');
            if ($sessionEntity && isset($sessionEntity->id)) {
                $entity = Entity::find($sessionEntity->id);
            }
        }

        if (!$entity || !$user || !$user->canAccessEntity((int) $entity->id)) {
            return redirect()->route('participations.index')
                ->with('error', 'Debe seleccionar una entidad válida primero.');
        }

        $designFormats = \App\Models\DesignFormat::query()
            ->where('entity_id', $entity->id)
            ->with(['set.reserve.lottery'])
            ->whereHas('set')
            ->orderByDesc('id')
            ->get();

        foreach ($designFormats as $df) {
            $set = $df->set;
            if (!$set) {
                continue;
            }
            $counts = Participation::where('set_id', $set->id)
                ->selectRaw("
                    COUNT(*) as total,
                    SUM(CASE WHEN status IN ('vendida', 'pagada') THEN 1 ELSE 0 END) as sold,
                    SUM(CASE WHEN status = 'devuelta' THEN 1 ELSE 0 END) as returned,
                    SUM(CASE WHEN status = 'anulada' THEN 1 ELSE 0 END) as cancelled,
                    SUM(CASE WHEN status IN ('disponible', 'asignada') THEN 1 ELSE 0 END) as available
                ")
                ->first();

            $df->set_stats = [
                'total' => (int) ($counts->total ?? 0),
                'sold' => (int) ($counts->sold ?? 0),
                'returned' => (int) ($counts->returned ?? 0),
                'cancelled' => (int) ($counts->cancelled ?? 0),
                'available' => (int) ($counts->available ?? 0),
            ];
        }

        return view('participations.cancel', compact('entity', 'designFormats'));
    }

    /**
     * Muestra la pantalla dedicada de Apunte Económico (ingresos parciales Entidad → Administración).
     */
    public function showApuntePage(Request $request, ?Entity $entity = null)
    {
        $user = auth()->user();
        if (!$user || (!$user->isSuperAdmin() && !$user->isAdministration())) {
            abort(403, 'Solo Administración o Super Administrador pueden registrar apuntes económicos.');
        }

        if (!$entity) {
            $sessionEntity = $request->session()->get('selected_entity');
            if ($sessionEntity && isset($sessionEntity->id)) {
                $entity = Entity::find($sessionEntity->id);
            }
        }

        if (!$entity || !$user->canAccessEntity((int) $entity->id)) {
            return redirect()->route('participations.index')
                ->with('error', 'Debe seleccionar una entidad válida primero.');
        }

        $sets = Set::query()
            ->where('entity_id', $entity->id)
            ->with(['reserve.lottery'])
            ->whereHas('reserve.lottery')
            ->orderByDesc('id')
            ->get();

        $paidByReserveId = \App\Models\DevolutionPayment::query()
            ->join('devolutions', 'devolution_payments.devolution_id', '=', 'devolutions.id')
            ->where('devolutions.entity_id', $entity->id)
            ->whereNull('devolutions.seller_id')
            ->whereNotNull('devolutions.reserve_id')
            ->selectRaw('devolutions.reserve_id, SUM(devolution_payments.amount) as paid_total')
            ->groupBy('devolutions.reserve_id')
            ->pluck('paid_total', 'reserve_id')
            ->map(fn ($v) => (float) $v)
            ->all();

        $designFormats = $sets->map(function (Set $set) use ($paidByReserveId) {
            $counts = Participation::where('set_id', $set->id)
                ->selectRaw("
                    COUNT(*) as total,
                    SUM(CASE WHEN status IN ('vendida', 'pagada') THEN 1 ELSE 0 END) as sold,
                    SUM(CASE WHEN status IN ('vendida', 'pagada') AND (participation_code IS NULL OR participation_code NOT LIKE '1D/%') THEN 1 ELSE 0 END) as fisicas_sold,
                    SUM(CASE WHEN status IN ('vendida', 'pagada') AND participation_code LIKE '1D/%' THEN 1 ELSE 0 END) as digitales_sold,
                    SUM(CASE WHEN status = 'devuelta' THEN 1 ELSE 0 END) as returned,
                    SUM(CASE WHEN status = 'anulada' THEN 1 ELSE 0 END) as cancelled,
                    SUM(CASE WHEN status IN ('disponible', 'asignada') THEN 1 ELSE 0 END) as available
                ")
                ->first();

            $wrapper = new \stdClass();
            $wrapper->set = $set;
            $wrapper->set_stats = [
                'total' => (int) ($counts->total ?? 0),
                'sold' => (int) ($counts->sold ?? 0),
                'fisicas_sold' => (int) ($counts->fisicas_sold ?? 0),
                'digitales_sold' => (int) ($counts->digitales_sold ?? 0),
                'returned' => (int) ($counts->returned ?? 0),
                'cancelled' => (int) ($counts->cancelled ?? 0),
                'available' => (int) ($counts->available ?? 0),
                'paid_amount' => (float) ($paidByReserveId[(int) $set->reserve_id] ?? 0.0),
            ];

            return $wrapper;
        })->values();

        $preselectReserveId = (int) $request->query('reserve_id', 0);
        $preselectLotteryId = (int) $request->query('lottery_id', 0);
        $backUrl = $request->query('from') === 'devolutions'
            ? route('devolutions.index', ['tipo' => 'administracion'])
            : route('participations.create');

        return view('participations.apunte', compact(
            'entity',
            'designFormats',
            'preselectReserveId',
            'preselectLotteryId',
            'backUrl'
        ));
    }

    /**
     * Lista participaciones candidatas a anulación dentro de un set/reserva.
     * Entidad/Administración solo pueden anular disponibles/asignadas; SuperAdmin también vendidas.
     */
    public function getCancellationCandidates(Request $request)
    {
        $validated = $request->validate([
            'set_id' => 'required|integer|exists:sets,id',
            'desde' => 'nullable|integer|min:1',
            'hasta' => 'nullable|integer|min:1',
            'participation_number' => 'nullable|string|max:30',
        ]);

        $user = auth()->user();
        $set = Set::with(['entity', 'reserve.lottery'])->findOrFail((int) $validated['set_id']);

        if (!$user || !$user->canAccessEntity((int) $set->entity_id)) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos sobre esta entidad.'], 403);
        }

        $isSuperAdmin = $user->isSuperAdmin();

        $query = Participation::query()
            ->where('set_id', $set->id)
            ->with(['seller.user:id,name,last_name'])
            ->orderBy('participation_number');

        if (!empty($validated['desde']) && !empty($validated['hasta'])) {
            $min = min((int) $validated['desde'], (int) $validated['hasta']);
            $max = max((int) $validated['desde'], (int) $validated['hasta']);
            $query->whereBetween('participation_number', [$min, $max]);
        } elseif (!empty($validated['desde'])) {
            $query->where('participation_number', (int) $validated['desde']);
        } elseif (!empty($validated['participation_number'])) {
            $needle = trim((string) $validated['participation_number']);
            if (str_contains($needle, '/')) {
                $parts = explode('/', $needle);
                $needle = end($parts) ?: $needle;
            }
            $numInt = (int) ltrim(preg_replace('/\D/', '', $needle), '0');
            if ($numInt > 0) {
                $query->where('participation_number', $numInt);
            } else {
                $query->where('participation_code', 'like', '%' . $needle . '%');
            }
        }

        $items = $query->limit(250)->get()->map(function (Participation $p) use ($isSuperAdmin) {
            $status = (string) $p->status;
            $canCancel = false;
            $blockedReason = null;

            if (in_array($status, ['anulada', 'devuelta', 'pagada'], true)) {
                $blockedReason = 'Estado "' . $status . '" no anulable';
            } elseif ($status === 'vendida') {
                if ($isSuperAdmin) {
                    $canCancel = true;
                } else {
                    $blockedReason = 'Vendida (solo SuperAdmin puede anular)';
                }
            } elseif (in_array($status, ['disponible', 'asignada'], true)) {
                $canCancel = true;
            } else {
                $blockedReason = 'Estado "' . $status . '" no anulable';
            }

            $sellerName = $p->seller?->user
                ? trim(($p->seller->user->name ?? '') . ' ' . ($p->seller->user->last_name ?? ''))
                : '—';

            return [
                'id' => $p->id,
                'code' => $p->display_participation_code ?: $p->participation_code,
                'number' => $p->participation_number,
                'status' => $status,
                'seller' => $sellerName ?: '—',
                'can_cancel' => $canCancel,
                'blocked_reason' => $blockedReason,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'is_super_admin' => $isSuperAdmin,
            'items' => $items,
        ]);
    }

    /**
     * Anula participaciones desde el módulo de Participaciones con motivo obligatorio.
     */
    public function cancelParticipations(Request $request)
    {
        $validated = $request->validate([
            'set_id' => 'required|integer|exists:sets,id',
            'participation_ids' => 'required|array|min:1',
            'participation_ids.*' => 'integer|exists:participations,id',
            'motivo' => 'required|string|min:3|max:500',
        ], [
            'motivo.required' => 'Debe indicar el motivo de la anulación.',
            'motivo.min' => 'El motivo de la anulación debe tener al menos 3 caracteres.',
        ]);

        $user = auth()->user();
        $set = Set::findOrFail((int) $validated['set_id']);

        if (!$user || !$user->canAccessEntity((int) $set->entity_id)) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos sobre esta entidad.'], 403);
        }

        if ($user->isPanelAccount() && $user->panel_account_type === 'entity') {
            return response()->json(['success' => false, 'message' => 'La cuenta de solo lectura de la entidad no puede anular participaciones.'], 403);
        }

        $isSuperAdmin = $user->isSuperAdmin();
        $ids = array_values(array_unique(array_map('intval', $validated['participation_ids'])));
        $motivo = trim((string) $validated['motivo']);

        try {
            $cancelledCount = DB::transaction(function () use ($set, $ids, $isSuperAdmin, $motivo, $user) {
                $participations = Participation::where('set_id', $set->id)
                    ->whereIn('id', $ids)
                    ->lockForUpdate()
                    ->get();

                if ($participations->isEmpty()) {
                    throw new \RuntimeException('No se encontraron participaciones válidas en el set seleccionado.');
                }

                $nonCancellablePermanent = $participations->whereIn('status', ['anulada', 'devuelta', 'pagada']);
                if ($nonCancellablePermanent->isNotEmpty()) {
                    throw new \RuntimeException('No se pueden anular participaciones ya anuladas, devueltas o pagadas.');
                }

                $soldOnes = $participations->where('status', 'vendida');
                if ($soldOnes->isNotEmpty() && !$isSuperAdmin) {
                    throw new \DomainException('Solo el Super Administrador puede anular participaciones vendidas.');
                }

                $now = now();
                foreach ($participations->pluck('id')->chunk(500) as $chunk) {
                    Participation::whereIn('id', $chunk->all())->update([
                        'status' => 'anulada',
                        'cancellation_reason' => $motivo,
                        'cancelled_by' => $user->id,
                        'cancellation_date' => $now->format('Y-m-d'),
                        'updated_at' => $now,
                    ]);
                }

                foreach ($participations as $p) {
                    ParticipationActivityLog::log($p->id, 'cancelled', [
                        'entity_id' => $p->entity_id,
                        'seller_id' => $p->seller_id,
                        'old_status' => $p->status,
                        'new_status' => 'anulada',
                        'description' => 'Participación anulada: ' . $motivo,
                        'metadata' => [
                            'cancellation_reason' => $motivo,
                            'cancelled_by' => $user->id,
                            'cancellation_date' => $now->format('Y-m-d'),
                            'source' => 'participations_module',
                        ],
                    ]);
                }

                return $participations->count();
            });

            return response()->json([
                'success' => true,
                'cancelled_count' => $cancelledCount,
                'message' => "Se han anulado correctamente {$cancelledCount} " . ($cancelledCount === 1 ? 'participación' : 'participaciones') . '.',
            ]);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Error anulando participaciones: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Error al procesar la anulación.'], 500);
        }
    }

    /**
     * Pantalla exclusiva de Super Administrador para rescatar o cambiar estado de participaciones
     * (nunca permite tocar participaciones vendidas o pagadas; esas solo en base de datos).
     */
    public function showStatusChangePage(Request $request, ?Entity $entity = null)
    {
        $user = auth()->user();
        if (! $user || ! $user->isSuperAdmin()) {
            abort(403, 'Solo el Super Administrador puede acceder al cambio de estado de participaciones.');
        }

        if (! $entity) {
            $sessionEntity = $request->session()->get('selected_entity');
            if ($sessionEntity && isset($sessionEntity->id)) {
                $entity = Entity::find($sessionEntity->id);
            }
        }

        if (! $entity) {
            return redirect()->route('participations.index')
                ->with('error', 'Debe seleccionar una entidad válida primero.');
        }

        $sets = Set::query()
            ->where('entity_id', $entity->id)
            ->with(['reserve.lottery'])
            ->whereHas('reserve.lottery')
            ->orderByDesc('id')
            ->get();

        $designFormats = $sets->map(function (Set $set) {
            $counts = Participation::where('set_id', $set->id)
                ->selectRaw("
                    COUNT(*) as total,
                    SUM(CASE WHEN status IN ('vendida', 'pagada') THEN 1 ELSE 0 END) as sold,
                    SUM(CASE WHEN status = 'devuelta' THEN 1 ELSE 0 END) as returned,
                    SUM(CASE WHEN status = 'anulada' THEN 1 ELSE 0 END) as cancelled,
                    SUM(CASE WHEN status IN ('disponible', 'asignada') THEN 1 ELSE 0 END) as available
                ")
                ->first();

            $wrapper = new \stdClass();
            $wrapper->set = $set;
            $wrapper->set_stats = [
                'total' => (int) ($counts->total ?? 0),
                'sold' => (int) ($counts->sold ?? 0),
                'returned' => (int) ($counts->returned ?? 0),
                'cancelled' => (int) ($counts->cancelled ?? 0),
                'available' => (int) ($counts->available ?? 0),
            ];

            return $wrapper;
        })->values();

        $recentStatusLogs = ParticipationActivityLog::query()
            ->where('entity_id', $entity->id)
            ->where('activity_type', 'status_changed_superadmin')
            ->with(['user:id,name', 'participation:id,participation_code,participation_number'])
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return view('participations.status_change', compact('entity', 'designFormats', 'recentStatusLogs'));
    }

    /**
     * Lista participaciones candidatas a cambio de estado para el Super Administrador.
     * Bloquea siempre las participaciones con estado 'vendida' o 'pagada' (solo en BD).
     */
    public function getStatusChangeCandidates(Request $request)
    {
        $user = auth()->user();
        if (! $user || ! $user->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Solo el Super Administrador puede consultar cambios de estado.'], 403);
        }

        $validated = $request->validate([
            'set_id' => 'required|integer|exists:sets,id',
            'desde' => 'nullable|integer|min:1',
            'hasta' => 'nullable|integer|min:1',
            'participation_number' => 'nullable|string|max:30',
        ]);

        $set = Set::with(['entity', 'reserve.lottery'])->findOrFail((int) $validated['set_id']);

        $query = Participation::query()
            ->where('set_id', $set->id)
            ->with(['seller.user:id,name,last_name'])
            ->orderBy('participation_number');

        if (! empty($validated['desde']) && ! empty($validated['hasta'])) {
            $min = min((int) $validated['desde'], (int) $validated['hasta']);
            $max = max((int) $validated['desde'], (int) $validated['hasta']);
            $query->whereBetween('participation_number', [$min, $max]);
        } elseif (! empty($validated['desde'])) {
            $query->where('participation_number', (int) $validated['desde']);
        } elseif (! empty($validated['participation_number'])) {
            $needle = trim((string) $validated['participation_number']);
            if (str_contains($needle, '/')) {
                $parts = explode('/', $needle);
                $needle = end($parts) ?: $needle;
            }
            $numInt = (int) ltrim(preg_replace('/\D/', '', $needle), '0');
            if ($numInt > 0) {
                $query->where('participation_number', $numInt);
            } else {
                $query->where('participation_code', 'like', '%' . $needle . '%');
            }
        }

        $items = $query->limit(250)->get()->map(function (Participation $p) {
            $status = (string) $p->status;
            $isSoldLocked = in_array($status, ['vendida', 'pagada'], true);
            $canChange = ! $isSoldLocked;
            $blockedReason = $isSoldLocked
                ? 'Estado "' . $status . '" bloqueado (las vendidas/pagadas solo se modifican en base de datos)'
                : null;

            $sellerName = $p->seller?->user
                ? trim(($p->seller->user->name ?? '') . ' ' . ($p->seller->user->last_name ?? ''))
                : '—';

            return [
                'id' => $p->id,
                'code' => $p->display_participation_code ?: $p->participation_code,
                'number' => $p->participation_number,
                'status' => $status,
                'seller' => $sellerName ?: '—',
                'can_change' => $canChange,
                'blocked_reason' => $blockedReason,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'items' => $items,
        ]);
    }

    /**
     * Cambia el estado de participaciones (solo Super Administrador, con palabra de confirmación y log).
     * Nunca permite modificar participaciones en estado 'vendida' o 'pagada'.
     */
    public function changeParticipationStatuses(Request $request)
    {
        $user = auth()->user();
        if (! $user || ! $user->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Solo el Super Administrador puede cambiar estados de participaciones.'], 403);
        }

        $validated = $request->validate([
            'set_id' => 'required|integer|exists:sets,id',
            'participation_ids' => 'required|array|min:1',
            'participation_ids.*' => 'integer|exists:participations,id',
            'new_status' => 'required|in:disponible,asignada,devuelta,anulada',
            'motivo' => 'required|string|min:3|max:500',
            'confirm_word' => 'required|string|max:30',
        ], [
            'motivo.required' => 'Debe indicar el motivo del cambio de estado.',
            'motivo.min' => 'El motivo debe tener al menos 3 caracteres.',
            'confirm_word.required' => 'Debe escribir la palabra de confirmación CAMBIAR.',
        ]);

        if (strtoupper(trim((string) $validated['confirm_word'])) !== 'CAMBIAR') {
            return response()->json([
                'success' => false,
                'message' => 'Palabra de confirmación incorrecta. Escribe exactamente CAMBIAR.',
            ], 422);
        }

        $set = Set::with('entity')->findOrFail((int) $validated['set_id']);
        $ids = array_values(array_unique(array_map('intval', $validated['participation_ids'])));
        $newStatus = (string) $validated['new_status'];
        $motivo = trim((string) $validated['motivo']);

        try {
            $result = DB::transaction(function () use ($set, $ids, $newStatus, $motivo, $user, $request) {
                $participations = Participation::where('set_id', $set->id)
                    ->whereIn('id', $ids)
                    ->lockForUpdate()
                    ->get();

                if ($participations->isEmpty()) {
                    throw new \RuntimeException('No se encontraron participaciones válidas en el set seleccionado.');
                }

                $soldLocked = $participations->whereIn('status', ['vendida', 'pagada']);
                if ($soldLocked->isNotEmpty()) {
                    throw new \RuntimeException('Hay participaciones en estado vendida o pagada: no se pueden tocar desde el panel (solo en base de datos).');
                }

                $toUpdate = $participations->filter(fn (Participation $p) => $p->status !== $newStatus);
                if ($toUpdate->isEmpty()) {
                    throw new \RuntimeException('Todas las participaciones seleccionadas ya tienen el estado "' . $newStatus . '".');
                }

                $now = now();
                $updatePayload = [
                    'status' => $newStatus,
                    'updated_at' => $now,
                ];

                if (in_array($newStatus, ['disponible', 'asignada'], true)) {
                    $updatePayload['cancellation_reason'] = null;
                    $updatePayload['cancelled_by'] = null;
                    $updatePayload['cancellation_date'] = null;
                    $updatePayload['return_date'] = null;
                    $updatePayload['return_reason'] = null;
                    if ($newStatus === 'disponible') {
                        $updatePayload['seller_id'] = null;
                        $updatePayload['assigned_at'] = null;
                    }
                } elseif ($newStatus === 'anulada') {
                    $updatePayload['cancellation_reason'] = $motivo;
                    $updatePayload['cancelled_by'] = $user->id;
                    $updatePayload['cancellation_date'] = $now->format('Y-m-d');
                } elseif ($newStatus === 'devuelta') {
                    $updatePayload['return_date'] = $now->format('Y-m-d');
                    $updatePayload['return_reason'] = $motivo;
                }

                foreach ($toUpdate->pluck('id')->chunk(500) as $chunk) {
                    Participation::whereIn('id', $chunk->all())->update($updatePayload);
                }

                $oldStatusBreakdown = $toUpdate->groupBy('status')->map->count()->toArray();
                $totalChanged = $toUpdate->count();
                $howSummary = collect($oldStatusBreakdown)
                    ->map(fn ($cnt, $st) => "{$cnt} de {$st} → {$newStatus}")
                    ->implode(', ');

                foreach ($toUpdate as $p) {
                    ParticipationActivityLog::log($p->id, 'status_changed_superadmin', [
                        'entity_id' => $p->entity_id,
                        'seller_id' => $p->seller_id,
                        'old_status' => $p->status,
                        'new_status' => $newStatus,
                        'description' => "Cambio de estado por SuperAdmin ({$p->status} → {$newStatus}): {$motivo}",
                        'metadata' => [
                            'motivo' => $motivo,
                            'changed_by' => $user->id,
                            'changed_by_name' => $user->name,
                            'batch_count' => $totalChanged,
                            'how' => $howSummary,
                            'confirm_word' => 'CAMBIAR',
                            'ip_address' => $request->ip(),
                            'source' => 'superadmin_status_change',
                        ],
                    ]);
                }

                Log::info('SUPERADMIN_PARTICIPATION_STATUS_CHANGE', [
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'entity_id' => $set->entity_id,
                    'set_id' => $set->id,
                    'count' => $totalChanged,
                    'new_status' => $newStatus,
                    'old_statuses' => $oldStatusBreakdown,
                    'how' => $howSummary,
                    'motivo' => $motivo,
                    'ip' => $request->ip(),
                ]);

                return [
                    'count' => $totalChanged,
                    'how' => $howSummary,
                ];
            });

            return response()->json([
                'success' => true,
                'changed_count' => $result['count'],
                'how' => $result['how'],
                'message' => "Estado actualizado en {$result['count']} " . ($result['count'] === 1 ? 'participación' : 'participaciones') . " ({$result['how']}).",
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Error cambiando estado de participaciones (SuperAdmin): ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Error al procesar el cambio de estado.'], 500);
        }
    }

    /**
     * Comprueba si un set sigue en periodo de venta activo para que la entidad pueda revertir una física vendida.
     */
    private function isSetInActiveSalePeriod(Set $set): array
    {
        $lottery = $set->reserve?->lottery;
        if (! $lottery) {
            return [false, 'No se encontró el sorteo asociado a este set.'];
        }
        if (! empty($lottery->is_scrutiny_done)) {
            return [false, 'El sorteo ya está escrutado; fuera del periodo de venta.'];
        }
        if ($lottery->draw_date && \Carbon\Carbon::parse($lottery->draw_date)->endOfDay()->isPast()) {
            return [false, 'La fecha del sorteo ya ha pasado; fuera del periodo de venta.'];
        }
        $prizeClosed = \App\Models\EntityLotteryPrizeSetting::query()
            ->where('entity_id', $set->entity_id)
            ->where('lottery_id', $lottery->id)
            ->whereNotNull('prize_payment_mode')
            ->exists();
        if ($prizeClosed) {
            return [false, 'El sorteo ya tiene el cierre y modalidad de pago confirmados; fuera del periodo de venta.'];
        }

        return [true, null];
    }

    /**
     * Pantalla exclusiva para el gestor de entidad: revertir una participación física de 'vendida' a 'disponible'
     * durante el periodo de venta introduciendo los 20/21 dígitos de control de la papeleta física.
     */
    public function showEntityRevertSoldPage(Request $request, ?Entity $entity = null)
    {
        $user = auth()->user();
        if (! $user || (! $user->isEntity() && ! $user->isSuperAdmin())) {
            abort(403, 'No tienes permisos para acceder a esta sección.');
        }
        if ($user->isPanelAccount() && $user->panel_account_type === 'entity') {
            abort(403, 'La cuenta de solo consulta de la entidad no puede revertir participaciones.');
        }

        if (! $entity) {
            $sessionEntity = $request->session()->get('selected_entity');
            if ($sessionEntity && isset($sessionEntity->id)) {
                $entity = Entity::find($sessionEntity->id);
            }
        }
        if (! $entity || ! $user->canAccessEntity((int) $entity->id)) {
            return redirect()->route('participations.index')
                ->with('error', 'Debe seleccionar una entidad válida primero.');
        }

        $sets = Set::query()
            ->where('entity_id', $entity->id)
            ->with(['reserve.lottery'])
            ->whereHas('reserve.lottery')
            ->orderByDesc('id')
            ->get()
            ->map(function (Set $set) {
                [$inPeriod, $reason] = $this->isSetInActiveSalePeriod($set);
                $set->in_sale_period = $inPeriod;
                $set->sale_period_reason = $reason;

                return $set;
            });

        $recentRevertLogs = ParticipationActivityLog::query()
            ->where('entity_id', $entity->id)
            ->where('activity_type', 'reverted_sold_by_entity')
            ->with(['user:id,name', 'participation:id,participation_code,participation_number'])
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return view('participations.entity_revert_sold', compact('entity', 'sets', 'recentRevertLogs'));
    }

    /**
     * Revierte UNA participación física de estado 'vendida' a 'disponible' validando los dígitos de control
     * de la papeleta física y que el sorteo esté dentro del periodo de venta.
     */
    public function entityRevertSoldByControlCode(Request $request)
    {
        $user = auth()->user();
        if (! $user || (! $user->isEntity() && ! $user->isSuperAdmin())) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos para realizar esta acción.'], 403);
        }
        if ($user->isPanelAccount() && $user->panel_account_type === 'entity') {
            return response()->json(['success' => false, 'message' => 'La cuenta de solo consulta de la entidad no puede realizar cambios.'], 403);
        }

        $validated = $request->validate([
            'set_id' => 'required|integer|exists:sets,id',
            'control_code' => 'required|string|min:18|max:30',
            'motivo' => 'required|string|min:3|max:500',
            'confirm_word' => 'required|string|max:40',
        ], [
            'control_code.required' => 'Debes introducir los dígitos de control de la participación física.',
            'control_code.min' => 'El código de control debe tener al menos 18 dígitos (20-21 dígitos impresos).',
            'motivo.required' => 'Debes indicar el motivo del error.',
            'confirm_word.required' => 'Debes escribir exactamente CONFIRMAR CAMBIO para autorizar la operación.',
        ]);

        if (strtoupper(trim((string) $validated['confirm_word'])) !== 'CONFIRMAR CAMBIO') {
            return response()->json([
                'success' => false,
                'message' => 'Frase de confirmación incorrecta. Escribe exactamente CONFIRMAR CAMBIO.',
            ], 422);
        }

        $set = Set::with(['entity', 'reserve.lottery'])->findOrFail((int) $validated['set_id']);
        if (! $user->canAccessEntity((int) $set->entity_id)) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos sobre esta entidad.'], 403);
        }

        [$inSalePeriod, $periodReason] = $this->isSetInActiveSalePeriod($set);
        if (! $inSalePeriod) {
            return response()->json(['success' => false, 'message' => $periodReason ?: 'Fuera del periodo de venta.'], 422);
        }

        $cleanControl = preg_replace('/\D+/', '', (string) $validated['control_code']);
        if (strlen($cleanControl) < 18) {
            return response()->json(['success' => false, 'message' => 'Introduce los 20/21 dígitos numéricos de control impresos en la papeleta.'], 422);
        }

        $matchedNumber = null;
        if (is_array($set->tickets)) {
            foreach ($set->tickets as $t) {
                $r = preg_replace('/\D+/', '', (string) ($t['r'] ?? ''));
                if ($r !== '' && hash_equals($r, $cleanControl)) {
                    $matchedNumber = isset($t['n']) ? (int) $t['n'] : null;
                    break;
                }
            }
        }

        if (! $matchedNumber) {
            return response()->json([
                'success' => false,
                'message' => 'Los dígitos de control no coinciden con ninguna participación física de este set.',
            ], 422);
        }

        $motivo = trim((string) $validated['motivo']);

        try {
            $reverted = DB::transaction(function () use ($set, $matchedNumber, $cleanControl, $motivo, $user, $request) {
                $participation = Participation::where('set_id', $set->id)
                    ->where('participation_number', $matchedNumber)
                    ->lockForUpdate()
                    ->first();

                if (! $participation) {
                    throw new \RuntimeException('No se encontró la participación física en el set seleccionado.');
                }
                if (str_starts_with((string) $participation->participation_code, '1D/')) {
                    throw new \RuntimeException('Solo se pueden revertir participaciones físicas (las digitales no se pueden revertir).');
                }
                if ($participation->status !== 'vendida') {
                    throw new \RuntimeException('Solo se puede revertir una participación que esté en estado "vendida" (estado actual: "' . $participation->status . '").');
                }
                if ($participation->collected_at !== null) {
                    throw new \RuntimeException('Esta participación ya consta como cobrada y no puede revertirse.');
                }

                $oldSellerId = $participation->seller_id;
                $participation->update([
                    'status' => 'disponible',
                    'seller_id' => null,
                    'assigned_at' => null,
                    'sale_date' => null,
                    'sale_time' => null,
                    'sale_amount' => null,
                    'payment_method' => null,
                    'buyer_name' => null,
                    'buyer_phone' => null,
                    'buyer_email' => null,
                    'buyer_nif' => null,
                ]);

                ParticipationActivityLog::log($participation->id, 'reverted_sold_by_entity', [
                    'entity_id' => $participation->entity_id,
                    'seller_id' => $oldSellerId,
                    'old_status' => 'vendida',
                    'new_status' => 'disponible',
                    'description' => 'Entidad revirtió participación física de vendida a disponible mediante código de control: ' . $motivo,
                    'metadata' => [
                        'motivo' => $motivo,
                        'control_code_last4' => substr($cleanControl, -4),
                        'reverted_by' => $user->id,
                        'reverted_by_name' => $user->name,
                        'ip_address' => $request->ip(),
                        'source' => 'entity_revert_sold_control_code',
                    ],
                ]);

                Log::info('ENTITY_REVERT_SOLD_BY_CONTROL_CODE', [
                    'user_id' => $user->id,
                    'entity_id' => $participation->entity_id,
                    'set_id' => $set->id,
                    'participation_id' => $participation->id,
                    'participation_code' => $participation->participation_code,
                    'motivo' => $motivo,
                    'ip' => $request->ip(),
                ]);

                return $participation;
            });

            return response()->json([
                'success' => true,
                'message' => 'Participación ' . ($reverted->display_participation_code ?: $reverted->participation_code) . ' revertida correctamente de "vendida" a "disponible".',
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Error revertiendo participación vendida por entidad: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Error al procesar la reversión.'], 500);
        }
    }
}
