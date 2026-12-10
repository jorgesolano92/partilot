<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

use App\Http\Requests\CreateAdmin;
use App\Models\Administration;
use App\Support\ContactEmailRegistry;
use App\Support\FormRedirectNotify;
use App\Rules\ValidCalendarDate;
use App\Support\SecureImageUpload;
use App\Models\User;
use App\Models\Manager;
use App\Mail\AdministrationWelcomeMail;
use App\Models\EmailCommunicationLog;
use App\Services\AdministrationBillingService;
use App\Services\AdministrationContractService;
use App\Services\AuditLogService;
use App\Services\CommunicationEmailService;
use App\Services\AdministrationManagerContactService;

class AdministratorController extends Controller
{
    //

    public function create()
    {
        [$provinces, $provinceCityMap] = $this->getProvinceCityData();
        $cityPostalCodeMap = $this->getCityPostalCodeMap();
        return view('admins.add', compact('provinces', 'provinceCityMap', 'cityPostalCodeMap'));
    }

    public function edit(int|string $id)
    {
        $administration = Administration::with('manager')
            ->forUser(auth()->user())
            ->findOrFail($id);
        [$provinces, $provinceCityMap] = $this->getProvinceCityData();
        $cityPostalCodeMap = $this->getCityPostalCodeMap();
        return view('admins.edit', compact('administration', 'provinces', 'provinceCityMap', 'cityPostalCodeMap'));
    }

    public function update(Request $request, int|string $id)
    {
        $administration = Administration::forUser(auth()->user())->findOrFail($id);

        // Saneamiento IBAN: quitar espacios, prefijo ES duplicado y dejar solo dígitos
        $accountValue = $this->sanitizeIbanAccount($request->account);
        $request->merge(['account' => $accountValue ?? '']);

        // Validar formato básico primero
        $adminNumberRaw = $request->input('admin_number');
        if ($adminNumberRaw !== null && $adminNumberRaw !== '') {
            $request->merge(['admin_number' => preg_replace('/\D/', '', (string) $adminNumberRaw)]);
        } else {
            $request->merge(['admin_number' => null]);
        }

        $request->validate([
            'web' => 'nullable|string|max:255',
            'name' => 'required|string|max:255',
            'receiving' => ['required', 'string', 'regex:/^[0-9]{5}$/'],
            'admin_number' => ['nullable', 'string', 'regex:/^[0-9]{9}$/'],
            'society' => 'required|string|max:255',
            'nif_cif' => ['required', 'string', 'max:255', new \App\Rules\SpanishDocument],
            'province' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'postal_code' => ['required', 'string', 'regex:/^[0-9]{5}$/'],
            'address' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:255',
            'account' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    $digits = preg_replace('/\D/', '', (string) $value);
                    if ($digits !== '' && strlen($digits) !== 22) {
                        $fail('La cuenta bancaria debe estar vacía o tener exactamente 22 dígitos.');
                    }
                },
            ],
            'status' => 'nullable|in:-1,0,1,3',
            'panel_password' => 'nullable|string|min:8|confirmed',
            ...SecureImageUpload::logoRules('image'),
        ], [
            'admin_number.regex' => 'Se requieren exactamente 9 dígitos numéricos (ejemplo: 260000001). No se admiten letras, espacios ni símbolos.',
            'receiving.regex' => 'El número de receptor debe tener exactamente 5 dígitos.',
            'postal_code.regex' => 'El código postal debe tener exactamente 5 dígitos.',
        ]);

        // Validar IBAN completo solo si se proporciona cuenta
        if ($accountValue) {
            $iban = 'ES' . $accountValue;
            $validator = Validator::make(['iban' => $iban], [
                'iban' => [new \App\Rules\SpanishIban],
            ]);

            if ($validator->fails()) {
                return back()->withErrors($validator)->withInput();
            }
        }

        $newEmail = $request->email;
        $panelUser = User::query()
            ->where('panel_account_type', 'administration')
            ->where('panel_account_id', $administration->id)
            ->first();

        if ($panelUser) {
            if (strcasecmp((string) $panelUser->email, (string) $newEmail) !== 0
                && ContactEmailRegistry::isTaken(
                    $newEmail,
                    $panelUser->id,
                    $administration->id,
                    null
                )) {
                return back()->withErrors(['email' => 'Este correo ya está en uso en otra administración, entidad o cuenta de usuario.'])->withInput();
            }
        } elseif (strcasecmp((string) $administration->email, (string) $newEmail) !== 0
            && ContactEmailRegistry::isTaken($newEmail, null, $administration->id, null)) {
            return back()->withErrors(['email' => 'Este correo ya está en uso en otra administración, entidad o cuenta de usuario.'])->withInput();
        }

        $data = [
            'web' => $request->web ?? '',
            'name' => $request->name,
            'receiving' => $request->receiving,
            'admin_number' => $request->admin_number ?? null,
            'society' => $request->society,
            'nif_cif' => $request->nif_cif,
            'province' => $request->province,
            'city' => $request->city,
            'postal_code' => $request->postal_code,
            'address' => $request->address,
            'email' => $newEmail,
            'phone' => $request->phone,
            'account' => $accountValue ? ('ES' . $accountValue) : null,
            'status' => $request->status === '-1' ? null : ($request->status ?? null),
        ];

        if ($request->file('image')) {
            $data['image'] = SecureImageUpload::storeOptimizedLogo($request->file('image'), 'images');
        }

        $previousStatus = $administration->status;
        $previousAccount = $administration->account;
        $administration->update($data);

        if ((int) ($previousStatus ?? -1) !== (int) ($data['status'] ?? -1)
            || (($previousStatus === null) !== (($data['status'] ?? null) === null))) {
            if (! $administration->fresh()->isActive()) {
                app(\App\Services\AdministrationSessionInvalidationService::class)
                    ->invalidateForAdministration($administration);
            }
        }

        app(AuditLogService::class)->logAdministrationFieldChange(
            $administration,
            auth()->user(),
            'account',
            $previousAccount,
            $data['account'] ?? null,
            $request
        );

        $upgradedUsername = null;
        if ($panelUser) {
            $u = [
                'email' => $newEmail,
                'name' => Administration::panelDisplayNameFromParts($data['name'] ?? '', $data['society'] ?? ''),
                'phone' => $request->phone,
                'nif_cif' => $request->nif_cif,
            ];
            if ($request->filled('panel_password')) {
                $u['password'] = $request->panel_password;
            }
            $panelUser->update($u);

            // Si al crear no había Nº Administración (login = solo receptor) y ahora sí, regenerar usuario.
            $administration->refresh();
            $upgradedUsername = $administration->syncPanelLoginUsernameAfterAdminNumber($panelUser->fresh());
        }

        // Contraseña de panel definida: si la administración seguía pendiente, pasar a activa.
        if ($request->filled('panel_password')) {
            $administration->refresh();
            if ($administration->status === null || $administration->status === -1) {
                $administration->update(['status' => 1]);
            }
        }

        $success = 'Administración actualizada correctamente';
        if (! empty($upgradedUsername)) {
            $success .= '. Usuario de acceso al panel actualizado a «'.$upgradedUsername.'» (se completó el Nº Administración).';
        }

        return redirect()->route('administrations.show', $administration->id)
            ->with('success', $success);
    }

    /**
     * Envío manual (superadmin): correo con usuario de panel y enlace mágico para establecer contraseña.
     * Destinatario: correo de la administración (INC-004), no el del gestor personal.
     */
    public function sendPanelAccessEmail(Administration $administration)
    {
        $administration = Administration::forUser(auth()->user())->findOrFail($administration->id);

        $recipientEmail = trim((string) ($administration->email ?? ''));
        if ($recipientEmail === '' || ! filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            return back()->with(
                'error',
                'No se puede enviar el correo de acceso: el correo electrónico de la administración está vacío o no es válido. Actualice el campo en la ficha antes de reintentar.'
            );
        }

        /** @var User $panelUser */
        $panelUser = User::query()
            ->where('panel_account_type', 'administration')
            ->where('panel_account_id', $administration->id)
            ->firstOrFail();

        try {
            $log = app(CommunicationEmailService::class)->sendAndLog(
                recipientEmail: $recipientEmail,
                recipientRole: 'gestor_administracion',
                recipientUser: $panelUser instanceof User ? $panelUser : null,
                messageType: 'administration_welcome',
                templateKey: null,
                mailClass: AdministrationWelcomeMail::class,
                mailPayload: ['administration_id' => $administration->id, 'user_id' => $panelUser->id],
                context: ['administration_id' => $administration->id],
            );
        } catch (\Throwable $e) {
            Log::warning('Fallo enviando acceso panel administración: '.$e->getMessage());

            return back()->with('error', 'No se pudo tramitar el envío del correo. Inténtelo más tarde o revise la configuración de correo.');
        }

        if ($log->status !== EmailCommunicationLog::STATUS_SENT
            && $log->status !== EmailCommunicationLog::STATUS_RE_SENT) {
            return back()->with(
                'error',
                'No se pudo entregar el correo a '.$recipientEmail.'. '
                .($log->error_message ?: 'Revise la configuración SMTP o el buzón de destino e inténtelo de nuevo.')
            );
        }

        return back()->with('success', 'Se ha enviado el correo con el usuario de acceso y el enlace para establecer la contraseña a '.$recipientEmail.'.');
    }

    /**
     * Reenvío manual del contrato SaaS (superadmin).
     */
    public function sendContract(Administration $administration)
    {
        $administration = Administration::forUser(auth()->user())->findOrFail($administration->id);

        try {
            app(AdministrationContractService::class)->sendContractInvitation($administration, (int) auth()->id());
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Se ha enviado el correo con el enlace para firmar el contrato SaaS.');
    }

    public function editApi(int|string $id)
    {
        $administration = Administration::forUser(auth()->user())->findOrFail($id);
        $partilotDefaultAvailable = app(\App\Services\PrepagoCodigosService::class)->partilotConfigIsComplete();

        return view('admins.edit_api', compact('administration', 'partilotDefaultAvailable'));
    }

    public function updateApi(Request $request, int|string $id)
    {
        $administration = Administration::forUser(auth()->user())->findOrFail($id);

        $validated = $request->validate([
            'prepago_integration_name' => 'nullable|string|max:255',
            'prepago_api_url' => 'nullable|string|max:500|url',
            'prepago_auth_method' => 'nullable|in:apikey',
            'prepago_api_prefix' => 'nullable|string|max:32',
            'prepago_api_key' => 'nullable|string|max:255',
            'prepago_use_partilot_default' => 'nullable|boolean',
            'prepago_integration_enabled' => 'nullable|boolean',
        ]);

        $data = [
            'prepago_integration_name' => $validated['prepago_integration_name'] ?? null,
            'prepago_api_url' => $validated['prepago_api_url'] ?? null,
            'prepago_auth_method' => $validated['prepago_auth_method'] ?? 'apikey',
            'prepago_api_prefix' => $validated['prepago_api_prefix'] ?? null,
            'prepago_use_partilot_default' => $request->boolean('prepago_use_partilot_default'),
            'prepago_integration_enabled' => $request->boolean('prepago_integration_enabled'),
        ];

        if ($request->filled('prepago_api_key')) {
            $data['prepago_api_key'] = $request->input('prepago_api_key');
        }

        $administration->update($data);

        return redirect()
            ->route('administrations.show', $administration->id)
            ->with('success', 'Configuración API de códigos de recarga actualizada correctamente.')
            ->withFragment('configuracion_api');
    }

    public function store_information(CreateAdmin $request)
    {
        // Saneamiento IBAN: quitar espacios, prefijo ES duplicado y dejar solo dígitos
        $accountValue = $this->sanitizeIbanAccount($request->account);

        $data = [
            'web' => isset($request->web) ? $request->validated()['web'] : '',
            'name' => $request->validated()['name'],
            'receiving' => $request->validated()['receiving'],
            'admin_number' => $request->validated()['admin_number'] ?? null,
            'society' => $request->validated()['society'],
            'nif_cif' => $request->validated()['nif_cif'],
            'province' => $request->validated()['province'],
            'city' => $request->validated()['city'],
            'postal_code' => $request->validated()['postal_code'],
            'address' => $request->validated()['address'],
            'email' => $request->validated()['email'],
            'phone' => $request->validated()['phone'],
            'account' => $accountValue ? ('ES' . $accountValue) : null,
        ];
        if ($request->file('image')) {
            $data['image'] = SecureImageUpload::storeOptimizedLogo($request->file('image'), 'images');
        }

        $request->session()->put('administration', $data);

        return redirect()->route('administrations.add-manager');
    }

    public function store(Request $request)
    {
        if ($request->filled('web')) {
            $administrationSession = $request->session()->get('administration', []);
            $administrationSession['web'] = $request->input('web');
            $request->session()->put('administration', $administrationSession);
        }

        $administrationData = $request->session()->get('administration');
        if (! $administrationData || empty($administrationData['email'])) {
            return redirect()->route('administrations.create')
                ->with('error', 'Sesión expirada. Vuelva a introducir los datos de la administración.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'last_name2' => 'nullable|string|max:255',
            'nif_cif' => ['required', 'string', 'max:20', new \App\Rules\SpanishDocument],
            'birthday' => ValidCalendarDate::birthday(false),
            'phone' => 'nullable|string|max:20',
            'email' => 'required|email|max:255',
            'comment' => 'nullable|string|max:2000',
        ]);

        $panelEmail = trim((string) $administrationData['email']);
        $managerContactEmail = trim((string) $request->input('email'));

        if (ContactEmailRegistry::isTaken($panelEmail)) {
            return back()->withErrors([
                'email' => 'El correo de acceso al panel ya está en uso en otra administración, entidad o cuenta de usuario. Use otro correo en el paso anterior.',
            ])->withInput();
        }

        $contactService = app(AdministrationManagerContactService::class);
        $contactError = $contactService->contactEmailValidationError(
            $managerContactEmail,
            new Administration(['email' => $panelEmail])
        );
        if ($contactError) {
            return back()->withErrors(['email' => $contactError])->withInput();
        }

        $administrationData['status'] = null;

        try {
            $newAdministration = DB::transaction(function () use (
                $administrationData,
                $panelEmail,
                $managerContactEmail,
                $request,
                $contactService
            ) {
                $newAdministration = Administration::create($administrationData);

                $panelLoginBase = Administration::panelLoginUsernameFromParts(
                    $newAdministration->receiving,
                    $newAdministration->admin_number
                );
                $panelLoginUsername = Administration::ensureUniquePanelLoginUsername($panelLoginBase, null);

                $panelUser = User::create([
                    'name' => Administration::panelDisplayNameFromParts($administrationData['name'] ?? '', $administrationData['society'] ?? ''),
                    'email' => $panelEmail,
                    'password' => Str::password(32),
                    'role' => User::ROLE_ADMINISTRATION,
                    'panel_account_type' => 'administration',
                    'panel_account_id' => $newAdministration->id,
                    'panel_login_username' => $panelLoginUsername,
                    'status' => true,
                    'phone' => $administrationData['phone'] ?? null,
                    'nif_cif' => $administrationData['nif_cif'] ?? null,
                ]);

                Manager::firstOrCreate([
                    'user_id' => $panelUser->id,
                    'administration_id' => $newAdministration->id,
                    'entity_id' => null,
                ], [
                    'is_primary' => false,
                    'permission_sellers' => true,
                    'permission_design' => true,
                    'permission_statistics' => true,
                    'permission_payments' => true,
                    'status' => 1,
                ]);

                $contactService->persistPrimaryContact($newAdministration, [
                    'name' => $request->input('name'),
                    'last_name' => $request->input('last_name'),
                    'last_name2' => $request->input('last_name2'),
                    'email' => $managerContactEmail,
                    'nif_cif' => $request->input('nif_cif') ?: null,
                    'birthday' => $request->input('birthday') ?: null,
                    'phone' => $request->input('phone') ?: null,
                    'comment' => $request->input('comment') ?: null,
                ]);

                return $newAdministration;
            });
        } catch (\Throwable $e) {
            Log::error('Error creando administración: '.$e->getMessage(), ['exception' => $e]);

            return back()->with('error', 'No se pudo crear la administración. Inténtelo de nuevo.')->withInput();
        }

        $request->session()->forget(['administration', 'manager']);

        $contractSent = app(AdministrationContractService::class)->initializeForNewAdministration($newAdministration->fresh(['manager']));

        if (! $contractSent) {
            return redirect()->route('administrations.show', $newAdministration->id)->with(
                'warning',
                'Administración creada, pero no se pudo enviar el correo con el contrato SaaS. Revise el email de contacto y use «Enviar contrato» en esta ficha para reenviarlo.'
            );
        }

        return redirect('administrations')->with(
            'success',
            'Administración creada correctamente. Se ha enviado el contrato SaaS al correo de contacto. Envíe el correo de acceso al panel desde la ficha cuando corresponda.'
        )->with('administration_created_modal', [
            'administration_name' => $newAdministration->name,
            'email' => $newAdministration->email ?: ($newAdministration->manager?->email ?? '—'),
        ]);
    }

    /**
     * Asignar gestor principal cuando ya no existe (p. ej. usuario eliminado).
     */
    public function assignPrimaryManager(Request $request, int|string $id)
    {
        $administration = Administration::forUser(auth()->user())->findOrFail($id);

        $existingPrimary = Manager::query()
            ->where('administration_id', $administration->id)
            ->where('is_primary', true)
            ->first();

        if ($existingPrimary && $existingPrimary->hasContactData()) {
            return redirect()->route('administrations.edit-manager', $administration->id)
                ->with('info', 'Esta administración ya tiene un gestor principal asignado.');
        }

        if ($existingPrimary) {
            $existingPrimary->delete();
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'last_name2' => 'nullable|string|max:255',
            'nif_cif' => [
                'nullable',
                'string',
                'max:20',
                new \App\Rules\SpanishDocument,
                new \App\Rules\ManagerContactNif((int) $administration->id, null, null, $existingPrimary?->id),
            ],
            'birthday' => ValidCalendarDate::birthday(false),
            'phone' => 'nullable|string|max:20',
            'email' => 'required|email|max:255',
            'comment' => 'nullable|string|max:10000',
        ]);

        $panelEmail = trim((string) $administration->email);
        $managerEmail = trim((string) $request->input('email'));

        $contactService = app(AdministrationManagerContactService::class);
        $contactError = $contactService->contactEmailValidationError($managerEmail, $administration);
        if ($contactError) {
            return FormRedirectNotify::withErrors(
                redirect()->route('administrations.edit-manager', $administration->id),
                ['email' => $contactError]
            );
        }

        $contactService->persistPrimaryContact($administration, [
            'name' => $request->input('name'),
            'last_name' => $request->input('last_name'),
            'last_name2' => $request->input('last_name2'),
            'email' => $managerEmail,
            'nif_cif' => $request->input('nif_cif') ?: null,
            'birthday' => $request->input('birthday') ?: null,
            'phone' => $request->input('phone') ?: null,
            'comment' => $request->input('comment') ?: null,
        ]);

        return redirect()->route('administrations.edit-manager', $administration->id)
            ->with('success', 'Gestor principal registrado correctamente.');
    }

    private function sanitizeIbanAccount(mixed $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $raw = preg_replace('/\s+/', '', trim($value));
        $raw = preg_replace('/^ES/i', '', $raw); // quitar prefijo ES si el usuario lo pegó
        $digits = preg_replace('/\D/', '', $raw);

        return $digits !== '' ? $digits : null;
    }

    private function getCityPostalCodeMap(): array
    {
        try {
            return Cache::rememberForever('es_city_postal_codes_map', function () {
                $path = 'catalogs/es_city_postal_codes.json';
                if (! Storage::disk('local')->exists($path)) {
                    return [];
                }
                $decoded = json_decode((string) Storage::disk('local')->get($path), true);
                return is_array($decoded) ? $decoded : [];
            });
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function getProvinceCityData(): array
    {
        try {
            return Cache::rememberForever('es_official_province_city_catalog', function () {
                $cachePath = 'catalogs/es_province_city_catalog.json';
                if (Storage::disk('local')->exists($cachePath)) {
                    $stored = json_decode((string) Storage::disk('local')->get($cachePath), true);
                    if (is_array($stored)
                        && isset($stored['provinces'], $stored['provinceCityMap'])
                        && is_array($stored['provinces'])
                        && is_array($stored['provinceCityMap'])) {
                        return [$stored['provinces'], $stored['provinceCityMap']];
                    }
                }

                $provincesUrl = 'https://raw.githubusercontent.com/codeforspain/ds-organizacion-administrativa/master/data/provincias.json';
                $citiesUrl = 'https://raw.githubusercontent.com/codeforspain/ds-organizacion-administrativa/master/data/municipios.json';

                $provincesResponse = Http::timeout(20)->get($provincesUrl);
                $citiesResponse = Http::timeout(25)->get($citiesUrl);
                if (!$provincesResponse->ok() || !$citiesResponse->ok()) {
                    throw new \RuntimeException('No se pudo descargar catálogo de provincias/municipios.');
                }

                $provincesData = $provincesResponse->json();
                $citiesData = $citiesResponse->json();
                if (!is_array($provincesData) || !is_array($citiesData)) {
                    throw new \RuntimeException('Catálogo de provincias/municipios inválido.');
                }

                $provinceNamesById = [];
                foreach ($provincesData as $p) {
                    $pid = trim((string) ($p['provincia_id'] ?? ''));
                    $name = trim((string) ($p['nombre'] ?? ''));
                    if ($pid !== '' && $name !== '') {
                        $provinceNamesById[$pid] = $name;
                    }
                }

                $provinceCityMap = [];
                foreach ($citiesData as $city) {
                    $provinceId = trim((string) ($city['provincia_id'] ?? ''));
                    $cityName = trim((string) ($city['nombre'] ?? ''));
                    if ($provinceId === '' || $cityName === '' || !isset($provinceNamesById[$provinceId])) {
                        continue;
                    }
                    $provinceName = $provinceNamesById[$provinceId];
                    $provinceCityMap[$provinceName] ??= [];
                    $provinceCityMap[$provinceName][$cityName] = true;
                }

                ksort($provinceCityMap, SORT_NATURAL | SORT_FLAG_CASE);
                foreach ($provinceCityMap as $province => $citiesSet) {
                    $cities = array_keys($citiesSet);
                    sort($cities, SORT_NATURAL | SORT_FLAG_CASE);
                    $provinceCityMap[$province] = $cities;
                }

                $provinces = array_keys($provinceCityMap);
                Storage::disk('local')->put($cachePath, json_encode([
                    'provinces' => $provinces,
                    'provinceCityMap' => $provinceCityMap,
                ], JSON_UNESCAPED_UNICODE));
                return [$provinces, $provinceCityMap];
            });
        } catch (\Throwable $e) {
            Log::warning('No se pudo cargar catálogo oficial provincias/localidades, usando fallback local.', [
                'error' => $e->getMessage(),
            ]);

            $administrationData = Administration::query()
                ->select('province', 'city')
                ->whereNotNull('province')
                ->where('province', '!=', '')
                ->whereNotNull('city')
                ->where('city', '!=', '')
                ->get();
            $entityData = \App\Models\Entity::query()
                ->select('province', 'city')
                ->whereNotNull('province')
                ->where('province', '!=', '')
                ->whereNotNull('city')
                ->where('city', '!=', '')
                ->get();
            $rows = $administrationData->concat($entityData);
            $provinceCityMap = [];
            foreach ($rows as $row) {
                $province = trim((string) $row->province);
                $city = trim((string) $row->city);
                if ($province === '' || $city === '') {
                    continue;
                }
                $provinceCityMap[$province] ??= [];
                $provinceCityMap[$province][$city] = true;
            }
            ksort($provinceCityMap);
            foreach ($provinceCityMap as $province => $citiesSet) {
                $cities = array_keys($citiesSet);
                sort($cities, SORT_NATURAL | SORT_FLAG_CASE);
                $provinceCityMap[$province] = $cities;
            }
            return [array_keys($provinceCityMap), $provinceCityMap];
        }
    }

    /**
     * Cambiar estado (Pendiente/Activo/Bloqueado/Inactivo) de la administración vía AJAX.
     */
    public function toggleStatus(Request $request, Administration $administration)
    {
        $administration = Administration::forUser(auth()->user())->findOrFail($administration->id);

        $currentStatus = $administration->status;

        // Ciclo: Pendiente -> Activo -> Bloqueado -> Inactivo -> Activo (INC-006).
        $newStatus = match ($currentStatus) {
            null, -1 => Administration::STATUS_ACTIVE,
            Administration::STATUS_ACTIVE => Administration::STATUS_BLOCKED,
            Administration::STATUS_BLOCKED => Administration::STATUS_INACTIVE,
            Administration::STATUS_INACTIVE => Administration::STATUS_ACTIVE,
            default => Administration::STATUS_ACTIVE,
        };

        $administration->update(['status' => $newStatus]);

        $fresh = $administration->fresh();
        if (! $fresh->isActive()) {
            $this->invalidatePanelSessionsForAdministration($fresh);
        }

        return response()->json([
            'success' => true,
            'status' => $fresh->status,
            'status_text' => $fresh->status_text,
            'status_class' => $fresh->status_class,
        ]);
    }

    /**
     * Verificar si el email ya está en uso en administraciones (para validación AJAX)
     */
    public function checkEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'exclude_id' => 'nullable|integer',
        ]);

        $excludeAdminId = $request->exclude_id ? (int) $request->exclude_id : null;
        $panelUserId = null;
        if ($excludeAdminId) {
            $panelUserId = User::query()
                ->where('panel_account_type', 'administration')
                ->where('panel_account_id', $excludeAdminId)
                ->value('id');
        }

        $exists = ContactEmailRegistry::isTaken(
            $request->email,
            $panelUserId ? (int) $panelUserId : null,
            $excludeAdminId,
            null
        );

        return response()->json([
            'exists' => $exists,
            'message' => $exists ? 'Este correo ya está en uso por otra administración, entidad o usuario' : null,
        ]);
    }

    public function updateBillingPayment(Request $request, Administration $administration)
    {
        $administration = Administration::forUser(auth()->user())->findOrFail($administration->id);

        $data = $request->validate([
            'billing_payment_mode' => 'required|in:card,remittance',
            'billing_remittance_frequency' => 'nullable|required_if:billing_payment_mode,remittance|in:monthly,biweekly',
        ]);

        if ($data['billing_payment_mode'] === AdministrationBillingService::MODE_REMITTANCE
            && ! app(AdministrationBillingService::class)->hasValidBillingIban($administration)) {
            return back()->with('error', 'Para activar remesa debe configurar un IBAN válido en los datos legales de la administración.');
        }

        $administration->forceFill([
            'billing_payment_mode' => $data['billing_payment_mode'],
            'billing_remittance_frequency' => $data['billing_payment_mode'] === AdministrationBillingService::MODE_REMITTANCE
                ? ($data['billing_remittance_frequency'] ?? AdministrationBillingService::FREQUENCY_MONTHLY)
                : null,
        ])->save();

        return back()->with('success', 'Modalidad de cobro de la administración actualizada.');
    }


    /**
     * INC-006: invalidar sesiones del panel cuando cambia el estado de la administración.
     */
    private function invalidatePanelSessionsForAdministration(Administration $administration): void
    {
        app(\App\Services\AdministrationSessionInvalidationService::class)
            ->invalidateForAdministration($administration);
    }
}
