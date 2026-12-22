<?php

namespace App\Http\Controllers;

use App\Models\Lottery;
use App\Models\LotteryType;
use App\Models\Administration;
use App\Models\LotteryResult;
use App\Jobs\NotifyLotteryResultsPublishedJob;
use App\Services\EntityLotteryPrizeService;
use App\Services\NavidadScrapingService;
use App\Support\LotteryPanelAccess;
use App\Rules\ValidCalendarDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Http;

class LotteryController extends Controller
{
    use \App\Http\Controllers\Concerns\AutoSelectsPanelScope;

    /** @var array{ok: bool, warning: ?string, kept_existing: bool, count: int, sources: array}|null */
    private ?array $lastPedreasFetchMeta = null;

    /**
     * Mostrar lista de sorteos
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        $filterAdministration = \App\Support\AdministrationListFilter::resolve($request, $user);

        $lotteryAccess = LotteryPanelAccess::for($user);
        $query = Lottery::with(['lotteryType'])
            ->orderBy('draw_date', 'desc')
            ->orderBy('id', 'desc');

        if ($lotteryAccess['canViewEntityPrizesOnly'] ?? false) {
            $entityIds = $user->accessibleEntityIds();
            if (empty($entityIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('reserves', fn ($q) => $q->whereIn('entity_id', $entityIds));
            }
        }

        if ($filterAdministration) {
            $query->whereHas('reserves.entity', fn ($q) => $q->where('administration_id', $filterAdministration->id));
        }

        $lotteries = $query->get();

        return view('lottery.index', compact('lotteries', 'lotteryAccess', 'filterAdministration'));
    }

    /**
     * Mostrar formulario para crear sorteo
     */
    public function create()
    {
        LotteryPanelAccess::ensureCanManageLotteries();

        $lotteryTypes = LotteryType::where('is_active', true)->get();

        return view('lottery.add', compact('lotteryTypes'));
    }

    /**
     * Guardar nuevo sorteo
     */
    public function store(Request $request)
    {
        LotteryPanelAccess::ensureCanManageLotteries();

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:lotteries,name',
            'description' => 'nullable|string',
            'draw_date' => ValidCalendarDate::afterToday(),
            'draw_time' => 'nullable|date_format:H:i',
            'deadline_date' => array_merge(ValidCalendarDate::afterToday(false), ['before:draw_date']),
            'deadline_time' => 'required|date_format:H:i',
            'ticket_price' => 'required|numeric|gt:0',
            'is_special' => 'nullable|boolean',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'lottery_type_id' => 'required|integer|exists:lottery_types,id',
            'total_tickets' => 'nullable|integer|min:1',
            'prize_description' => 'nullable|string|max:255',
            'prize_value' => 'nullable|numeric|min:0',
        ], [
            'name.unique' => 'Ya existe un sorteo con ese número/código.',
            'ticket_price.gt' => 'El precio del décimo debe ser mayor que 0 €.',
            'lottery_type_id.exists' => 'El tipo de sorteo seleccionado no existe.',
            'deadline_date.before' => 'La fecha límite debe ser como máximo el día anterior al sorteo (23:59).',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $data = $validator->validated();
        $data['sold_tickets'] = 0;
        $data['status'] = 1; // 1 = active
        $data['is_special'] = $request->boolean('is_special');
        $data['total_tickets'] = $data['total_tickets'] ?? 1000;
        $data['prize_description'] = $data['prize_description'] ?? 'Premio principal';
        $data['prize_value'] = $data['prize_value'] ?? 1000.00;

        // Manejar la imagen si se subió
        if ($request->hasFile('image')) {
            $image = $request->file('image');
            $imageName = time() . '_' . $image->getClientOriginalName();
            $image->move(public_path('uploads'), $imageName);
            $data['image'] = $imageName;
        }

        Lottery::create($data);

        return redirect()->route('lotteries.index')
            ->with('success', 'Sorteo creado exitosamente');
    }

    /**
     * Mostrar sorteo específico
     */
    public function show(Lottery $lottery, EntityLotteryPrizeService $entityPrizeService)
    {
        $lottery->load(['lotteryType']);
        $lotteryAccess = LotteryPanelAccess::for(auth()->user());

        if ($lotteryAccess['canViewEntityPrizesOnly'] ?? false) {
            $entity = $entityPrizeService->resolveViewEntity(auth()->user());
            if (! $entity || ! $entityPrizeService->entityParticipatesInLottery($entity, $lottery)) {
                abort(403, 'No tiene acceso al premio de este sorteo.');
            }

            $scrutiny = $entityPrizeService->getScrutinyForEntity($entity, $lottery);
            $participationStats = $entityPrizeService->participationStats($entity, $lottery);
            $entityResults = $scrutiny?->detailedResults ?? collect();
            $totalEntityPrize = $entityResults->sum(fn ($result) => $entityPrizeService->recalculateDecimos($result, $lottery)['premio_total']);

            $prizeSetting = app(\App\Services\EntityLotteryPrizePaymentService::class)
                ->getSettings((int) $entity->id, (int) $lottery->id);

            return view('lottery.show_entity_prizes', compact(
                'lottery',
                'entity',
                'scrutiny',
                'participationStats',
                'entityResults',
                'totalEntityPrize',
                'entityPrizeService',
                'prizeSetting'
            ));
        }

        return view('lottery.show', compact('lottery', 'lotteryAccess'));
    }

    /**
     * Mostrar formulario para editar sorteo
     */
    public function edit(Lottery $lottery)
    {
        LotteryPanelAccess::ensureCanManageLotteries();

        $lotteryTypes = LotteryType::where('is_active', true)->get();

        return view('lottery.edit', compact('lottery', 'lotteryTypes'));
    }

    /**
     * Actualizar sorteo
     */
    public function update(Request $request, Lottery $lottery)
    {
        LotteryPanelAccess::ensureCanManageLotteries();

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:lotteries,name,'.$lottery->id,
            'description' => 'nullable|string',
            'draw_date' => ValidCalendarDate::rules(true),
            'draw_time' => 'nullable|date_format:H:i',
            'deadline_date' => array_merge(ValidCalendarDate::rules(false), ['before:draw_date']),
            'deadline_time' => 'required|date_format:H:i',
            'ticket_price' => 'required|numeric|gt:0',
            'is_special' => 'nullable|boolean',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'lottery_type_id' => 'required|integer|exists:lottery_types,id',
            'status' => 'nullable|integer|in:1,2,3,4', // 1=active, 2=inactive, 3=completed, 4=cancelled
            'total_tickets' => 'nullable|integer|min:1',
            'prize_description' => 'nullable|string|max:255',
            'prize_value' => 'nullable|numeric|min:0',
        ], [
            'name.unique' => 'Ya existe otro sorteo con ese número/código.',
            'ticket_price.gt' => 'El precio del décimo debe ser mayor que 0 €.',
            'lottery_type_id.exists' => 'El tipo de sorteo seleccionado no existe.',
            'deadline_date.before' => 'La fecha límite debe ser como máximo el día anterior al sorteo (23:59).',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $data = $validator->validated();
        $data['is_special'] = $request->boolean('is_special');

        if ($lottery->reserves()->exists() || $lottery->sets()->exists()) {
            $currentDrawDate = $lottery->draw_date ? $lottery->draw_date->toDateString() : null;
            $newDrawDate = \Carbon\Carbon::parse($data['draw_date'])->toDateString();
            $changedCore = round((float) $data['ticket_price'], 2) !== round((float) $lottery->ticket_price, 2)
                || (int) $data['lottery_type_id'] !== (int) $lottery->lottery_type_id
                || ($currentDrawDate !== null && $newDrawDate !== $currentDrawDate);

            if ($changedCore) {
                return redirect()->back()
                    ->withErrors(['ticket_price' => 'No se puede modificar el precio del décimo, el tipo de sorteo ni la fecha del sorteo porque ya existen reservas o sets asociados.'])
                    ->withInput();
            }
        }

        // Manejar la imagen si se subió
        if ($request->hasFile('image')) {
            // Eliminar imagen anterior si existe
            if ($lottery->image && File::exists(public_path('uploads/' . $lottery->image))) {
                File::delete(public_path('uploads/' . $lottery->image));
            }
            
            $image = $request->file('image');
            $imageName = time() . '_' . $image->getClientOriginalName();
            $image->move(public_path('uploads'), $imageName);
            $data['image'] = $imageName;
        }

        $lottery->update($data);

        return redirect()->route('lotteries.index')
            ->with('success', 'Sorteo actualizado exitosamente');
    }

    /**
     * Eliminar sorteo
     */
    public function destroy(Lottery $lottery)
    {
        LotteryPanelAccess::ensureCanManageLotteries();

        if ($lottery->reserves()->exists() || $lottery->sets()->exists()) {
            return redirect()->back()
                ->with('error', 'No se puede eliminar el sorteo porque tiene reservas o sets asociados.');
        }

        // Eliminar imagen si existe
        if ($lottery->image && File::exists(public_path('uploads/' . $lottery->image))) {
            File::delete(public_path('uploads/' . $lottery->image));
        }

        $lottery->delete();

        return redirect()->route('lotteries.index')
            ->with('success', 'Sorteo eliminado exitosamente');
    }

    /**
     * Cambiar estado del sorteo
     */
    public function changeStatus(Request $request, Lottery $lottery)
    {
        LotteryPanelAccess::ensureCanManageLotteries();

        $request->validate([
            'status' => 'required|integer|in:1,2,3,4' // 1=active, 2=inactive, 3=completed, 4=cancelled
        ]);

        $lottery->update(['status' => $request->status]);

        return redirect()->back()
            ->with('success', 'Estado del sorteo actualizado');
    }

    /**
     * Eliminar imagen del sorteo
     */
    public function deleteImage(Lottery $lottery)
    {
        LotteryPanelAccess::ensureCanManageLotteries();

        if ($lottery->image && File::exists(public_path('uploads/' . $lottery->image))) {
            // Eliminar archivo físico
            File::delete(public_path('uploads/' . $lottery->image));
            
            // Actualizar base de datos
            $lottery->update(['image' => null]);
            
            return response()->json(['success' => true, 'message' => 'Imagen eliminada correctamente']);
        }
        
        return response()->json(['success' => false, 'message' => 'No hay imagen para eliminar']);
    }

    /**
     * Generar sorteos basado en un rango de fechas
     */
    public function generate(Request $request)
    {
        LotteryPanelAccess::ensureCanManageLotteries();

        $validator = Validator::make($request->all(), [
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        try {
            // Convertir fechas al formato requerido por la API (YYYYMMDD)
            $dateFrom = date('Ymd', strtotime($request->date_from));
            $dateTo = date('Ymd', strtotime($request->date_to));

            // Construir URL de la API (celebrados=true: en pruebas reduce errores 503 respecto a celebrados=false)
            $apiUrl = "https://www.loteriasyapuestas.es/servicios/buscadorSorteos?game_id=LNAC&celebrados=false&fechaInicioInclusiva={$dateFrom}&fechaFinInclusiva={$dateTo}";

            // Realizar petición HTTP usando Guzzle
            $response = Http::withOptions(['verify' => config('app.http_verify_ssl')])
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
                'Accept' => 'application/json, text/plain, */*',
                'Accept-Language' => 'es-ES,es;q=0.9,en;q=0.8',
                'Accept-Encoding' => 'gzip, deflate, br',
                'Connection' => 'keep-alive',
                'Upgrade-Insecure-Requests' => '1',
            ])
            ->timeout(30)
            ->get($apiUrl);
            
            if (!$response->successful()) {
                throw new \Exception('Error HTTP: ' . $response->status() . ' - Respuesta: ' . $response->body());
            }
            
            $responseBody = $response->body();

            // Log para debug
            \Log::info('API Request', [
                'url' => $apiUrl,
                'http_code' => $response->status(),
                'response_length' => strlen($responseBody)
            ]);

            $data = json_decode($responseBody, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \Exception('Error al decodificar JSON de la API');
            }

            // Log para debug
            \Log::info('API Response for dates ' . $dateFrom . ' to ' . $dateTo, [
                'data_count' => is_array($data) ? count($data) : 'not array',
                'first_item' => is_array($data) && count($data) > 0 ? $data[0] : 'no items',
                'data_structure' => $data
            ]);

            $createdCount = 0;
            $updatedCount = 0;
            $skippedCount = 0;

            // Procesar cada sorteo del JSON (el JSON es un array directo)
            if (is_array($data) && count($data) > 0) {
                foreach ($data as $sorteo) {
                    // Validar que el sorteo tenga los datos mínimos necesarios y precio > 0
                    $precioDecimo = isset($sorteo['precioDecimo']) ? (float) $sorteo['precioDecimo'] : 0;
                    $numSorteo = trim((string) ($sorteo['num_sorteo'] ?? ''));
                    if (! isset($sorteo['fecha_sorteo']) || ! isset($sorteo['id_sorteo']) || $numSorteo === '' || $precioDecimo <= 0) {
                        $skippedCount++;
                        continue;
                    }

                    // Extraer fecha y hora del sorteo y del cierre
                    $drawParts = $this->parseApiDateTime($sorteo['fecha_sorteo']);
                    $cierreParts = $this->parseApiDateTime($sorteo['cierre'] ?? null);

                    $fechaSorteo = $drawParts['date'];
                    $horaSorteo = $drawParts['time'];
                    if (! $fechaSorteo) {
                        $skippedCount++;
                        continue;
                    }
                    $fechaCierre = $cierreParts['date']
                        ?? \Carbon\Carbon::parse($fechaSorteo)->subDay()->toDateString();
                    $horaCierre = $cierreParts['time'] ?? '23:59:00';

                    // Generar nombre único del sorteo: num_sorteo/últimas 2 cifras del año
                    $anyo = $sorteo['anyo'] ?? date('Y', strtotime($fechaSorteo));
                    $anioCortado = substr((string) $anyo, -2);
                    $nombreSorteo = str_pad($numSorteo, 3, '0', STR_PAD_LEFT) . '/' . $anioCortado;

                    $lotteryData = [
                        'name' => $nombreSorteo,
                        'description' => $sorteo['nombre'] ?? '', // Usar día de la semana como descripción
                        'draw_date' => $fechaSorteo,
                        'deadline_date' => $fechaCierre,
                        'deadline_time' => $horaCierre,
                        'draw_time' => $horaSorteo,
                        'ticket_price' => $precioDecimo, // Precio del décimo desde JSON (> 0)
                        'lottery_type_code' => $sorteo['tipoSorteo'] ?? 'S', // Código del tipo desde JSON
                        'is_special' => isset($sorteo['premio_especial']) && $sorteo['premio_especial'] > 0, // Es especial si tiene premio especial
                    ];

                    // Buscar si ya existe un sorteo con el mismo código/nombre (evita fusionar sorteos distintos en misma fecha)
                    $existingLottery = Lottery::where('name', $lotteryData['name'])->first();

                    // Buscar o crear tipo de sorteo específico
                    $typeIdentifier = $lotteryData['ticket_price'] . '_' . $lotteryData['lottery_type_code'];
                    if ($lotteryData['is_special'] && $lotteryData['lottery_type_code'] == 'S' && $lotteryData['ticket_price'] == 15) {
                        $typeIdentifier .= '_ESPECIAL';
                    }

                    $lotteryType = $this->findOrCreateLotteryType($typeIdentifier, $sorteo);
                    $lotteryData['lottery_type_id'] = $lotteryType->id;

                    if ($existingLottery) {
                        // Nunca resetear sold_tickets ni status al re-importar; y si ya tiene reservas/sets, proteger precio, tipo y fecha
                        if ($existingLottery->reserves()->exists() || $existingLottery->sets()->exists()) {
                            unset($lotteryData['ticket_price'], $lotteryData['lottery_type_id'], $lotteryData['draw_date']);
                        }
                        $existingLottery->update($lotteryData);
                        $updatedCount++;
                    } else {
                        $lotteryData['status'] = 1;
                        $lotteryData['sold_tickets'] = 0;
                        Lottery::create($lotteryData);
                        $createdCount++;
                    }
                }
            } else {
                return redirect()->route('lotteries.index')
                    ->with('warning', 'No se encontraron sorteos en el rango de fechas especificado.');
            }

            $message = "Proceso completado. Sorteos creados: {$createdCount}, Sorteos actualizados: {$updatedCount}"
                . ($skippedCount > 0 ? ", Omitidos por datos incompletos o precio <= 0: {$skippedCount}" : '');
            return redirect()->route('lotteries.index')
                ->with('success', $message);

        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Error al generar sorteos: ' . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Mostrar lista de administraciones para selección
     */
    public function showAdministrations(Request $request)
    {
        if ($redirect = $this->redirectIfImplicitAdministration($request, 'lottery.results')) {
            return $redirect;
        }

        $administrations = Administration::forUser(auth()->user())
            ->where('status', 1)
            ->get();
        return view('lottery.administrations', compact('administrations'));
    }

    /**
     * Procesar selección de administración
     */
    public function selectAdministration(Request $request)
    {
        $request->validate([
            'administration_id' => 'required|integer|exists:administrations,id'
        ]);

        // Guardar la administración seleccionada en la sesión con su manager
        $administration = Administration::with('manager')
            ->forUser(auth()->user())
            ->findOrFail($request->administration_id);
        $request->session()->put('selected_administration', $administration);

        return redirect()->route('lottery.results')
            ->with('success', 'Administración seleccionada: ' . $administration->name);
    }

    /**
     * Obtener y guardar resultados de lotería desde la API
     */
    public function fetchAndSaveResults(Request $request)
    {
        try {
            $request->validate([
                'lottery_id' => 'required|integer|exists:lotteries,id',
                'api_url' => 'nullable|url'
            ]);

            $lottery = Lottery::findOrFail($request->lottery_id);
            $syncService = app(\App\Services\LotteryResultSyncService::class);
            $res = $syncService->syncSingleLottery(
                $lottery,
                $request->input('api_url'),
                auth()->id()
            );

            if (!$res['ok']) {
                return response()->json([
                    'success' => false,
                    'message' => $res['message'],
                ], 404);
            }

            return response()->json([
                'success' => true,
                'message' => $res['message'],
                'lottery_id' => $lottery->id
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Importar resultados de un sorteo pegando el JSON oficial de SELAE desde el navegador.
     */
    public function importResultsFromJson(Request $request)
    {
        try {
            $request->validate([
                'lottery_id' => 'required|integer|exists:lotteries,id',
                'raw_json' => 'required|string|min:10',
            ]);

            $lottery = Lottery::findOrFail($request->lottery_id);
            $syncService = app(\App\Services\LotteryResultSyncService::class);
            $res = $syncService->importFromJsonPayload(
                $lottery,
                (string) $request->input('raw_json'),
                auth()->id()
            );

            if (!$res['ok']) {
                return response()->json([
                    'success' => false,
                    'message' => $res['message'],
                ], 422);
            }

            return response()->json([
                'success' => true,
                'message' => $res['message'],
                'lottery_id' => $lottery->id,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al importar JSON: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Sirve el PDF de lista oficial almacenado en el panel o intenta descargarlo de SELAE al momento.
     */
    public function downloadOfficialListPdf(Lottery $lottery)
    {
        $result = $lottery->result;
        if (!$result) {
            return redirect()->back()->with('error', 'Este sorteo aún no tiene resultados.');
        }

        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        if ($result->official_list_pdf_path && $disk->exists($result->official_list_pdf_path)) {
            $fullPath = $disk->path($result->official_list_pdf_path);

            return response()->file($fullPath, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . basename($fullPath) . '"',
            ]);
        }

        $syncService = app(\App\Services\LotteryResultSyncService::class);
        $downloaded = $syncService->downloadAndStoreOfficialListPdf($lottery, $result);

        if ($downloaded['ok'] && !empty($downloaded['path']) && $disk->exists($downloaded['path'])) {
            $fullPath = $disk->path($downloaded['path']);

            return response()->file($fullPath, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . basename($fullPath) . '"',
            ]);
        }

        $fallbackUrl = $downloaded['url'] ?? $syncService->buildOfficialListPdfUrl($lottery);
        if ($fallbackUrl) {
            return redirect()->away($fallbackUrl);
        }

        return redirect()->back()->with('error', $downloaded['message'] ?? 'No se pudo obtener la lista oficial PDF.');
    }

    /**
     * Descarga desde SELAE o guarda un PDF de lista oficial subido manualmente.
     */
    public function syncOfficialListPdf(Request $request, Lottery $lottery)
    {
        $result = $lottery->result;
        if (!$result) {
            return redirect()->back()->with('error', 'Primero deben existir resultados para este sorteo.');
        }

        $syncService = app(\App\Services\LotteryResultSyncService::class);

        if ($request->hasFile('official_list_pdf_file')) {
            $request->validate([
                'official_list_pdf_file' => 'required|file|mimes:pdf|max:15360',
            ]);
            $file = $request->file('official_list_pdf_file');
            $syncService->storeUploadedOfficialListPdf(
                $result,
                (string) file_get_contents($file->getRealPath()),
                (string) $file->getClientOriginalName()
            );

            return redirect()->back()->with('success', 'Lista oficial PDF guardada en base de datos y almacenamiento.');
        }

        $res = $syncService->downloadAndStoreOfficialListPdf($lottery, $result);
        if ($res['ok']) {
            return redirect()->back()->with('success', $res['message']);
        }

        return redirect()->back()->with('error', $res['message'] . ' Puedes abrir la URL oficial en tu navegador y subir el PDF manualmente.');
    }

    /**
     * Fuerza manualmente la generación/actualización de borradores de escrutinio para todas las administraciones del sorteo.
     */
    public function generateDraftScrutinies(Lottery $lottery)
    {
        if (!$lottery->result) {
            return redirect()->back()->with('error', 'El sorteo aún no tiene resultados publicados.');
        }

        $count = app(LotteryScrutinyController::class)
            ->generateDraftScrutiniesForLottery($lottery, auth()->id());

        return redirect()->back()->with(
            'success',
            "Borradores de escrutinio generados/actualizados para {$count} " . ($count === 1 ? 'administración' : 'administraciones') . '.'
        );
    }

    /**
     * Obtener resultados específicos de un sorteo desde la API
     */
    public function fetchSpecificResults(Request $request)
    {
        try {
            $request->validate([
                'lottery_id' => 'required|integer|exists:lotteries,id',
                'api_url' => 'required|url'
            ]);

            $lottery = Lottery::findOrFail($request->lottery_id);

            // Realizar petición a la API
            $response = Http::withOptions(['verify' => config('app.http_verify_ssl')])
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
                'Accept' => 'application/json, text/plain, */*',
                'Accept-Language' => 'es-ES,es;q=0.9,en;q=0.8',
                'Accept-Encoding' => 'gzip, deflate, br',
                'Connection' => 'keep-alive',
                'Upgrade-Insecure-Requests' => '1',
            ])
            ->timeout(30)
            ->get(html_entity_decode($request->api_url));

            if (!$response->successful()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error al obtener datos de la API: ' . $response->status()
                ], 400);
            }

            $data = $response->json();

            // return response()->json($data,422);

            // Filtrar por el número de sorteo específico
            $filteredData = null;
            if (is_array($data)) {
                // Extraer el número de sorteo del name (formato: "102/25" -> "102")
                $nameParts = explode('/', $lottery->name);
                $lotteryNumSorteo = isset($nameParts[0]) ? ltrim($nameParts[0], '0') : '';
                
                \Log::info("Buscando sorteo - Lottery name: {$lottery->name}, Num sorteo extraído: {$lotteryNumSorteo}");
                \Log::info("Total sorteos en respuesta: " . count($data));
                
                foreach ($data as $sorteo) {
                    // Comparar el num_sorteo del JSON con el número extraído del name
                    $jsonNumSorteo = isset($sorteo['num_sorteo']) ? ltrim($sorteo['num_sorteo'], '0') : '';
                    
                    \Log::info("Comparando - JSON num_sorteo: '{$jsonNumSorteo}' vs Lottery num_sorteo: '{$lotteryNumSorteo}'");
                    
                    if ($jsonNumSorteo == $lotteryNumSorteo) {
                        $filteredData = $sorteo;
                        \Log::info("¡Sorteo encontrado! num_sorteo: {$jsonNumSorteo}");
                        break;
                    }
                }
            }

            if (!$filteredData || !isset($filteredData['primerPremio']['decimo'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se encontraron resultados para el sorteo número ' . $lottery->name
                ], 404);
            }

            // Verificar si ya existe un resultado para este sorteo
            $existingResult = LotteryResult::where('lottery_id', $lottery->id)->first();

            if ($existingResult) {
                // Actualizar resultado existente
                \Log::info("Actualizando resultados para sorteo: " . $lottery->name . " (ID: " . $lottery->id . ")");
                $this->updateLotteryResult($existingResult, $filteredData);
                $message = 'Resultados actualizados exitosamente';
            } else {
                // Crear nuevo resultado
                \Log::info("Creando nuevos resultados para sorteo: " . $lottery->name . " (ID: " . $lottery->id . ")");
                $this->createLotteryResult($lottery, $filteredData);
                $message = 'Resultados guardados exitosamente';
            }

            // Obtener los datos guardados de la base de datos para incluir las pedreas
            $savedResult = LotteryResult::where('lottery_id', $lottery->id)->first();
            
            $responseData = $filteredData; // Datos originales de la API

            if (isset($responseData['extraccionesDeCincoCifras'])) {
                $responseData['extraccionesDeCincoCifras'] = $this->removeDuplicateExtractions($responseData['extraccionesDeCincoCifras']);
            }

            $pedreasMeta = $this->lastPedreasFetchMeta ?? [
                'ok' => true,
                'warning' => null,
                'kept_existing' => false,
                'count' => 0,
                'sources' => [],
            ];
            
            if ($savedResult) {
                // Agregar las pedreas a la respuesta si existen
                if (!empty($savedResult->pedreas)) {
                    $responseData['pedreas'] = $savedResult->pedreas;
                    $pedreasMeta['count'] = count($savedResult->pedreas);
                    \Log::info("Pedreas agregadas a la respuesta: " . count($savedResult->pedreas) . " elementos");
                } else {
                    \Log::info("No hay pedreas en el resultado guardado");
                }
            }

            if (!empty($pedreasMeta['warning'])) {
                $message .= '. ' . $pedreasMeta['warning'];
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'lottery_id' => $lottery->id,
                'data' => $responseData,
                'pedreas_meta' => $pedreasMeta,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Crear nuevo resultado de lotería
     */
    private function createLotteryResult(Lottery $lottery, array $data)
    {
        $resultData = [
            'lottery_id' => $lottery->id,
            'results_date' => now(),
            'is_published' => true
        ];

        // Procesar premio especial
        if (isset($data['premioEspecial']) && is_array($data['premioEspecial'])) {
            $resultData['premio_especial'] = $data['premioEspecial'];
        }

        // Procesar otros premios
        $resultData['primer_premio'] = $data['primerPremio'] ?? null;
        $resultData['segundo_premio'] = $data['segundoPremio'] ?? null;
        $resultData['terceros_premios'] = $data['tercerosPremios'] ?? [];
        $resultData['cuartos_premios'] = $data['cuartosPremios'] ?? [];
        $resultData['quintos_premios'] = $data['quintosPremios'] ?? [];

        // Las bolas repetidas de 4, 3 y 2 cifras son extracciones reales y cobran cada una
        $resultData['extracciones_cinco_cifras'] = $this->removeDuplicateExtractions($data['extraccionesDeCincoCifras'] ?? []);
        $resultData['extracciones_cuatro_cifras'] = $data['extraccionesDeCuatroCifras'] ?? [];
        $resultData['extracciones_tres_cifras'] = $data['extraccionesDeTresCifras'] ?? [];
        $resultData['extracciones_dos_cifras'] = $data['extraccionesDeDosCifras'] ?? [];

        // Procesar reintegros
        $resultData['reintegros'] = $data['reintegros'] ?? [];

        // Procesar pedreas para sorteos de Navidad (sin sobrescribir vacías si falla)
        $resultData['pedreas'] = $this->resolvePedreasForNavidad($data, null);

        LotteryResult::create($resultData);

        try {
            app(LotteryScrutinyController::class)->generateDraftScrutiniesForLottery($lottery, auth()->id());
        } catch (\Throwable $e) {
            \Log::warning('Error generando borradores tras createLotteryResult: ' . $e->getMessage());
        }

        NotifyLotteryResultsPublishedJob::dispatch($lottery->id, auth()->id());
    }

    /**
     * Actualizar resultado existente de lotería
     */
    private function updateLotteryResult(LotteryResult $result, array $data)
    {
        $updateData = [
            'results_date' => now()
        ];

        // Procesar premio especial
        if (isset($data['premioEspecial']) && is_array($data['premioEspecial'])) {
            $updateData['premio_especial'] = $data['premioEspecial'];
        }

        // Procesar otros premios
        $updateData['primer_premio'] = $data['primerPremio'] ?? null;
        $updateData['segundo_premio'] = $data['segundoPremio'] ?? null;
        $updateData['terceros_premios'] = $data['tercerosPremios'] ?? [];
        $updateData['cuartos_premios'] = $data['cuartosPremios'] ?? [];
        $updateData['quintos_premios'] = $data['quintosPremios'] ?? [];

        // Las bolas repetidas de 4, 3 y 2 cifras son extracciones reales y cobran cada una
        $updateData['extracciones_cinco_cifras'] = $this->removeDuplicateExtractions($data['extraccionesDeCincoCifras'] ?? []);
        $updateData['extracciones_cuatro_cifras'] = $data['extraccionesDeCuatroCifras'] ?? [];
        $updateData['extracciones_tres_cifras'] = $data['extraccionesDeTresCifras'] ?? [];
        $updateData['extracciones_dos_cifras'] = $data['extraccionesDeDosCifras'] ?? [];

        // Procesar reintegros
        $updateData['reintegros'] = $data['reintegros'] ?? [];

        // Pedreas Navidad: si el scrape falla, conservar las ya guardadas
        $updateData['pedreas'] = $this->resolvePedreasForNavidad($data, $result->pedreas ?? []);

        $result->update($updateData);

        try {
            app(LotteryScrutinyController::class)->generateDraftScrutiniesForLottery($result->lottery, auth()->id());
        } catch (\Throwable $e) {
            \Log::warning('Error generando borradores tras updateLotteryResult: ' . $e->getMessage());
        }

        NotifyLotteryResultsPublishedJob::dispatch((int) $result->lottery_id, auth()->id());
    }

    /**
     * Resuelve pedreas de Navidad sin borrar las existentes si la obtención falla.
     *
     * @param  array<int, mixed>|null  $existingPedreas
     * @return array<int, array<string, mixed>>
     */
    private function resolvePedreasForNavidad(array $data, ?array $existingPedreas): array
    {
        $existingPedreas = is_array($existingPedreas) ? $existingPedreas : [];

        if (($data['tipoSorteo'] ?? null) !== 'N') {
            $this->lastPedreasFetchMeta = [
                'ok' => true,
                'warning' => null,
                'kept_existing' => false,
                'count' => 0,
                'sources' => [],
            ];

            return [];
        }

        \Log::info('Sorteo de Navidad detectado, obteniendo pedreas...');

        $drawId = $data['id_sorteo'] ?? null;
        if (!$drawId) {
            $warning = 'No se encontró id_sorteo para obtener pedreas.';
            \Log::warning($warning);
            $this->lastPedreasFetchMeta = [
                'ok' => false,
                'warning' => $this->pedreasWarningMessage($warning, count($existingPedreas) > 0, []),
                'kept_existing' => count($existingPedreas) > 0,
                'count' => count($existingPedreas),
                'sources' => [],
            ];

            return $existingPedreas;
        }

        $scrapingService = new NavidadScrapingService();
        $obtained = $scrapingService->obtainPedreas($drawId);

        if (!$obtained['ok']) {
            $this->lastPedreasFetchMeta = [
                'ok' => false,
                'warning' => $this->pedreasWarningMessage(
                    $obtained['error'] ?? 'No se pudieron obtener pedreas',
                    count($existingPedreas) > 0,
                    $obtained['sources'] ?? []
                ),
                'kept_existing' => count($existingPedreas) > 0,
                'count' => count($existingPedreas),
                'sources' => $obtained['sources'] ?? [],
            ];

            \Log::error('Error obteniendo pedreas para sorteo de Navidad: ' . ($obtained['error'] ?? 'desconocido'));

            return $existingPedreas;
        }

        $formattedPedreas = $scrapingService->formatPedreasForSystem($obtained['pedreas']);
        $filteredPedreas = $this->filterPedreasExcludingMainPrizes($formattedPedreas, $data);

        if (count($filteredPedreas) === 0) {
            $this->lastPedreasFetchMeta = [
                'ok' => false,
                'warning' => $this->pedreasWarningMessage(
                    'El servicio oficial no devolvió pedreas válidas tras filtrar premios principales.',
                    count($existingPedreas) > 0,
                    $obtained['sources'] ?? []
                ),
                'kept_existing' => count($existingPedreas) > 0,
                'count' => count($existingPedreas),
                'sources' => $obtained['sources'] ?? [],
            ];

            return $existingPedreas;
        }

        \Log::info("Pedreas obtenidas para sorteo de Navidad $drawId: " . count($filteredPedreas) . ' (filtradas de ' . count($formattedPedreas) . ')');

        $this->lastPedreasFetchMeta = [
            'ok' => true,
            'warning' => null,
            'kept_existing' => false,
            'count' => count($filteredPedreas),
            'sources' => $obtained['sources'] ?? [],
        ];

        return $filteredPedreas;
    }

    private function pedreasWarningMessage(string $error, bool $keptExisting, array $sources): string
    {
        $msg = 'No se pudieron actualizar las pedreas automáticamente: ' . $error;
        if ($keptExisting) {
            $msg .= ' Se han conservado las pedreas ya guardadas.';
        } else {
            $msg .= ' Este sorteo de Navidad aún no tiene pedreas; el escrutinio no podrá liquidarlas hasta cargarlas.';
        }

        if (!empty($sources['pedreas_url']) || !empty($sources['tablas_url'])) {
            $msg .= ' Fuente: comprobador oficial de premios SELAE.';
        }

        return $msg;
    }
    
    /**
     * Filtrar pedreas excluyendo números que ya tienen premios principales
     */
    private function filterPedreasExcludingMainPrizes($pedreas, $data)
    {
        // Obtener números de premios principales
        $mainPrizeNumbers = [];
        
        // Primer premio
        if (isset($data['primerPremio']['decimo'])) {
            $mainPrizeNumbers[] = $data['primerPremio']['decimo'];
        }
        
        // Segundo premio
        if (isset($data['segundoPremio']['decimo'])) {
            $mainPrizeNumbers[] = $data['segundoPremio']['decimo'];
        }
        
        // Terceros premios
        if (isset($data['tercerosPremios']) && is_array($data['tercerosPremios'])) {
            foreach ($data['tercerosPremios'] as $tercero) {
                if (isset($tercero['decimo'])) {
                    $mainPrizeNumbers[] = $tercero['decimo'];
                }
            }
        }
        
        // Cuartos premios
        if (isset($data['cuartosPremios']) && is_array($data['cuartosPremios'])) {
            foreach ($data['cuartosPremios'] as $cuarto) {
                if (isset($cuarto['decimo'])) {
                    $mainPrizeNumbers[] = $cuarto['decimo'];
                }
            }
        }
        
        // Quintos premios
        if (isset($data['quintosPremios']) && is_array($data['quintosPremios'])) {
            foreach ($data['quintosPremios'] as $quinto) {
                if (isset($quinto['decimo'])) {
                    $mainPrizeNumbers[] = $quinto['decimo'];
                }
            }
        }
        
        // Filtrar pedreas que no estén en premios principales
        $filteredPedreas = [];
        foreach ($pedreas as $pedrea) {
            if (!in_array($pedrea['decimo'], $mainPrizeNumbers)) {
                $filteredPedreas[] = $pedrea;
            }
        }
        
        \Log::info("Números de premios principales excluidos: " . implode(', ', $mainPrizeNumbers));
        
        return $filteredPedreas;
    }

    /**
     * Mostrar resultados de un sorteo específico
     */
    public function showResults(Lottery $lottery)
    {
        $lottery->load(['result', 'lotteryType']);
        
        return view('lottery.show_results', compact('lottery'));
    }

    /**
     * Mostrar tabla de resultados de todos los sorteos
     */
    public function resultsTable()
    {
        $lotteries = Lottery::with(['result', 'lotteryType'])
            ->orderBy('draw_date', 'desc')
            ->orderBy('id', 'desc')
            ->get();
        
        return view('lottery.results_table', compact('lotteries'));
    }

    /**
     * Mostrar vista de resultados de lotería (después de seleccionar administración)
     */
    public function showLotteryResults(Request $request)
    {
        if ($request->filled('administration_id')) {
            $administration = Administration::with('manager')
                ->forUser(auth()->user())
                ->findOrFail((int) $request->administration_id);
            $request->session()->put('selected_administration', $administration);
        }

        $lotteries = Lottery::with(['result', 'lotteryType'])
            ->orderBy('draw_date', 'desc')
            ->orderBy('id', 'desc')
            ->get();
        
        return view('lottery.lottery_results', compact('lotteries'));
    }

    /**
     * Mostrar formulario para editar resultados de un sorteo específico
     */
    public function editLotteryResults($id)
    {
        $lottery = Lottery::with(['result', 'lotteryType'])->findOrFail($id);
        
        // Construir la URL de la API para este sorteo específico (celebrados=true: menos 503 al consultar el buscador)
        $apiUrl = "https://www.loteriasyapuestas.es/servicios/buscadorSorteos?game_id=LNAC&celebrados=true&fechaInicioInclusiva=" . $lottery->draw_date->format('Ymd') . "&fechaFinInclusiva=" . $lottery->draw_date->format('Ymd');

        $isNavidad = optional($lottery->lotteryType)->identificador === 'N'
            || str_contains(mb_strtolower((string) $lottery->description), 'navidad')
            || str_contains(mb_strtolower((string) $lottery->name), '102/');

        $pedreasCount = is_array(optional($lottery->result)->pedreas) ? count($lottery->result->pedreas) : 0;
        $tablasAlambresUrl = null;
        if ($isNavidad) {
            // drawId típico no está en BD; el enlace genérico aún permite elegir el sorteo en SELAE
            $tablasAlambresUrl = 'https://www.loteriasyapuestas.es/es/loteria-nacional/tablas-y-alambres';
        }

        return view('lottery.edit_lottery_results', compact(
            'lottery',
            'apiUrl',
            'isNavidad',
            'pedreasCount',
            'tablasAlambresUrl'
        ));
    }

    /**
     * Guardar resultados editados manualmente
     */
    public function saveResults(Request $request)
    {
        try {
            $request->validate([
                'lottery_id' => 'required|integer|exists:lotteries,id',
                'premio_especial' => 'nullable|string',
                'primer_premio' => 'nullable|string',
                'primer_premio_serie' => 'nullable|string',
                'primer_premio_fraccion' => 'nullable|string',
                'segundo_premio' => 'nullable|string',
                'reintegros' => 'nullable|string',
                'terceros_premios' => 'nullable|string',
                'cuartos_premios' => 'nullable|string',
                'quintos_premios' => 'nullable|string',
                'extracciones_5_cifras' => 'nullable|string',
                'extracciones_4_cifras' => 'nullable|string',
                'extracciones_3_cifras' => 'nullable|string',
                'extracciones_2_cifras' => 'nullable|string',
                'pedrea' => 'nullable|string'
            ]);

            $lottery = Lottery::findOrFail($request->lottery_id);
            
            // Verificar si ya existe un resultado para este sorteo
            $existingResult = LotteryResult::where('lottery_id', $lottery->id)->first();

            $resultData = [
                'lottery_id' => $lottery->id,
                'results_date' => now(),
                'is_published' => true
            ];

            // Procesar premio especial
            if (!empty($request->premio_especial)) {
                $resultData['premio_especial'] = ['numero' => $request->premio_especial];
            }

            // Procesar primer premio
            if (!empty($request->primer_premio)) {
                $primerPremio = ['decimo' => $request->primer_premio];
                if (!empty($request->primer_premio_serie)) {
                    $primerPremio['serie'] = $request->primer_premio_serie;
                }
                if (!empty($request->primer_premio_fraccion)) {
                    $primerPremio['fraccion'] = $request->primer_premio_fraccion;
                }
                $resultData['primer_premio'] = $primerPremio;
            }

            // Procesar segundo premio
            if (!empty($request->segundo_premio)) {
                $resultData['segundo_premio'] = ['decimo' => $request->segundo_premio];
            }

            // Procesar reintegros
            if (!empty($request->reintegros)) {
                $reintegros = explode('-', $request->reintegros);
                $resultData['reintegros'] = array_map(function($numero) {
                    return ['decimo' => trim($numero)];
                }, $reintegros);
            }

            // Procesar terceros premios
            if (!empty($request->terceros_premios)) {
                $terceros = explode('-', $request->terceros_premios);
                $resultData['terceros_premios'] = array_map(function($numero) {
                    return ['decimo' => trim($numero)];
                }, $terceros);
            }

            // Procesar cuartos premios
            if (!empty($request->cuartos_premios)) {
                $cuartos = explode('-', $request->cuartos_premios);
                $resultData['cuartos_premios'] = array_map(function($numero) {
                    return ['decimo' => trim($numero)];
                }, $cuartos);
            }

            // Procesar quintos premios
            if (!empty($request->quintos_premios)) {
                $quintos = explode('-', $request->quintos_premios);
                $resultData['quintos_premios'] = array_map(function($numero) {
                    return ['decimo' => trim($numero)];
                }, $quintos);
            }

            // Procesar extracciones 5 cifras
            if (!empty($request->extracciones_5_cifras)) {
                $extracciones5 = explode('-', $request->extracciones_5_cifras);
                $resultData['extracciones_cinco_cifras'] = array_map(function($numero) {
                    return ['decimo' => trim($numero)];
                }, $extracciones5);
            }

            // Procesar extracciones 4 cifras
            if (!empty($request->extracciones_4_cifras)) {
                $extracciones4 = explode('-', $request->extracciones_4_cifras);
                $resultData['extracciones_cuatro_cifras'] = array_map(function($numero) {
                    return ['decimo' => trim($numero)];
                }, $extracciones4);
            }

            // Procesar extracciones 3 cifras
            if (!empty($request->extracciones_3_cifras)) {
                $extracciones3 = explode('-', $request->extracciones_3_cifras);
                $resultData['extracciones_tres_cifras'] = array_map(function($numero) {
                    return ['decimo' => trim($numero)];
                }, $extracciones3);
            }

            // Procesar extracciones 2 cifras
            if (!empty($request->extracciones_2_cifras)) {
                $extracciones2 = explode('-', $request->extracciones_2_cifras);
                $resultData['extracciones_dos_cifras'] = array_map(function($numero) {
                    return ['decimo' => trim($numero)];
                }, $extracciones2);
            }

            // Pedreas (Navidad): lista separada por guiones en el formulario
            if ($request->filled('pedrea')) {
                $pedreaNums = array_values(array_filter(array_map('trim', explode('-', (string) $request->pedrea))));
                $resultData['pedreas'] = array_map(function ($numero) {
                    return [
                        'decimo' => str_pad((string) $numero, 5, '0', STR_PAD_LEFT),
                        'prize' => 1000,
                        'tipo' => 'pedrea',
                        'categoria' => 'Pedrea',
                    ];
                }, $pedreaNums);
            } elseif ($existingResult && !empty($existingResult->pedreas)) {
                // No borrar pedreas existentes si el campo llega vacío
                $resultData['pedreas'] = $existingResult->pedreas;
            } else {
                $resultData['pedreas'] = [];
            }

            if ($existingResult) {
                // Actualizar resultado existente
                $existingResult->update($resultData);
                $message = 'Resultados actualizados exitosamente';
            } else {
                // Crear nuevo resultado
                LotteryResult::create($resultData);
                $message = 'Resultados guardados exitosamente';
            }

            try {
                app(LotteryScrutinyController::class)->generateDraftScrutiniesForLottery($lottery, auth()->id());
            } catch (\Throwable $e) {
                \Log::warning('Error generando borradores tras saveResults: ' . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'results_date' => now()->format('d/m/Y H:i:s')
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Buscar tipo de sorteo por código simple (J, X, S, N, B, V)
     */
    private function findOrCreateLotteryType($typeIdentifier, $sorteoData)
    {
        // Extraer solo el código simple del identificador completo
        $simpleCode = $sorteoData['tipoSorteo'] ?? 'S';
        
        // Buscar tipo existente por identificador simple
        $existingType = LotteryType::where('identificador', $simpleCode)->first();
        
        if ($existingType) {
            return $existingType;
        }
        
        // Si no existe, crear uno nuevo basado en la configuración
        $lotteryTypes = config('lotteryTypes');
        $typeConfig = null;
        
        // Buscar configuración que coincida con el código
        foreach ($lotteryTypes as $key => $config) {
            if ($config['codigo_sorteo'] == $simpleCode) {
                $typeConfig = $config;
                break;
            }
        }
        
        if (!$typeConfig) {
            // Si no hay configuración, crear un tipo genérico
            $typeConfig = [
                'nombre' => $this->getTypeNameByCode($simpleCode),
                'descripcion' => 'Sorteo generado automáticamente',
                'codigo_sorteo' => $simpleCode
            ];
        }
        
        // Crear el nuevo tipo de sorteo con identificador simple y series válidas para Reservas
        $precioTipo = (float) ($typeConfig['precio_decimo'] ?? $sorteoData['precioDecimo'] ?? 0);
        if ($precioTipo <= 0) {
            $precioTipo = 3.00;
        }

        $newType = LotteryType::create([
            'name' => $typeConfig['nombre'],
            'identificador' => $simpleCode, // Solo el código simple: J, X, S, N, B, V
            'ticket_price' => $precioTipo,
            'series' => (int) ($typeConfig['series'] ?? 100),
            'billetes_serie' => (int) ($typeConfig['billetes_serie'] ?? 100000),
            'prize_categories' => [], // Se calculará dinámicamente
            'is_active' => true
        ]);
        
        return $newType;
    }

    /**
     * Obtener nombre del tipo por código
     */
    private function getTypeNameByCode($code)
    {
        $names = [
            'J' => 'Sorteo de Jueves',
            'X' => 'Sorteo de Sábado', 
            'S' => 'Sorteo Extraordinario',
            'N' => 'Sorteo de Navidad',
            'B' => 'Sorteo del Niño',
            'V' => 'Sorteo de Vacaciones'
        ];
        
        return $names[$code] ?? 'Sorteo ' . $code;
    }
    
    /**
     * Eliminar duplicados de las extracciones de 5 cifras: SELAE envía cada número dos veces
     * (una con el premio acumulado y otra con el premio base).
     */
    private function removeDuplicateExtractions($extractions)
    {
        if (!is_array($extractions) || empty($extractions)) {
            return [];
        }
        
        $unique = [];
        $seen = [];
        
        foreach ($extractions as $extraction) {
            if (isset($extraction['decimo'])) {
                $decimo = $extraction['decimo'];
                if (!in_array($decimo, $seen)) {
                    $unique[] = $extraction;
                    $seen[] = $decimo;
                }
            }
        }
        
        \Log::info("Extracciones filtradas: " . count($extractions) . " -> " . count($unique) . " (eliminados " . (count($extractions) - count($unique)) . " duplicados)");
        
        return $unique;
    }

    /**
     * API: Obtener todos los sorteos con resultados para la app móvil
     */
    public function apiGetAllResults(Request $request)
    {
        $baseUrl = config('services.selae.official_list_base_url')
            ?: env('SELAE_OFFICIAL_LIST_BASE_URL', 'https://www.loteriasyapuestas.es/f/loterias/documentos/Loter%C3%ADa%20Nacional/listas%20de%20premios/SM_LISTAOFICIAL.A');

        $query = Lottery::with(['result', 'lotteryType'])
            ->whereHas('result')
            ->orderBy('draw_date', 'desc')
            ->orderBy('id', 'desc');

        if ($request->filled('months') && is_numeric($request->query('months'))) {
            $months = max(1, min(24, (int) $request->query('months')));
            $query->where('draw_date', '>=', now()->subMonths($months)->startOfDay());
        }

        if ($request->filled('since')) {
            try {
                $since = \Carbon\Carbon::parse((string) $request->query('since'));
                $query->where(function ($q) use ($since) {
                    $q->where('updated_at', '>', $since)
                        ->orWhereHas('result', function ($r) use ($since) {
                            $r->where('updated_at', '>', $since);
                        });
                });
            } catch (\Throwable $e) {
                // Si el formato de since no es válido, devolver listado estándar sin romper.
            }
        }

        $lotteries = $query->get()
            ->map(function ($lottery) use ($baseUrl) {
                $lottery->official_list_base_url = $baseUrl;
                return $lottery;
            });

        return response()->json($lotteries);
    }

    /**
     * @return array{date: string, time: string|null}|null
     */
    private function parseApiDateTime(?string $value): ?array
    {
        if (! $value) {
            return null;
        }

        $value = trim($value);
        $parts = preg_split('/\s+/', $value, 2);
        $date = $parts[0] ?? null;
        if (! $date) {
            return null;
        }

        $time = isset($parts[1]) ? substr($parts[1], 0, 8) : null;

        return [
            'date' => $date,
            'time' => $time,
        ];
    }
} 