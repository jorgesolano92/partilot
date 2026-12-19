<?php

namespace App\Http\Controllers;

use App\Mail\EntityManagerInvitationMail;
use App\Mail\EntityManagerPreregisterInviteMail;
use App\Models\Administration;
use App\Models\Entity;
use App\Models\Manager;
use App\Models\PendingEntityManagerInvitation;
use App\Models\User;
use App\Rules\ValidCalendarDate;
use App\Services\AuditLogService;
use App\Services\CommunicationEmailService;
use App\Services\EntityContractService;
use App\Services\EntityPanelAccessService;
use App\Services\ManagerAccountService;
use App\Services\ProvisionalPasswordService;
use App\Services\RoleLegalAcceptanceService;
use App\Support\ContactEmailRegistry;
use App\Support\PanelSelectionResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EntityController extends Controller
{
    use \App\Http\Controllers\Concerns\AutoSelectsPanelScope;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $user = auth()->user();

        $filterAdministration = \App\Support\AdministrationListFilter::resolve($request, $user);

        $query = Entity::with(['administration', 'manager.user'])
            ->forUser($user);

        if ($filterAdministration) {
            $query->where('administration_id', $filterAdministration->id);
        }

        // Los gestores de entidad (sin cuenta panel) solo ven entidades activas en el listado.
        if ($user && $user->isEntityManagerWithoutPanelAccount()) {
            $query->where('status', 1);
        }

        $entities = $query
            ->orderBy('created_at', 'desc')
            ->get();

        $hideAdministrationColumn = $user && (
            $user->isEntityPanelReadOnly()
            || ($user->isEntity() && ! $user->isSuperAdmin() && ! $user->isAdministration())
            || ($user->isAdministration() && ! $user->isSuperAdmin())
        );
        $canAddEntity = $user && ($user->isSuperAdmin() || $user->isAdministration());

        return view('entities.index', compact('entities', 'hideAdministrationColumn', 'canAddEntity', 'filterAdministration'));
    }

    /**
     * Show the form for creating a new resource - Paso 1: Seleccionar administración
     * Solo se limpia el borrador de entidad al empezar de cero (?reset=1), no en redirecciones intermedias.
     */
    public function create(Request $request)
    {
        if ($request->boolean('reset')) {
            $this->forgetWizardSession($request);
        }

        if ($redirect = $this->redirectIfImplicitAdministration($request, 'entities.add-information')) {
            return $redirect;
        }

        $administrations = Administration::forUser(auth()->user())->get();

        return view('entities.add', compact('administrations'));
    }

    /**
     * Store administration selection and show entity information form - Paso 2: Datos de la entidad
     */
    public function store_administration(Request $request)
    {
        $request->validate([
            'administration_id' => 'required|integer|exists:administrations,id',
        ]);

        $administration = Administration::with('manager.user')
            ->forUser(auth()->user())
            ->findOrFail($request->administration_id);
        $this->putSelectedAdministrationInSession($request, $administration);

        return redirect()->route('entities.add-information');
    }

    /**
     * Show entity information form - Paso 2: Datos de la entidad
     */
    public function create_information()
    {
        $administration = $this->resolveWizardAdministration();

        if (! $administration) {
            return redirect()->route('entities.create')
                ->with('error', 'Sesión expirada. Por favor, seleccione una administración.');
        }

        [$provinces, $provinceCityMap] = $this->getProvinceCityData();
        $cityPostalCodeMap = $this->getCityPostalCodeMap();

        return view('entities.add_information', compact('provinces', 'provinceCityMap', 'cityPostalCodeMap'));
    }

    /**
     * Store entity information and show manager form - Paso 3: Datos del gestor
     */
    public function store_information(Request $request)
    {
        $clientType = $request->input('client_type', \App\Models\Entity::CLIENT_TYPE_LEGAL_ENTITY);
        $isNatural = $clientType === \App\Models\Entity::CLIENT_TYPE_NATURAL_ORGANIZER;

        $rules = [
            'client_type' => 'required|in:legal_entity,natural_organizer',
            'name' => 'required|string|max:255',
            'province' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'postal_code' => 'required|string|max:10',
            'address' => 'required|string|max:500',
            'phone' => 'required|string|max:20',
            'email' => 'required|email|max:255',
            'comments' => 'nullable|string|max:1000',
            'is_non_profit' => 'nullable|boolean',
            'entity_pays_management_fee' => 'nullable|boolean',
            'entity_pays_print_fee' => 'nullable|boolean',
            ...\App\Support\SecureImageUpload::logoRules('image'),
            'remove_image' => 'nullable|in:0,1',
            'signer_name' => 'required|string|max:255',
            'signer_last_name' => 'required|string|max:255',
            'signer_last_name2' => 'nullable|string|max:255',
            'signer_nif' => ['required', 'string', 'max:20', new \App\Rules\SpanishDocument],
            'signer_email' => 'required|email|max:255',
            'signer_birthday' => ValidCalendarDate::birthday(true, 18),
            'signer_is_primary_manager' => 'nullable|boolean',
        ];

        if ($isNatural) {
            $rules['nif_cif'] = 'nullable|string|max:20';
        } else {
            $wizardEntity = $this->resolveWizardEntity($request);
            $rules['nif_cif'] = [
                'required', 'string', 'max:20',
                new \App\Rules\EntityDocument,
                new \App\Rules\UniqueEntityDocument($wizardEntity?->id),
            ];
        }

        $validated = $request->validate($rules, [
            'client_type.required' => 'Seleccione el tipo de cliente.',
            'name.required' => $isNatural
                ? 'Indique el nombre del grupo u organizador.'
                : 'Indique el nombre comercial de la entidad.',
            'province.required' => 'Seleccione una provincia.',
            'city.required' => 'Seleccione una localidad.',
            'postal_code.required' => 'Indique el código postal.',
            'address.required' => 'Indique la dirección.',
            'nif_cif.required' => 'Indique el NIF/CIF.',
            'phone.required' => 'Indique un teléfono de contacto.',
            'email.required' => 'Indique el email de acceso al panel.',
            'email.email' => 'El email de acceso al panel no es válido.',
            'signer_name.required' => 'Indique el nombre del firmante autorizado.',
            'signer_last_name.required' => 'Indique el primer apellido del firmante autorizado.',
            'signer_nif.required' => 'Indique el DNI/NIE del firmante autorizado.',
            'signer_email.required' => 'Indique el email del firmante autorizado para enviar el contrato.',
            'signer_email.email' => 'El email del firmante autorizado no es válido.',
        ]);

        $validated['comments'] = \App\Support\HtmlText::sanitizePlainText($validated['comments'] ?? null);
        $validated['is_non_profit'] = $request->boolean('is_non_profit');
        $validated['entity_pays_management_fee'] = $request->boolean('entity_pays_management_fee');
        $validated['entity_pays_print_fee'] = $request->boolean('entity_pays_print_fee');
        $validated['signer_is_primary_manager'] = $isNatural ? true : $request->boolean('signer_is_primary_manager');
        $validated['signer_birthday'] = $validated['signer_birthday'] ?? null;

        if ($isNatural) {
            $validated['nif_cif'] = null;
        }

        // Manejo de imagen: nueva subida o marcar para quitar
        if ($request->boolean('remove_image')) {
            $validated['image'] = null;
        } elseif ($request->hasFile('image')) {
            $validated['image'] = \App\Support\SecureImageUpload::storeOptimizedLogo($request->file('image'), 'uploads');
        } else {
            // Mantener imagen previa de la sesión si no se sube ni se elimina
            $validated['image'] = session('entity_information.image');
        }
        unset($validated['remove_image']);

        // INC-011: el correo de contacto puede coincidir con firmante/usuario ordinario;
        // solo se bloquea si ya es acceso de panel de otra administración o entidad.
        if (ContactEmailRegistry::isPanelAuthTaken($validated['email'])) {
            return back()->withErrors([
                'email' => 'Este correo ya está en uso como acceso al panel de otra administración o entidad.',
            ])->withInput();
        }

        $administration = $this->resolveWizardAdministration();
        if (! $administration) {
            return redirect()->route('entities.create', ['reset' => 1])
                ->with('error', 'Sesión expirada. Por favor, seleccione una administración.');
        }

        // INC-014: persistir la entidad antes del paso de invitación del gestor.
        try {
            $entity = DB::transaction(function () use ($request, $administration, $validated) {
                $existing = $this->resolveWizardEntity($request);

                if ($existing) {
                    $entity = app(EntityPanelAccessService::class)
                        ->updateWizardEntity($existing, $administration, $validated);
                    if (! $entity->contract_reference) {
                        $entity = app(EntityContractService::class)->initializeForNewEntity($entity);
                    }

                    return $entity;
                }

                $entity = app(EntityPanelAccessService::class)
                    ->createEntityWithPanelAccess($administration, $validated);

                return app(EntityContractService::class)->initializeForNewEntity($entity);
            });
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['email' => $e->getMessage()])->withInput();
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        $validated['id'] = $entity->id;
        $request->session()->put('entity_information', $validated);
        $request->session()->put('wizard_entity_id', $entity->id);
        $request->session()->save();

        return redirect()->route('entities.add-manager');
    }

    /**
     * Show manager form - Paso 3: Datos del gestor (Invitar o Registrar)
     */
    public function create_manager()
    {
        $administration = $this->resolveWizardAdministration();
        $entityInformation = session('entity_information');

        if (! $administration) {
            return redirect()->route('entities.create', ['reset' => 1])
                ->with('error', 'Sesión expirada. Por favor, seleccione una administración.');
        }

        // Si faltan datos de entidad, volver al paso 2 SIN pasar por create() (que antes borraba el borrador).
        if (! is_array($entityInformation) || $entityInformation === []) {
            return redirect()->route('entities.add-information')
                ->with('error', 'No se encontraron los datos de la entidad. Vuelva a completarlos.');
        }

        $shouldPrefillFromSigner = (bool) ($entityInformation['signer_is_primary_manager'] ?? false)
            || (($entityInformation['client_type'] ?? '') === Entity::CLIENT_TYPE_NATURAL_ORGANIZER);

        if ($shouldPrefillFromSigner) {
            // Siempre datos de la persona firmante/organizadora — nunca nombre/teléfono del grupo (viaje, peña…).
            $signerEmail = trim((string) ($entityInformation['signer_email'] ?? ''));

            session()->put('entity_manager', [
                'manager_name' => (string) ($entityInformation['signer_name'] ?? ''),
                'manager_last_name' => (string) ($entityInformation['signer_last_name'] ?? ''),
                'manager_last_name2' => (string) ($entityInformation['signer_last_name2'] ?? ''),
                'manager_nif_cif' => (string) ($entityInformation['signer_nif'] ?? ''),
                'manager_birthday' => (string) ($entityInformation['signer_birthday'] ?? ''),
                'manager_email' => $signerEmail !== ''
                    ? $signerEmail
                    : (string) session('entity_manager.manager_email', ''),
                // No hay teléfono del firmante en el paso 2: no copiar el del grupo/entidad.
                'manager_phone' => (string) session('entity_manager.manager_phone', ''),
                'prefilled_from_signer' => true,
            ]);
        } elseif (! session()->has('entity_manager')) {
            session()->put('entity_manager', [
                'manager_name' => '',
                'manager_last_name' => '',
                'manager_last_name2' => '',
                'manager_nif_cif' => '',
                'manager_birthday' => '',
                'manager_email' => '',
                'manager_phone' => '',
                'prefilled_from_signer' => false,
            ]);
        }

        return view('entities.add_manager');
    }

    /**
     * Guardar borrador del formulario de gestor externo en sesión y volver a la elección Invitar/Registrar
     */
    public function save_manager_draft(Request $request)
    {
        $request->session()->put('entity_manager', [
            'manager_name' => $request->input('manager_name', ''),
            'manager_last_name' => $request->input('manager_last_name', ''),
            'manager_last_name2' => $request->input('manager_last_name2', ''),
            'manager_nif_cif' => $request->input('manager_nif_cif', ''),
            'manager_birthday' => $request->input('manager_birthday', ''),
            'manager_email' => $request->input('manager_email', ''),
            'manager_phone' => $request->input('manager_phone', ''),
        ]);

        return redirect()->route('entities.add-manager');
    }

    /**
     * Store manager information and create the complete entity - Paso final
     */
    public function store_manager(Request $request)
    {
        $request->validate([
            'manager_name' => 'required|string|max:255',
            'manager_last_name' => 'required|string|max:255',
            'manager_last_name2' => 'nullable|string|max:255',
            'manager_nif_cif' => ['required', 'string', 'max:20', new \App\Rules\SpanishDocument],
            'manager_birthday' => ValidCalendarDate::birthday(),
            'manager_email' => 'required|email|max:255',
            'manager_phone' => 'nullable|string|max:20',
        ]);

        $administration = $request->session()->get('selected_administration');
        $entityInformation = $request->session()->get('entity_information');

        if (! $administration || ! auth()->user()->canAccessAdministration($administration->id) || ! $entityInformation) {
            return redirect()->route('entities.create')
                ->with('error', 'Sesión expirada o permisos insuficientes. Por favor, vuelva a empezar.');
        }

        $email = $entityInformation['email'] ?? null;
        if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->route('entities.add-information')
                ->with('error', 'La entidad debe tener un email de contacto válido para el acceso al panel.');
        }

        try {
            $entity = $this->resolveOrCreateWizardEntity($request, $administration, $entityInformation);
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('entities.add-information')->with('error', $e->getMessage());
        } catch (\RuntimeException $e) {
            return redirect()->route('entities.add-information')->with('error', $e->getMessage());
        }

        $managerUser = User::where('email', $request->input('manager_email'))->first();
        $managerUserWasNew = false;
        if ($managerUser && $managerUser->isRestrictedPanelAccountForEntityManager((int) $entity->id)) {
            return back()->withErrors([
                'manager_email' => 'Ese email corresponde a una cuenta de acceso al panel de una sociedad u otra organización. Use el email personal de la persona física para el gestor.',
            ])->withInput();
        }

        if ($duplicateNifUser = User::findDuplicatePersonByNif($request->input('manager_nif_cif'), $managerUser?->id)) {
            return back()->withErrors([
                'manager_nif_cif' => 'Este NIF/CIF ya pertenece a otro usuario registrado (email: '.$duplicateNifUser->email.'). Una misma persona no puede tener dos usuarios distintos; use su email existente o revise el documento.',
            ])->withInput();
        }

        if (! $managerUser) {
            $managerUserWasNew = true;
            $managerPlainPassword = app(ProvisionalPasswordService::class)->generate();
            $managerUser = User::create([
                'name' => $request->input('manager_name'),
                'last_name' => $request->input('manager_last_name'),
                'last_name2' => $request->input('manager_last_name2'),
                'email' => $request->input('manager_email'),
                'password' => $managerPlainPassword,
                'must_change_password' => true,
                'role' => User::ROLE_ENTITY,
                'status' => true,
                'phone' => $request->input('manager_phone') ?: null,
                'nif_cif' => $request->input('manager_nif_cif') ?: null,
                'birthday' => $request->input('manager_birthday') ?: null,
            ]);
        } else {
            // Si el email coincide con la cuenta panel (nombre = grupo/viaje), hay que
            // sobrescribir con los datos personales del formulario (firmante/organizador).
            $managerUser->update([
                'name' => $request->input('manager_name'),
                'last_name' => $request->input('manager_last_name'),
                'last_name2' => $request->input('manager_last_name2') ?: null,
                'phone' => $request->input('manager_phone') ?: null,
                'nif_cif' => $request->input('manager_nif_cif') ?: null,
                'birthday' => $request->input('manager_birthday') ?: null,
                'role' => User::ROLE_ENTITY,
            ]);
        }

        Manager::where('entity_id', $entity->id)
            ->where('is_primary', true)
            ->where('user_id', '!=', $managerUser->id)
            ->update(['is_primary' => false]);

        $primaryManager = Manager::updateOrCreate(
            [
                'user_id' => $managerUser->id,
                'entity_id' => $entity->id,
            ],
            [
                'is_primary' => true,
                'permission_sellers' => true,
                'permission_design' => true,
                'permission_statistics' => true,
                'permission_payments' => true,
                'confirmation_token' => Str::random(64),
                'confirmation_sent_at' => null,
                'requires_password_setup' => false,
                'user_created_for_invitation' => $managerUserWasNew,
                'status' => null,
            ]
        );

        if ($managerUser->role !== User::ROLE_ENTITY) {
            $managerUser->update(['role' => User::ROLE_ENTITY]);
        }

        $panelAccess = app(EntityPanelAccessService::class);
        if ($managerUser->isPanelAccount()) {
            $panelAccess->releasePanelAccountIfPrimaryManager($entity, $managerUser);
        }
        // Organizador natural: el responsable debe quedar con el nombre del firmante, nunca el del grupo.
        if (($entityInformation['client_type'] ?? $entity->client_type) === Entity::CLIENT_TYPE_NATURAL_ORGANIZER) {
            $panelAccess->repairNaturalOrganizerPrimaryFromSigner($entity->fresh(), $managerUser->fresh());
        }

        $this->forgetWizardSession($request);

        if (session('entity_contract_mail_sent') === false) {
            return redirect()->route('entities.show', $entity->id)
                ->with(
                    'error',
                    'Entidad creada, pero no se pudo enviar el email de firma del contrato (fallo SMTP). Usa «Reenviar email de firma» en esta ficha. Con MAIL_DEBUG_MODE el correo debería llegar a '.config('mail.debug_to').'.'
                );
        }

        return redirect()->route('entities.index')
            ->with(
                'success',
                'Entidad creada. Se ha enviado el contrato marco al email del firmante autorizado. Cuando firme, se notificará al gestor responsable; el acceso al panel de la entidad se enviará después de que el gestor acepte el cargo.'
            )
            ->with('entity_created_modal', [
                'entity_name' => $entity->name,
                'manager_email' => $managerUser->email,
            ]);
    }

    /**
     * Verificar si existe un gestor con el email proporcionado
     */
    public function check_manager_email(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $email = $request->email;

        // Solo usuarios invitables (no cuentas de panel ni contactos de administración) — INC-013.
        $user = User::query()
            ->whereRaw('LOWER(TRIM(email)) = ?', [ContactEmailRegistry::normalize($email)])
            ->first();

        if ($user && $user->isRestrictedPanelAccountForEntityManager()) {
            return response()->json([
                'exists' => false,
                'user_id' => null,
                'is_panel_account' => true,
                'manager_name' => null,
                'message' => 'Ese correo corresponde a una cuenta de acceso al panel de una sociedad o entidad y no puede invitarse como gestor. Use el email personal de la persona física.',
            ]);
        }

        if ($user && str_ends_with(strtolower((string) $user->email), '@no-login.partilot.local')) {
            return response()->json([
                'exists' => false,
                'user_id' => null,
                'is_panel_account' => true,
                'is_administration_contact' => true,
                'manager_name' => null,
                'message' => 'Ese correo corresponde a un registro técnico sin acceso. Use el email personal de la persona física.',
            ]);
        }

        return response()->json([
            'exists' => (bool) $user,
            'user_id' => $user ? $user->id : null,
            'is_panel_account' => false,
            'is_administration_contact' => false,
            'manager_name' => $user ? trim(($user->name ?? '').' '.($user->last_name ?? '')) : null,
            'message' => $user ? 'Hemos encontrado un usuario registrado con ese email.' : null,
        ]);
    }

    /**
     * Invitar gestor existente a una entidad (o email aún no registrado → invitación pendiente).
     */
    public function invite_manager(Request $request)
    {
        $isCreationFlow = ! $request->filled('entity_id');

        $permissionRules = [
            'permission_sellers' => 'nullable|boolean',
            'permission_design' => 'nullable|boolean',
            'permission_statistics' => 'nullable|boolean',
            'permission_payments' => 'nullable|boolean',
        ];

        if ($isCreationFlow) {
            $request->validate(array_merge([
                'user_id' => 'nullable|integer|exists:users,id',
                'pending_invite_email' => 'nullable|email|max:255',
                'invite_email' => 'nullable|email|max:255',
            ], $permissionRules), [
                'user_id.exists' => 'El usuario seleccionado no existe. Introduzca de nuevo el email e inténtelo otra vez.',
                'pending_invite_email.email' => 'Indique un email válido para la invitación.',
                'invite_email.email' => 'Indique un email válido para la invitación.',
            ]);

            if (! $request->filled('user_id')
                && ! $request->filled('pending_invite_email')
                && ! $request->filled('invite_email')) {
                return redirect()->back()->with(
                    'error',
                    'Indique el email del gestor a invitar. Si el usuario ya está registrado, vuelva a verificar el correo antes de continuar.'
                );
            }
        } else {
            $request->validate(array_merge([
                'entity_id' => 'required|integer|exists:entities,id',
                'user_id' => 'nullable|integer|exists:users,id',
                'pending_invite_email' => 'nullable|email|max:255',
            ], $permissionRules), [
                'user_id.exists' => 'El usuario seleccionado no existe. Introduzca de nuevo el email e inténtelo otra vez.',
            ]);

            if (! $request->filled('user_id') && ! $request->filled('pending_invite_email')) {
                return redirect()->back()->with('error', 'Indique un usuario existente o un email para la invitación.');
            }

            if ($request->filled('user_id') && $request->filled('pending_invite_email')) {
                return redirect()->back()->with('error', 'Use solo una opción: usuario existente o email sin registrar.');
            }
        }

        $entity = null;
        if (! $isCreationFlow) {
            $entity = Entity::forUser(auth()->user())->findOrFail($request->entity_id);
            if (! $this->canManageSecondaryManagers($entity)) {
                return redirect()->route('entities.show', $entity->id)
                    ->with('error', 'Solo la administración o el gestor responsable aceptado pueden gestionar gestores de la entidad.');
            }
        } else {
            $administration = $request->session()->get('selected_administration');
            $entityInformation = $request->session()->get('entity_information');

            if (! $administration || ! auth()->user()->canAccessAdministration($administration->id) || ! $entityInformation) {
                return redirect()->route('entities.create')
                    ->with('error', 'Sesión expirada. Vuelva a iniciar la creación de la entidad.');
            }

            $panelEmail = $entityInformation['email'] ?? null;
            if (! $panelEmail) {
                return redirect()->route('entities.add-information')
                    ->with('error', 'Falta el email de acceso al panel para crear la entidad.');
            }

            try {
                $entity = $this->resolveOrCreateWizardEntity($request, $administration, $entityInformation);
            } catch (\InvalidArgumentException $e) {
                return redirect()->route('entities.add-information')->with('error', $e->getMessage());
            } catch (\RuntimeException $e) {
                return redirect()->route('entities.add-information')->with('error', $e->getMessage());
            }
        }

        $pendingEmail = $request->input('pending_invite_email') ?: $request->input('invite_email');
        if ((! $request->filled('user_id') || ! $request->user_id) && $pendingEmail) {
            $request->merge(['pending_invite_email' => $pendingEmail]);

            if ($isCreationFlow) {
                return $this->invitePendingManagerByEmailOnCreate($request, $entity);
            }

            return $this->invitePendingManagerByEmail($request, $entity);
        }

        if (! $request->filled('user_id')) {
            return redirect()->back()->with(
                'error',
                'No se pudo identificar al usuario a invitar. Vuelva a introducir el email y pulse Invitar antes de aceptar.'
            );
        }

        $invited = User::find($request->user_id);
        if (! $invited) {
            return redirect()->back()->with(
                'error',
                'No se encontró el usuario indicado. Vuelva a verificar el email e inténtelo de nuevo.'
            );
        }
        if ($invited->isRestrictedPanelAccountForEntityManager((int) $entity->id)) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'No se puede asignar como gestor la cuenta de acceso al panel de una sociedad o entidad.');
        }
        $invitedWasAdministrationContact = $invited->isAdministrationContactOnly();

        // Verificar si ya existe un manager con este usuario para esta entidad
        $existingManager = Manager::where('user_id', $request->user_id)
            ->where('entity_id', $entity->id)
            ->first();

        if ($existingManager) {
            if ($existingManager->isInvitationRejected()) {
                return $this->resendExistingManagerInvitation($entity, (int) $existingManager->id);
            }

            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'Este usuario ya es gestor de esta entidad.');
        }

        // En creación inicial (o recuperación sin gestor principal), el invitado queda como responsable.
        $needsPrimary = $isCreationFlow || $this->entityNeedsPrimaryGestor($entity);
        if ($needsPrimary) {
            Manager::where('entity_id', $entity->id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);
        }

        $deferPrimaryInvite = $needsPrimary
            && $entity->contract_status !== Entity::CONTRACT_SIGNED;

        // Crear la relación manager-entity (pendiente de confirmación por email)
        $manager = Manager::create([
            'user_id' => $request->user_id,
            'entity_id' => $entity->id,
            'is_primary' => $needsPrimary,
            'permission_sellers' => $needsPrimary ? true : $request->boolean('permission_sellers'),
            'permission_design' => $needsPrimary ? true : $request->boolean('permission_design'),
            'permission_statistics' => $needsPrimary ? true : $request->boolean('permission_statistics'),
            'permission_payments' => $needsPrimary ? true : $request->boolean('permission_payments'),
            'confirmation_token' => Str::random(64),
            'confirmation_sent_at' => $deferPrimaryInvite ? null : now(),
            'requires_password_setup' => false,
            'user_created_for_invitation' => false,
            'status' => null, // Pendiente por defecto
        ]);

        $user = User::find($request->user_id);
        if ($user && $user->role !== User::ROLE_ENTITY) {
            $user->update(['role' => User::ROLE_ENTITY]);
        }
        // Un contacto de administración nunca tuvo acceso propio: la invitación le llevará el enlace para crear contraseña.
        if ($user && $invitedWasAdministrationContact && ! $user->must_change_password) {
            $user->update(['must_change_password' => true]);
        }

        // En alta/recuperación de principal sin contrato firmado, la invitación se envía tras la firma.
        if (! $deferPrimaryInvite) {
            try {
                if ($user && ! empty($user->email)) {
                    app(CommunicationEmailService::class)->sendAndLog(
                        recipientEmail: (string) $user->email,
                        recipientRole: 'gestor_entidad',
                        recipientUser: $user,
                        messageType: 'entity_manager_invitation',
                        templateKey: null,
                        mailClass: EntityManagerInvitationMail::class,
                        mailPayload: ['entity_id' => $entity->id, 'user_id' => $user->id, 'manager_id' => $manager->id],
                        context: ['entity_id' => $entity->id],
                    );
                }
            } catch (\Throwable $e) {
                \Log::warning('Fallo enviando invitación a gestor existente: '.$e->getMessage());
            }
        }

        if ($isCreationFlow) {
            $this->forgetWizardSession($request);
        }

        if ($isCreationFlow && session('entity_contract_mail_sent') === false) {
            return redirect()->route('entities.show', $entity->id)
                ->with(
                    'error',
                    'Entidad creada, pero no se pudo enviar el email de firma del contrato (fallo SMTP). Usa «Reenviar email de firma» en esta ficha.'
                );
        }

        $successMessage = $isCreationFlow
            ? 'Entidad creada. Se ha enviado el contrato marco al email del firmante. El gestor será notificado cuando el firmante firme; el acceso al panel de la entidad se enviará cuando el gestor acepte el cargo.'
            : ($needsPrimary
                ? ($deferPrimaryInvite
                    ? 'Gestor responsable designado. Recibirá la invitación cuando el firmante autorice el contrato marco.'
                    : 'Gestor responsable invitado exitosamente.')
                : 'Gestor invitado exitosamente.');

        return redirect()->route('entities.show', $entity->id)
            ->with('success', $successMessage);
    }

    /**
     * Registrar nuevo gestor para una entidad
     */
    public function register_manager(Request $request, $id)
    {
        $user = auth()->user();
        if (! $user || (! $user->isSuperAdmin() && ! $user->isAdministration())) {
            abort(403, 'Solo la administración puede registrar gestores desde el panel.');
        }

        $entity = Entity::forUser($user)->findOrFail($id);
        if (! $this->canManageSecondaryManagers($entity)) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'Solo la administración o el gestor responsable aceptado pueden gestionar gestores de la entidad.');
        }

        // Buscar usuario primero para excluirlo de la validación unique si existe
        $user = User::where('email', $request->manager_email)->first();
        if ($user && $user->isRestrictedPanelAccountForEntityManager((int) $entity->id)) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'Ese email corresponde a una cuenta de acceso al panel de una sociedad u otra entidad y no puede usarse como gestor.');
        }
        $userId = $user ? $user->id : null;

        $validated = $request->validate([
            'manager_name' => 'required|string|max:255',
            'manager_last_name' => 'required|string|max:255',
            'manager_last_name2' => 'nullable|string|max:255',
            'manager_nif_cif' => [
                'nullable',
                'string',
                'max:20',
                new \App\Rules\SpanishDocument,
                new \App\Rules\ManagerContactNif(null, (int) $entity->id, $userId),
            ],
            'manager_birthday' => ValidCalendarDate::birthday(),
            'manager_email' => 'required|email|max:255',
            'manager_phone' => 'nullable|string|max:20',
            'permission_sellers' => 'nullable|boolean',
            'permission_design' => 'nullable|boolean',
            'permission_statistics' => 'nullable|boolean',
            'permission_payments' => 'nullable|boolean',
        ]);

        if (! empty($validated['manager_nif_cif'])) {
            if ($duplicateNifUser = User::findDuplicatePersonByNif($validated['manager_nif_cif'], $userId)) {
                return redirect()->route('entities.show', $entity->id)
                    ->with('error', 'Este NIF/CIF ya pertenece a otro usuario registrado (email: '.$duplicateNifUser->email.'). Una misma persona no puede tener dos usuarios distintos.');
            }
        }
        $userWasNew = false;
        $managerPlainPassword = null;
        if (! $user) {
            $userWasNew = true;
            $managerPlainPassword = app(ProvisionalPasswordService::class)->generate();
            $user = new User;
            $user->name = $validated['manager_name'].' '.$validated['manager_last_name'];
            $user->email = $validated['manager_email'];
            $user->password = $managerPlainPassword;
            $user->must_change_password = true;
            $user->role = User::ROLE_ENTITY;
            $user->save();
        }

        // Actualizar datos del usuario
        $user->update([
            'name' => $validated['manager_name'],
            'last_name' => $validated['manager_last_name'],
            'last_name2' => $validated['manager_last_name2'] ?? null,
            'nif_cif' => $validated['manager_nif_cif'] ?? null,
            'birthday' => $validated['manager_birthday'] ?? null,
            'phone' => $validated['manager_phone'] ?? null,
            'role' => User::ROLE_ENTITY,
        ]);

        // Verificar si ya existe un manager con este usuario para esta entidad
        $existingManager = Manager::where('user_id', $user->id)
            ->where('entity_id', $entity->id)
            ->first();

        if ($existingManager) {
            if ($existingManager->isInvitationRejected()) {
                return $this->resendExistingManagerInvitation($entity, (int) $existingManager->id);
            }

            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'Este usuario ya es gestor de esta entidad.');
        }

        // Crear la relación manager-entity (principal si la entidad aún no tiene gestor responsable)
        $needsPrimary = $this->entityNeedsPrimaryGestor($entity);
        $deferPrimaryInvite = $needsPrimary
            && $entity->contract_status !== Entity::CONTRACT_SIGNED;

        if ($needsPrimary) {
            Manager::where('entity_id', $entity->id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);
        }

        $manager = Manager::create([
            'user_id' => $user->id,
            'entity_id' => $entity->id,
            'is_primary' => $needsPrimary,
            'permission_sellers' => $needsPrimary ? true : ($request->has('permission_sellers') ? true : false),
            'permission_design' => $needsPrimary ? true : ($request->has('permission_design') ? true : false),
            'permission_statistics' => $needsPrimary ? true : ($request->has('permission_statistics') ? true : false),
            'permission_payments' => $needsPrimary ? true : ($request->has('permission_payments') ? true : false),
            'confirmation_token' => Str::random(64),
            'confirmation_sent_at' => $deferPrimaryInvite ? null : now(),
            'requires_password_setup' => false,
            'user_created_for_invitation' => $userWasNew,
            'status' => null, // Pendiente por defecto
        ]);

        // Cadena de alta entidad/gestor: email al gestor recién registrado/invitado
        if (! $deferPrimaryInvite) {
            try {
                if (! empty($user->email)) {
                    app(CommunicationEmailService::class)->sendAndLog(
                        recipientEmail: (string) $user->email,
                        recipientRole: 'gestor_entidad',
                        recipientUser: $user,
                        messageType: 'entity_manager_invitation',
                        templateKey: null,
                        mailClass: EntityManagerInvitationMail::class,
                        mailPayload: [
                            'entity_id' => $entity->id,
                            'user_id' => $user->id,
                            'manager_id' => $manager->id,
                        ],
                        context: ['entity_id' => $entity->id],
                    );
                }
            } catch (\Throwable $e) {
                \Log::warning('Fallo enviando invitación a gestor nuevo: '.$e->getMessage());
            }
        }

        if ((int) $request->session()->get('wizard_entity_id') === (int) $entity->id) {
            $this->forgetWizardSession($request);
        }

        return redirect()->route('entities.show', $entity->id)
            ->with('success', $needsPrimary
                ? ($deferPrimaryInvite
                    ? 'Gestor responsable designado. Recibirá la invitación cuando el firmante autorice el contrato marco.'
                    : ($userWasNew
                        ? 'Gestor responsable registrado. Se ha enviado un correo con los datos de acceso y la invitación para aceptar o rechazar.'
                        : 'Gestor responsable invitado exitosamente.'))
                : ($userWasNew
                    ? 'Gestor registrado. Se ha enviado un correo con los datos de acceso y la invitación para aceptar o rechazar.'
                    : 'Gestor invitado exitosamente.'));
    }

    /**
     * Crear entidad con gestor pendiente de registro (mismo email al darse de alta en app/web).
     */
    public function create_pending_entity(Request $request)
    {
        $request->validate([
            'invite_email' => 'required|email',
        ], [
            'invite_email.required' => 'Indique el email del gestor a invitar.',
            'invite_email.email' => 'El email del gestor no es válido.',
        ]);

        $inviteEmail = PendingEntityManagerInvitation::normalizeEmail((string) $request->invite_email);

        $administration = $request->session()->get('selected_administration');
        $entityInformation = $request->session()->get('entity_information');

        if (! $administration || ! auth()->user()->canAccessAdministration($administration->id) || ! $entityInformation) {
            return redirect()->route('entities.create')
                ->with('error', 'Sesión expirada. Por favor, vuelva a empezar.');
        }

        $panelEmail = $entityInformation['email'] ?? null;
        if (! $panelEmail) {
            return redirect()->route('entities.add-information')
                ->with('error', 'Falta el email de acceso al panel para crear la entidad.');
        }

        if (User::query()->whereRaw('LOWER(email) = ?', [$inviteEmail])->whereNotNull('panel_account_type')->exists()) {
            return redirect()->route('entities.add-manager')
                ->with('error', 'Ese email corresponde a una cuenta de acceso al panel y no puede invitarse como gestor.');
        }

        if (User::query()->whereRaw('LOWER(email) = ?', [$inviteEmail])->exists()) {
            return redirect()->route('entities.add-manager')
                ->with('error', 'Ese email ya está registrado. Use “Invitar gestor” cuando haya coincidencia.');
        }

        try {
            $entity = $this->resolveOrCreateWizardEntity($request, $administration, $entityInformation);
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('entities.add-information')->with('error', $e->getMessage());
        } catch (\RuntimeException $e) {
            return redirect()->route('entities.add-information')->with('error', $e->getMessage());
        }

        $pending = PendingEntityManagerInvitation::storeInvitation($entity->id, $inviteEmail, [
            'is_primary' => true,
            'permission_sellers' => true,
            'permission_design' => true,
            'permission_statistics' => true,
            'permission_payments' => true,
        ]);
        $pending->update(['confirmation_sent_at' => null]);

        $this->forgetWizardSession($request);

        if (session('entity_contract_mail_sent') === false) {
            return redirect()->route('entities.show', $entity->id)
                ->with(
                    'error',
                    'Entidad creada, pero no se pudo enviar el email de firma del contrato (fallo SMTP). Usa «Reenviar email de firma» en esta ficha.'
                );
        }

        return redirect()->route('entities.index')
            ->with(
                'success',
                'Entidad creada. Se ha enviado el contrato marco al email del firmante. Cuando el firmante lo autorice, el futuro gestor recibirá el correo para aceptar el cargo; el acceso al panel de la entidad se enviará después de esa aceptación.'
            );
    }

    /**
     * INC-014: guardar la entidad sin cursar invitación de gestor (aplazar).
     */
    public function skip_manager_invitation(Request $request)
    {
        $administration = $request->session()->get('selected_administration');
        $entityInformation = $request->session()->get('entity_information');

        if (! $administration || ! auth()->user()->canAccessAdministration($administration->id) || ! $entityInformation) {
            return redirect()->route('entities.create')
                ->with('error', 'Sesión expirada. Por favor, vuelva a empezar.');
        }

        try {
            $entity = $this->resolveOrCreateWizardEntity($request, $administration, $entityInformation);
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('entities.add-information')->with('error', $e->getMessage());
        } catch (\RuntimeException $e) {
            return redirect()->route('entities.add-information')->with('error', $e->getMessage());
        }

        $this->forgetWizardSession($request);

        return redirect()->route('entities.show', $entity->id)
            ->with(
                'success',
                'Entidad guardada en estado Pendiente. Puede invitar o registrar al gestor responsable más adelante desde esta ficha.'
            );
    }

    /**
     * Método temporal para crear un gestor de prueba
     */
    public function create_test_manager()
    {
        // Crear usuario de prueba
        $user = User::firstOrCreate(
            ['email' => 'test@manager.com'],
            [
                'name' => 'Test Manager',
                'email' => 'test@manager.com',
                'password' => bcrypt(12345678),
            ]
        );

        // Crear entidad de prueba
        $entity = Entity::firstOrCreate(
            ['name' => 'Test Entity'],
            [
                'administration_id' => 1,
                'name' => 'Test Entity',
                'province' => 'Test Province',
                'city' => 'Test City',
                'postal_code' => '12345',
                'address' => 'Test Address',
                'nif_cif' => '12345678B',
                'phone' => '123456789',
                'email' => 'test@entity.com',
                'comments' => 'Test Comments',
            ]
        );

        // Crear la relación manager-entity
        $manager = Manager::firstOrCreate(
            ['user_id' => $user->id, 'entity_id' => $entity->id],
            [
                'user_id' => $user->id,
                'entity_id' => $entity->id,
            ]
        );

        return response()->json([
            'message' => 'Gestor de prueba creado exitosamente',
            'user_id' => $user->id,
            'email' => $user->email,
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $entity = Entity::with(['administration', 'manager.user', 'managers.user', 'pendingManagerInvitations'])
            ->forUser(auth()->user())
            ->findOrFail($id);

        app(EntityPanelAccessService::class)->promoteSameEmailResponsibleManager($entity);
        $entity->load(['administration', 'manager.user', 'managers.user', 'pendingManagerInvitations']);

        PendingEntityManagerInvitation::ensureRejectedAtColumn();

        $pendingManagerInvitations = $entity->pendingManagerInvitations;
        $primaryPendingInvitation = $pendingManagerInvitations
            ->whereNull('rejected_at')
            ->firstWhere('is_primary', true)
            ?? $pendingManagerInvitations->whereNull('rejected_at')->first();

        $rejectedPrimaryManager = $entity->managers
            ->filter(fn ($m) => $m->isInvitationRejected() && ($m->is_primary || $m->pending_primary))
            ->sortByDesc('updated_at')
            ->first();

        // La cuenta panel es solo informativa: nunca listarla ni tratarla como gestor.
        $managersVisible = $entity->managers->filter(function ($m) use ($entity) {
            return ! $entity->isOwnPanelAccount($m->user);
        })->values();

        $entityPanelUser = User::where('panel_account_type', 'entity')
            ->where('panel_account_id', $entity->id)
            ->first();

        $canManageManagers = $this->canManageSecondaryManagers($entity);
        $canResendManagerInvitations = $this->canResendManagerInvitation($entity);

        $user = auth()->user();
        $canToggleEntityStatus = $user && ($user->isSuperAdmin() || $user->isAdministration());
        $entityPanelReadOnly = $user && $user->isEntityPanelReadOnly();
        $canEditEntityData = $user && ($user->isSuperAdmin() || $user->isAdministration());
        $canEditManagerData = $canEditEntityData;
        $isEntityRole = $user && $user->isEntity() && ! $user->isSuperAdmin() && ! $user->isAdministration();
        // Las administraciones (cuenta panel / gestores de administración) también ven Gestores.
        $hideGestoresTab = false;
        $canSeeAdminComments = $user && ($user->isSuperAdmin() || $user->isAdministration());
        $hideRegisterManager = ! ($user && ($user->isSuperAdmin() || $user->isAdministration()));
        $managerTabLabel = $isEntityRole ? 'Gestor responsable' : 'Datos Gestor';
        $hideAdministrationDetail = $user && (
            $entityPanelReadOnly
            || $isEntityRole
        );
        $canManageBillingSwitches = $user && ($user->isSuperAdmin() || $user->isAdministration());

        $rejectedManagerInvitations = \App\Models\LegalAcceptance::managerInvitationRejectionsForEntity((int) $entity->id);
        $latestRejectedPrimaryInvitation = $rejectedManagerInvitations->firstWhere('is_primary', true)
            ?? $rejectedManagerInvitations->first();

        $entityLotteries = \App\Models\Lottery::query()
            ->whereHas('reserves', function ($q) use ($entity) {
                $q->where('entity_id', $entity->id);
            })
            ->orderByDesc('draw_date')
            ->limit(8)
            ->get();

        return view('entities.show', compact(
            'entity',
            'managersVisible',
            'pendingManagerInvitations',
            'primaryPendingInvitation',
            'rejectedPrimaryManager',
            'rejectedManagerInvitations',
            'latestRejectedPrimaryInvitation',
            'entityPanelUser',
            'canManageManagers',
            'canResendManagerInvitations',
            'canToggleEntityStatus',
            'entityPanelReadOnly',
            'canEditEntityData',
            'canEditManagerData',
            'hideAdministrationDetail',
            'hideGestoresTab',
            'canSeeAdminComments',
            'hideRegisterManager',
            'managerTabLabel',
            'isEntityRole',
            'canManageBillingSwitches',
            'entityLotteries'
        ));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        $this->assertCanEditEntityData();

        $entity = Entity::forUser(auth()->user())->findOrFail($id);
        $administrations = Administration::forUser(auth()->user())->get();
        $users = User::whereNull('panel_account_type')->orderBy('name')->get();
        [$provinces, $provinceCityMap] = $this->getProvinceCityData();
        $hideBillingSwitchesModal = (bool) (auth()->user()->hide_entity_billing_switches_modal ?? false);

        return view('entities.edit', compact(
            'entity',
            'administrations',
            'users',
            'provinces',
            'provinceCityMap',
            'hideBillingSwitchesModal'
        ));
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
                if (! $provincesResponse->ok() || ! $citiesResponse->ok()) {
                    throw new \RuntimeException('No se pudo descargar catálogo de provincias/municipios.');
                }

                $provincesData = $provincesResponse->json();
                $citiesData = $citiesResponse->json();
                if (! is_array($provincesData) || ! is_array($citiesData)) {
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
                    if ($provinceId === '' || $cityName === '' || ! isset($provinceNamesById[$provinceId])) {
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
            Log::warning('No se pudo cargar catálogo oficial provincias/localidades para entidades, usando fallback local.', [
                'error' => $e->getMessage(),
            ]);

            $entityData = Entity::query()
                ->select('province', 'city')
                ->whereNotNull('province')
                ->where('province', '!=', '')
                ->whereNotNull('city')
                ->where('city', '!=', '')
                ->get();
            $adminData = Administration::query()
                ->select('province', 'city')
                ->whereNotNull('province')
                ->where('province', '!=', '')
                ->whereNotNull('city')
                ->where('city', '!=', '')
                ->get();
            $rows = $entityData->concat($adminData);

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
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $this->assertCanEditEntityData();

        $entity = Entity::forUser(auth()->user())->findOrFail($id);
        $isNaturalOrganizer = $entity->isNaturalOrganizer();

        $nifCifRules = [
            'nullable',
            'string',
            'max:20',
            new \App\Rules\EntityDocument,
            new \App\Rules\UniqueEntityDocument((int) $entity->id),
        ];
        // Viaje de estudios / organizador natural: CIF no obligatorio; si se escribe, sí se valida.
        // Entidad jurídica activa: CIF obligatorio.
        if (! $isNaturalOrganizer) {
            array_unshift($nifCifRules, Rule::requiredIf(function () use ($request, $entity) {
                $status = $request->input('status', $entity->status);

                return (string) $status === '1' || (int) $status === 1;
            }));
        }

        $validated = $request->validate([
            'administration_id' => 'nullable|integer|exists:administrations,id',
            'name' => 'nullable|string|max:255',
            'province' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'postal_code' => 'nullable|string|max:10',
            'address' => 'nullable|string|max:500',
            'nif_cif' => $nifCifRules,
            'phone' => 'nullable|string|max:20',
            'billing_iban' => 'nullable|string|max:34',
            'email' => 'nullable|email|max:255',
            'comments' => 'nullable|string|max:1000',
            'status' => 'nullable|in:-1,0,1',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'remove_image' => 'nullable|in:0,1',
            'panel_password' => 'nullable|string|min:8|confirmed',
            'entity_pays_management_fee' => 'nullable|boolean',
            'entity_pays_print_fee' => 'nullable|boolean',
            'is_non_profit' => 'nullable|boolean',
        ], [
            'nif_cif.required' => 'Indique el NIF/CIF.',
        ]);

        if (array_key_exists('nif_cif', $validated) && trim((string) ($validated['nif_cif'] ?? '')) === '') {
            $validated['nif_cif'] = null;
        }

        // Convertir status: -1 = null (pendiente), 1 = activo, 0 = inactivo
        $validated['status'] = $validated['status'] === '-1' ? null : ($validated['status'] ?? null);
        $validated['entity_pays_management_fee'] = $request->boolean('entity_pays_management_fee');
        $validated['entity_pays_print_fee'] = $request->boolean('entity_pays_print_fee');
        $validated['is_non_profit'] = $request->boolean('is_non_profit');

        // Eliminar imagen si el usuario pulsó "Eliminar imagen"
        if ($request->input('remove_image') === '1') {
            if ($entity->image && file_exists(public_path('uploads/'.$entity->image))) {
                unlink(public_path('uploads/'.$entity->image));
            }
            $validated['image'] = null;
        }
        // Sustituir por nueva imagen si se subió un fichero
        elseif ($request->hasFile('image')) {
            if ($entity->image && file_exists(public_path('uploads/'.$entity->image))) {
                unlink(public_path('uploads/'.$entity->image));
            }
            $file = $request->file('image');
            $filename = $file->hashName();
            $file->move(public_path('uploads'), $filename);
            $validated['image'] = $filename;
        }

        unset($validated['remove_image'], $validated['panel_password']);
        if (! auth()->user()?->isSuperAdmin()) {
            unset($validated['billing_iban']);
        }

        $panelUser = User::where('panel_account_type', 'entity')
            ->where('panel_account_id', $entity->id)
            ->first();

        $newEntityEmail = isset($validated['email']) ? trim((string) $validated['email']) : '';

        if ($panelUser && $newEntityEmail !== '' && $newEntityEmail !== $panelUser->email) {
            if (ContactEmailRegistry::isTaken($newEntityEmail, $panelUser->id, null, $entity->id)) {
                return back()->withInput()
                    ->withErrors(['email' => 'Este correo ya está en uso en otra administración, entidad o cuenta de usuario.']);
            }
        } elseif (! $panelUser && $newEntityEmail !== '' && strcasecmp($newEntityEmail, (string) $entity->email) !== 0
            && ContactEmailRegistry::isPanelAuthTaken($newEntityEmail, null, null, $entity->id)) {
            return back()->withInput()
                ->withErrors(['email' => 'Este correo ya está en uso como acceso al panel de otra administración o entidad.']);
        }

        $before = $entity->only(array_keys($validated));
        $entity->update($validated);
        $entity->refresh();

        $audit = app(AuditLogService::class);
        foreach ($before as $field => $oldValue) {
            $audit->logEntityFieldChange($entity, auth()->user(), $field, $oldValue, $entity->getAttribute($field), $request);
        }
        if ($request->filled('panel_password')) {
            $audit->logEntityFieldChange($entity, auth()->user(), 'panel_password', null, '(cambiada)', $request);
        }

        if ($panelUser) {
            $panelAccess = app(\App\Services\EntityPanelAccessService::class);
            $panelIsPrimary = $panelAccess->isPrimaryManagerOf($entity, $panelUser);

            // Nunca pisar el nombre personal del responsable con el nombre del viaje/grupo.
            $panelUpdates = [
                'email' => $entity->email,
                'phone' => $entity->phone,
                'nif_cif' => $entity->nif_cif,
            ];
            if (! $panelIsPrimary) {
                $panelUpdates['name'] = trim((string) $entity->name) ?: 'Entidad';
            }
            $panelUser->update($panelUpdates);

            if ($request->filled('panel_password')) {
                $panelUser->password = $request->panel_password;
                $panelUser->save();
            }

            if ($isNaturalOrganizer && $panelIsPrimary) {
                $panelAccess->repairNaturalOrganizerPrimaryFromSigner($entity, $panelUser->fresh());
            }
        }

        return redirect()->route('entities.show', $entity->id)
            ->with('success', 'Entidad actualizada exitosamente.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Entity $entity)
    {
        if (! auth()->user()->canAccessEntity($entity->id)) {
            abort(403, 'No tienes permisos para eliminar esta entidad.');
        }

        // Eliminar imagen si existe
        if ($entity->image && file_exists(public_path('uploads/'.$entity->image))) {
            unlink(public_path('uploads/'.$entity->image));
        }

        DB::transaction(function () use ($entity) {
            app(EntityPanelAccessService::class)->revokePanelAccess($entity);
            $entity->delete();
        });

        return redirect()->route('entities.index')
            ->with('success', 'Entidad eliminada exitosamente.');
    }

    /**
     * Show the form for editing the manager of an entity.
     */
    public function edit_manager($id)
    {
        $this->assertCanEditEntityData();

        $entity = Entity::with(['administration', 'manager.user'])
            ->forUser(auth()->user())
            ->findOrFail($id);

        return view('entities.edit_manager', compact('entity'));
    }

    /**
     * Update the manager of an entity.
     */
    public function update_manager(Request $request, $id)
    {
        $this->assertCanEditEntityData();

        $entity = Entity::with('manager')
            ->forUser(auth()->user())
            ->findOrFail($id);

        // Buscar usuario primero para excluirlo de la validación unique si existe
        $user = User::where('email', $request->manager_email)->first();
        $userId = $user ? $user->id : null;

        $request->validate([
            'manager_name' => 'required|string|max:255',
            'manager_last_name' => 'required|string|max:255',
            'manager_last_name2' => 'nullable|string|max:255',
            'manager_nif_cif' => [
                'nullable',
                'string',
                'max:20',
                new \App\Rules\SpanishDocument,
                new \App\Rules\ManagerContactNif(null, (int) $entity->id, $userId),
            ],
            'manager_birthday' => ValidCalendarDate::birthday(),
            'manager_email' => 'required|email|max:255',
            'manager_phone' => 'nullable|string|max:20',
            'manager_comment' => 'nullable|string|max:1000',
            'manager_image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);
        if (! $user) {
            $user = app(ManagerAccountService::class)->createUser([
                'name' => $request->manager_name,
                'last_name' => $request->manager_last_name,
                'last_name2' => $request->manager_last_name2,
                'email' => $request->manager_email,
                'role' => User::ROLE_ENTITY,
            ], 'entidad', ['entity_id' => (int) $entity->id]);
        }

        // Actualizar datos del usuario
        $user->update([
            'name' => $request->manager_name,
            'last_name' => $request->manager_last_name,
            'last_name2' => $request->manager_last_name2,
            'nif_cif' => $request->manager_nif_cif,
            'birthday' => $request->manager_birthday,
            'phone' => $request->manager_phone,
            'comment' => $request->manager_comment,
            'role' => User::ROLE_ENTITY,
        ]);

        // Manejo de imagen del manager
        if ($request->hasFile('manager_image')) {
            // Eliminar imagen anterior si existe
            if ($user->image && file_exists(public_path('manager/'.$user->image))) {
                unlink(public_path('manager/'.$user->image));
            }

            $file = $request->file('manager_image');
            $filename = $file->hashName();
            $file->move(public_path('manager'), $filename);
            $user->update(['image' => $filename]);
        }

        // Actualizar o crear relación manager-entity
        $manager = Manager::where('entity_id', $entity->id)->where('is_primary', true)->first()
            ?? Manager::where('entity_id', $entity->id)->first();
        if ($manager) {
            $manager->update(['user_id' => $user->id, 'is_primary' => true]);
        } else {
            Manager::create([
                'user_id' => $user->id,
                'entity_id' => $entity->id,
                'is_primary' => true,
                'permission_sellers' => true,
                'permission_design' => true,
                'permission_statistics' => true,
                'permission_payments' => true,
                'status' => 1, // Activo por defecto para el gestor principal
            ]);
        }

        $panelAccess = app(EntityPanelAccessService::class);
        if ($user->isPanelAccount()) {
            $panelAccess->releasePanelAccountIfPrimaryManager($entity, $user);
        }
        if ($entity->isNaturalOrganizer()) {
            $panelAccess->repairNaturalOrganizerPrimaryFromSigner($entity->fresh(), $user->fresh());
        }

        return redirect()->route('entities.show', $entity->id)
            ->with('success', 'Gestor actualizado correctamente.');
    }

    /**
     * Show the form for editing manager permissions.
     * Si es gestor principal (is_primary), se muestra la vista en solo lectura con aviso.
     */
    public function edit_manager_permissions($entity_id, $manager_id)
    {
        $entity = Entity::with('managers.user')
            ->forUser(auth()->user())
            ->findOrFail($entity_id);
        if (! $this->canManageSecondaryManagers($entity)) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'Solo la administración o el gestor responsable aceptado pueden gestionar gestores de la entidad.');
        }

        $manager = Manager::with('user')
            ->where('id', $manager_id)
            ->where('entity_id', $entity_id)
            ->firstOrFail();

        return view('entities.edit_manager_permissions', compact('entity', 'manager'));
    }

    /**
     * Update manager permissions.
     * El gestor principal no puede tener permisos restringidos: se ignoran cambios y se mantienen todos en true.
     */
    public function update_manager_permissions(Request $request, $entity_id, $manager_id)
    {
        $entity = Entity::forUser(auth()->user())->findOrFail($entity_id);
        if (! $this->canManageSecondaryManagers($entity)) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'Solo la administración o el gestor responsable aceptado pueden gestionar gestores de la entidad.');
        }

        $manager = Manager::where('id', $manager_id)
            ->where('entity_id', $entity_id)
            ->firstOrFail();

        if ($manager->is_primary) {
            return redirect()->route('entities.edit-manager-permissions', ['entity_id' => $entity->id, 'manager_id' => $manager->id])
                ->with('error', 'El gestor principal tiene todos los permisos y no se pueden restringir. Para cambiar los permisos de este gestor, primero debe asignar otro gestor como principal desde la ficha de la entidad.');
        }

        $request->validate([
            'permission_sellers' => 'nullable|boolean',
            'permission_design' => 'nullable|boolean',
            'permission_statistics' => 'nullable|boolean',
            'permission_payments' => 'nullable|boolean',
        ]);

        $permissionFields = [
            'permission_sellers',
            'permission_design',
            'permission_statistics',
            'permission_payments',
        ];

        $before = $manager->only($permissionFields);
        $after = [
            'permission_sellers' => $request->has('permission_sellers'),
            'permission_design' => $request->has('permission_design'),
            'permission_statistics' => $request->has('permission_statistics'),
            'permission_payments' => $request->has('permission_payments'),
        ];

        $manager->update($after);

        $audit = app(AuditLogService::class);
        foreach ($permissionFields as $field) {
            $audit->logManagerPermissionChange(
                $manager,
                auth()->user(),
                $field,
                $before[$field] ?? null,
                $after[$field],
                $request
            );
        }

        return redirect()->route('entities.show', $entity->id)
            ->with('success', 'Permisos del gestor actualizados correctamente.');
    }

    /**
     * Asignar otro gestor como principal. El actual principal deja de serlo.
     * Requiere que se envíe el ID del nuevo gestor principal (no puede quedar sin principal).
     */
    public function set_primary_manager(Request $request)
    {
        $request->validate([
            'entity_id' => 'required|integer|exists:entities,id',
            'new_primary_manager_id' => 'required|integer|exists:managers,id',
        ]);

        $entity = Entity::forUser(auth()->user())->findOrFail($request->entity_id);
        if (! $this->canManageSecondaryManagers($entity)) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'Solo la administración o el gestor responsable aceptado pueden gestionar gestores de la entidad.');
        }

        // Buscar gestor principal actual (puede no existir)
        $currentPrimary = Manager::where('entity_id', $entity->id)
            ->where('is_primary', true)
            ->first();

        $newPrimary = Manager::where('id', $request->new_primary_manager_id)
            ->where('entity_id', $entity->id)
            ->firstOrFail();

        // La cuenta técnica de acceso al panel de la entidad no debe ser seleccionable como principal.
        $newPrimary->loadMissing('user');
        if ($newPrimary->user
            && $newPrimary->user->panel_account_type === 'entity'
            && (int) $newPrimary->user->panel_account_id === (int) $entity->id) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'La cuenta de acceso al panel no puede asignarse como gestor principal.');
        }

        // Si hay un gestor principal actual, verificar que no sea el mismo que el nuevo
        if ($currentPrimary && $newPrimary->id === $currentPrimary->id) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'El gestor seleccionado ya es el gestor principal.');
        }

        // Si hay un gestor principal actual, verificar que hay al menos otro gestor disponible
        if ($currentPrimary) {
            $otherManagers = Manager::where('entity_id', $entity->id)
                ->where('id', '!=', $currentPrimary->id)
                ->count();

            if ($otherManagers < 1) {
                return redirect()->route('entities.show', $entity->id)
                    ->with('error', 'No se puede quitar el gestor principal. Debe haber al menos otro gestor disponible para asignar como principal.');
            }
        }

        \DB::transaction(function () use ($newPrimary) {
            // No cambiar aún el principal actual: se marca como pendiente hasta aceptación por email.
            $newPrimary->update([
                'pending_primary' => true,
                'confirmation_token' => Str::random(64),
                'confirmation_sent_at' => now(),
                'status' => $newPrimary->status ?? 1,
                'permission_sellers' => true,
                'permission_design' => true,
                'permission_statistics' => true,
                'permission_payments' => true,
            ]);
        });

        try {
            $newPrimary->loadMissing('user');
            if ($newPrimary->user && ! empty($newPrimary->user->email)) {
                app(CommunicationEmailService::class)->sendAndLog(
                    recipientEmail: (string) $newPrimary->user->email,
                    recipientRole: 'gestor_entidad',
                    recipientUser: $newPrimary->user,
                    messageType: 'entity_manager_invitation',
                    templateKey: null,
                    mailClass: EntityManagerInvitationMail::class,
                    mailPayload: ['entity_id' => $entity->id, 'user_id' => $newPrimary->user->id, 'manager_id' => $newPrimary->id],
                    context: ['entity_id' => $entity->id],
                );
            }
        } catch (\Throwable $e) {
            \Log::warning('Fallo enviando invitación para cambio de gestor principal: '.$e->getMessage());
        }

        return redirect()->route('entities.show', $entity->id)
            ->with('success', 'Solicitud enviada al nuevo gestor principal. El cambio se aplicará cuando acepte por email.');
    }

    /**
     * Cambiar el status de un manager
     */
    public function toggle_manager_status(Request $request)
    {
        $request->validate([
            'manager_id' => 'required|integer|exists:managers,id',
            'status' => 'required|integer|in:0,1',
        ]);

        $manager = Manager::findOrFail($request->manager_id);

        // Verificar que el manager pertenece a una entidad accesible por el usuario
        if ($manager->entity_id) {
            $entity = Entity::forUser(auth()->user())->find($manager->entity_id);
            if (! $entity) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para modificar este gestor',
                ], 403);
            }
            if (! $this->canManageSecondaryManagers($entity)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Solo la administración o el gestor responsable aceptado pueden gestionar gestores de la entidad.',
                ], 403);
            }
        } elseif ($manager->administration_id) {
            $administration = Administration::forUser(auth()->user())->find($manager->administration_id);
            if (! $administration) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para modificar este gestor',
                ], 403);
            }
        }

        $manager->update([
            'status' => $request->status,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Status del gestor actualizado correctamente',
        ]);
    }

    /**
     * Formulario público: aceptar invitación y definir contraseña de acceso al panel.
     */
    public function confirmManagerAccept(string $token)
    {
        $roleService = app(RoleLegalAcceptanceService::class);
        $manager = $roleService->findManagerByToken($token);

        if (! $manager || ! $manager->user) {
            return view('entities.manager-confirmation-error', [
                'message' => 'El enlace de confirmación no es válido o ya ha sido utilizado.',
            ]);
        }

        $manager->loadMissing('entity.administration');
        if (($manager->is_primary || $manager->pending_primary)
            && $manager->entity
            && $manager->entity->contract_status === \App\Models\Entity::CONTRACT_PENDING) {
            return view('contracts.administration-result', [
                'success' => false,
                'title' => 'Contrato pendiente de firma',
                'message' => 'El representante autorizado debe firmar primero el contrato marco. Cuando esté firmado, podrá aceptar el cargo desde este mismo enlace o desde el correo de invitación.',
            ]);
        }

        $invitation = $roleService->buildWebManagerPayload($manager);

        if ($manager->requires_password_setup) {
            return view('entities.manager-accept-password', [
                'token' => $token,
                'manager' => $manager,
                'entity' => $manager->entity,
                'invitation' => $invitation,
            ]);
        }

        return view('legal.role-invitation-public', [
            'invitation' => $invitation,
            'acceptUrl' => route('entity-managers.confirm-respond', ['token' => $token]),
            'rejectUrl' => route('entity-managers.confirm-respond', ['token' => $token]),
        ]);
    }

    /**
     * Aceptar o rechazar invitación como gestor (sin formulario de contraseña).
     */
    public function confirmManagerRespond(Request $request, string $token)
    {
        $roleService = app(RoleLegalAcceptanceService::class);
        $manager = $roleService->findManagerByToken($token);

        if (! $manager || ! $manager->user) {
            return view('entities.manager-confirmation-error', [
                'message' => 'El enlace de confirmación no es válido o ya ha sido utilizado.',
            ]);
        }

        $validated = $request->validate([
            'action' => 'required|in:accept,reject',
        ]);

        if ($validated['action'] === 'reject') {
            $roleService->respondManagerInvitation($manager, 'reject', $request);

            return view('entities.manager-confirmation-success', [
                'message' => 'Solicitud rechazada. No tendrás acceso como gestor a esta entidad.',
                'type' => 'reject',
                'manager' => null,
            ]);
        }

        $manager->loadMissing('entity');
        if (($manager->is_primary || $manager->pending_primary)
            && $manager->entity
            && $manager->entity->contract_status === Entity::CONTRACT_PENDING) {
            return view('contracts.administration-result', [
                'success' => false,
                'title' => 'Contrato pendiente de firma',
                'message' => 'El representante autorizado debe firmar primero el contrato marco. Cuando esté firmado, podrá aceptar el cargo.',
            ]);
        }

        $request->validate([
            'role_terms' => 'accepted',
        ], [
            'role_terms.accepted' => 'Debe aceptar las responsabilidades del rol para continuar.',
        ]);

        $result = $roleService->finalizeManagerActivation($manager, $request, $manager->user);
        if (! $result['success']) {
            return view('entities.manager-confirmation-error', [
                'message' => $result['message'],
            ]);
        }

        $manager->refresh()->load('entity');

        return view('entities.manager-confirmation-success', [
            'message' => '¡Invitación aceptada correctamente! Ya puedes iniciar sesión y gestionar la entidad.',
            'type' => 'accept',
            'manager' => $manager,
        ]);
    }

    /**
     * Procesar aceptación: guardar contraseña y activar gestor.
     */
    public function confirmManagerAcceptStore(Request $request, string $token)
    {
        $roleService = app(RoleLegalAcceptanceService::class);
        $manager = $roleService->findManagerByToken($token);

        if (! $manager || ! $manager->user) {
            return view('entities.manager-confirmation-error', [
                'message' => 'El enlace de confirmación no es válido o ya ha sido utilizado.',
            ]);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'last_name2' => 'nullable|string|max:255',
            'birthday' => ValidCalendarDate::birthday(false),
            'phone' => 'nullable|string|max:20',
            'billing_iban' => 'nullable|string|max:34',
            'terms_accepted' => 'accepted',
        ], [
            'terms_accepted.accepted' => 'Debe aceptar las condiciones de uso para continuar.',
        ]);

        if ($manager->requires_password_setup) {
            $request->validate([
                'password' => 'required|string|min:8|confirmed',
            ], [
                'password.required' => 'Indique una contraseña.',
                'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
                'password.confirmed' => 'La confirmación de la contraseña no coincide.',
            ]);
        }

        DB::transaction(function () use ($manager, $request) {
            $manager->user->update([
                'name' => $request->input('name'),
                'last_name' => $request->input('last_name'),
                'last_name2' => $request->input('last_name2'),
                'birthday' => $request->input('birthday') ?: null,
                'phone' => $request->input('phone') ?: null,
            ]);

            if ($manager->requires_password_setup) {
                $manager->user->update([
                    'password' => $request->input('password'),
                ]);
            }
        });

        $manager->loadMissing('entity');
        if (($manager->is_primary || $manager->pending_primary)
            && $manager->entity
            && $manager->entity->contract_status === Entity::CONTRACT_PENDING) {
            return view('contracts.administration-result', [
                'success' => false,
                'title' => 'Contrato pendiente de firma',
                'message' => 'El representante autorizado debe firmar primero el contrato marco. Cuando esté firmado, podrá aceptar el cargo.',
            ]);
        }

        $result = $roleService->finalizeManagerActivation($manager, $request, $manager->user);
        if (! $result['success']) {
            return view('entities.manager-confirmation-error', [
                'message' => $result['message'],
            ]);
        }

        $manager->refresh()->load('entity');

        return view('entities.manager-confirmation-success', [
            'message' => $manager->requires_password_setup
                ? '¡Invitación aceptada! Ya puede iniciar sesión en el panel con su email y la contraseña indicada.'
                : '¡Invitación aceptada correctamente! Ya puede iniciar sesión y gestionar la entidad.',
            'type' => 'accept',
            'manager' => $manager,
        ]);
    }

    /**
     * Página de confirmación del rechazo (el enlace del email es GET y los escáneres de correo lo abren solos;
     * el rechazo real se envía por POST a confirmManagerRespond).
     */
    public function confirmManagerReject(string $token)
    {
        $roleService = app(RoleLegalAcceptanceService::class);
        $manager = $roleService->findManagerByToken($token);

        if (! $manager) {
            return view('entities.manager-confirmation-error', [
                'message' => 'El enlace de confirmación no es válido o ya ha sido utilizado.',
            ]);
        }

        $manager->loadMissing('entity');

        return view('public.confirm-reject', [
            'title' => 'Rechazar invitación de gestor',
            'message' => '¿Seguro que quieres rechazar la invitación como gestor'.($manager->entity ? ' de '.$manager->entity->name : '').'?',
            'action' => route('entity-managers.confirm-respond', ['token' => $token]),
            'fields' => ['action' => 'reject'],
        ]);
    }

    /**
     * Eliminar un gestor (manager) de una entidad.
     * Solo elimina la relación manager-entity, NO elimina el usuario (salvo cuentas creadas solo para la invitación).
     * No se puede eliminar el gestor principal activo si es el único gestor.
     * Los gestores con invitación rechazada sí se pueden eliminar aunque sean el único / principal.
     */
    public function destroy_manager($entity_id, $manager_id)
    {
        $entity = Entity::forUser(auth()->user())->findOrFail($entity_id);
        if (! $this->canManageSecondaryManagers($entity)) {
            return redirect()->route('entities.show', $entity_id)
                ->with('error', 'Solo la administración o el gestor responsable aceptado pueden gestionar gestores de la entidad.');
        }

        $manager = Manager::where('id', $manager_id)
            ->where('entity_id', $entity_id)
            ->firstOrFail();

        $manager->load('user');
        if ($manager->user && $manager->user->panel_account_type === 'entity'
            && (int) $manager->user->panel_account_id === (int) $entity_id) {
            return redirect()->route('entities.show', $entity_id)
                ->with('error', 'No se puede eliminar la cuenta de acceso al panel de la entidad.');
        }

        $isRejectedInvitation = $manager->isInvitationRejected();

        // Verificar que no se está eliminando el gestor principal activo si es el único
        if ($manager->is_primary && ! $isRejectedInvitation) {
            $totalManagers = Manager::where('entity_id', $entity_id)
                ->notInvitationRejected()
                ->count();

            if ($totalManagers <= 1) {
                return redirect()->route('entities.show', $entity_id)
                    ->with('error', 'No se puede eliminar el gestor principal. Debe haber al menos otro gestor disponible antes de eliminar el principal.');
            }

            $otherManagers = Manager::where('entity_id', $entity_id)
                ->where('id', '!=', $manager_id)
                ->notInvitationRejected()
                ->count();

            if ($otherManagers < 1) {
                return redirect()->route('entities.show', $entity_id)
                    ->with('error', 'No se puede eliminar el gestor principal. Debe asignar primero otro gestor como principal antes de eliminar este.');
            }
        }

        $userCreatedForInvitation = (bool) $manager->user_created_for_invitation;
        $invitedUser = $manager->user;
        $managerId = $manager->id;

        $manager->delete();

        if ($userCreatedForInvitation && $invitedUser) {
            $this->cleanupInvitationOnlyManagerUser($invitedUser, $managerId);
        }

        return redirect()->route('entities.show', $entity_id)
            ->with('success', $isRejectedInvitation
                ? 'Invitación rechazada eliminada. Ya puede invitar a otra persona.'
                : 'Gestor eliminado correctamente.');
    }

    /**
     * Eliminar una invitación pendiente (email sin cuenta), p. ej. tras un rechazo.
     */
    public function destroy_pending_manager_invitation(Request $request)
    {
        $request->validate([
            'entity_id' => 'required|integer|exists:entities,id',
            'pending_invitation_id' => 'required|integer|exists:pending_entity_manager_invitations,id',
        ]);

        $entity = Entity::forUser(auth()->user())->findOrFail($request->entity_id);
        if (! $this->canManageSecondaryManagers($entity)) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'Solo la administración o el gestor responsable aceptado pueden gestionar gestores de la entidad.');
        }

        PendingEntityManagerInvitation::ensureRejectedAtColumn();

        $pending = PendingEntityManagerInvitation::query()
            ->where('entity_id', $entity->id)
            ->findOrFail((int) $request->pending_invitation_id);

        $email = $pending->email;
        $pending->delete();

        return redirect()->route('entities.show', $entity->id)
            ->with('success', 'Invitación eliminada ('.$email.'). Ya puede invitar a otra persona.');
    }

    /**
     * Borra el usuario solo si se creó para la invitación y no tiene otros vínculos.
     */
    private function cleanupInvitationOnlyManagerUser(User $user, int $exceptManagerId): void
    {
        if ($user->isPanelAccount()) {
            return;
        }

        $hasOtherManagers = Manager::query()
            ->where('user_id', $user->id)
            ->where('id', '!=', $exceptManagerId)
            ->exists();

        if ($hasOtherManagers) {
            return;
        }

        if (\App\Models\Seller::query()->where('user_id', $user->id)->exists()) {
            return;
        }

        $user->delete();
    }

    /**
     * Cambiar estado (Activo/Inactivo/Pendiente) de la entidad vía AJAX.
     */
    public function toggleStatus(Request $request, Entity $entity)
    {
        // Verificar permisos
        $entity = Entity::forUser(auth()->user())->findOrFail($entity->id);
        $user = auth()->user();
        if (! $user || (! $user->isSuperAdmin() && ! $user->isAdministration())) {
            return response()->json([
                'success' => false,
                'message' => 'Solo administración o superadmin pueden cambiar el estado de la entidad.',
            ], 403);
        }

        // Determinar el nuevo estado según el estado actual
        $currentStatus = $entity->status;

        // Lógica de toggle: null/-1 (Pendiente) -> 1 (Activo), 1 (Activo) -> 0 (Inactivo), 0 (Inactivo) -> 1 (Activo)
        $newStatus = match ($currentStatus) {
            null, -1 => 1,  // Pendiente -> Activo
            1 => 0,         // Activo -> Inactivo
            0 => 1,         // Inactivo -> Activo
            default => 1
        };

        $entity->update(['status' => $newStatus]);

        // Obtener texto y clase del nuevo estado
        $statusValue = $entity->fresh()->status;
        if ($statusValue === null || $statusValue === -1) {
            $statusText = 'Pendiente';
            $statusClass = 'secondary';
        } elseif ($statusValue == 1) {
            $statusText = 'Activo';
            $statusClass = 'success';
        } else {
            $statusText = 'Inactivo';
            $statusClass = 'danger';
        }

        return response()->json([
            'success' => true,
            'status' => $newStatus,
            'status_text' => $statusText,
            'status_class' => $statusClass,
        ]);
    }

    /**
     * Verificar si el email ya está en uso en entidades (para validación AJAX)
     */
    public function checkEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'exclude_id' => 'nullable|integer',
        ]);

        $excludeEntityId = $request->exclude_id ? (int) $request->exclude_id : null;
        $panelUserId = null;
        if ($excludeEntityId) {
            $panelUserId = User::query()
                ->where('panel_account_type', 'entity')
                ->where('panel_account_id', $excludeEntityId)
                ->value('id');
        }

        $exists = ContactEmailRegistry::isPanelAuthTaken(
            $request->email,
            $panelUserId ? (int) $panelUserId : null,
            null,
            $excludeEntityId
        );

        return response()->json([
            'exists' => $exists,
            'message' => $exists
                ? 'Este correo ya está en uso como acceso al panel de otra administración o entidad'
                : null,
        ]);
    }


    /**
     * Invitación pendiente en el alta de entidad (gestor principal; correo tras firma).
     */
    private function invitePendingManagerByEmailOnCreate(Request $request, Entity $entity): \Illuminate\Http\RedirectResponse
    {
        $email = PendingEntityManagerInvitation::normalizeEmail((string) $request->pending_invite_email);

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->whereNotNull('panel_account_type')->exists()) {
            return redirect()->route('entities.add-manager')
                ->with('error', 'Ese email corresponde a una cuenta de acceso al panel y no puede invitarse como gestor.');
        }

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            return redirect()->route('entities.add-manager')
                ->with('error', 'Ese email ya está registrado. Use “Invitar gestor” cuando haya coincidencia.');
        }

        PendingEntityManagerInvitation::storeInvitation($entity->id, $email, [
            'is_primary' => true,
            'permission_sellers' => true,
            'permission_design' => true,
            'permission_statistics' => true,
            'permission_payments' => true,
        ])->update(['confirmation_sent_at' => null]);

        $this->forgetWizardSession($request);

        if (session('entity_contract_mail_sent') === false) {
            return redirect()->route('entities.show', $entity->id)
                ->with(
                    'error',
                    'Entidad creada, pero no se pudo enviar el email de firma del contrato (fallo SMTP). Usa «Reenviar email de firma» en esta ficha.'
                );
        }

        return redirect()->route('entities.index')
            ->with(
                'success',
                'Entidad creada. Se ha enviado el contrato marco al email del firmante. Cuando el firmante lo autorice, el futuro gestor recibirá el correo para aceptar el cargo.'
            );
    }

    private function resolveWizardEntity(Request $request): ?Entity
    {
        $id = (int) ($request->session()->get('wizard_entity_id')
            ?? data_get($request->session()->get('entity_information'), 'id', 0));
        if ($id <= 0) {
            return null;
        }

        // Una entidad que ya tiene gestor (distinto de su propia cuenta de panel) o invitación
        // dejó de ser borrador del asistente: reutilizarla sobrescribiría una entidad ya dada de alta.
        $entity = Entity::forUser(auth()->user())
            ->whereKey($id)
            ->whereDoesntHave('managers', function ($managers) use ($id) {
                $managers->whereHas('user', function ($user) use ($id) {
                    $user->where(function ($q) use ($id) {
                        $q->whereNull('panel_account_type')
                            ->orWhere('panel_account_type', '!=', 'entity')
                            ->orWhere('panel_account_id', '!=', $id);
                    });
                });
            })
            ->whereDoesntHave('pendingManagerInvitations')
            ->first();

        if (! $entity) {
            $request->session()->forget(['wizard_entity_id', 'entity_information.id']);
        }

        return $entity;
    }

    private function resolveOrCreateWizardEntity(Request $request, $administration, array $entityInformation): Entity
    {
        return DB::transaction(function () use ($request, $administration, $entityInformation) {
            $existing = $this->resolveWizardEntity($request);
            if ($existing) {
                $entity = app(EntityPanelAccessService::class)
                    ->updateWizardEntity($existing, $administration, $entityInformation);
                if (! $entity->contract_reference) {
                    $entity = app(EntityContractService::class)->initializeForNewEntity($entity);
                }
                $request->session()->put('wizard_entity_id', $entity->id);

                return $entity;
            }

            $entity = app(EntityPanelAccessService::class)
                ->createEntityWithPanelAccess($administration, $entityInformation);
            $entity = app(EntityContractService::class)->initializeForNewEntity($entity);
            $request->session()->put('wizard_entity_id', $entity->id);
            $info = $entityInformation;
            $info['id'] = $entity->id;
            $request->session()->put('entity_information', $info);

            return $entity;
        });
    }

    private function forgetWizardSession(Request $request): void
    {
        $request->session()->forget([
            'selected_administration',
            'selected_administration_id',
            'entity_information',
            'entity_manager',
            'wizard_entity_id',
        ]);
    }

    /**
     * Invitar por email cuando el usuario aún no existe (registro + observer + correo de aceptación).
     */
    private function invitePendingManagerByEmail(Request $request, Entity $entity): \Illuminate\Http\RedirectResponse
    {
        $email = PendingEntityManagerInvitation::normalizeEmail((string) $request->pending_invite_email);

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->whereNotNull('panel_account_type')->exists()) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'Ese email corresponde a una cuenta de acceso al panel y no puede invitarse como gestor.');
        }

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'Ese email ya está registrado. Use la búsqueda de invitación cuando aparezca la coincidencia.');
        }

        $needsPrimary = $this->entityNeedsPrimaryGestor($entity);
        $deferPrimaryInvite = $needsPrimary
            && $entity->contract_status !== Entity::CONTRACT_SIGNED;

        $pending = PendingEntityManagerInvitation::storeInvitation($entity->id, $email, [
            'is_primary' => $needsPrimary,
            'permission_sellers' => $needsPrimary ? true : $request->boolean('permission_sellers'),
            'permission_design' => $needsPrimary ? true : $request->boolean('permission_design'),
            'permission_statistics' => $needsPrimary ? true : $request->boolean('permission_statistics'),
            'permission_payments' => $needsPrimary ? true : $request->boolean('permission_payments'),
        ]);

        if ($deferPrimaryInvite) {
            $pending->update(['confirmation_sent_at' => null]);

            return redirect()->route('entities.show', $entity->id)
                ->with(
                    'success',
                    'Gestor responsable designado. Recibirá el correo para aceptar el cargo cuando el firmante autorice el contrato marco.'
                );
        }

        try {
            app(CommunicationEmailService::class)->sendAndLog(
                recipientEmail: $email,
                recipientRole: 'gestor_entidad',
                recipientUser: null,
                messageType: 'entity_manager_preregister_invitation',
                templateKey: null,
                mailClass: EntityManagerPreregisterInviteMail::class,
                mailPayload: [
                    'entity_id' => $entity->id,
                    'pending_invitation_id' => $pending->id,
                ],
                context: ['entity_id' => $entity->id],
            );
        } catch (\Throwable $e) {
            \Log::warning('Fallo enviando invitación pre-registro gestor: '.$e->getMessage());
        }

        return redirect()->route('entities.show', $entity->id)
            ->with(
                'success',
                $needsPrimary
                    ? 'Invitación de gestor responsable enviada. El destinatario recibirá un correo para aceptar o rechazar.'
                    : 'Invitación enviada. El destinatario recibirá un correo para aceptar (registro) o rechazar la invitación.'
            );
    }

    /**
     * True si la entidad aún no tiene gestor principal ni invitación pendiente de principal.
     */
    private function entityNeedsPrimaryGestor(Entity $entity): bool
    {
        $hasPrimary = Manager::query()
            ->where('entity_id', $entity->id)
            ->where('is_primary', true)
            ->notInvitationRejected()
            ->whereDoesntHave('user', fn ($q) => $q
                ->where('panel_account_type', 'entity')
                ->where('panel_account_id', $entity->id))
            ->exists();

        if ($hasPrimary) {
            return false;
        }

        PendingEntityManagerInvitation::ensureRejectedAtColumn();

        return ! PendingEntityManagerInvitation::query()
            ->where('entity_id', $entity->id)
            ->where('is_primary', true)
            ->whereNull('rejected_at')
            ->exists();
    }

    /**
     * Reenviar email de firma del contrato marco al email de la entidad.
     */
    public function resendContract(Entity $entity)
    {
        $entity = Entity::forUser(auth()->user())->findOrFail($entity->id);
        $this->assertCanEditEntityData();

        if ($entity->hasSignedFrameworkContract()) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'El contrato marco ya está firmado.');
        }

        try {
            app(EntityContractService::class)->sendSigningInvitation($entity);
        } catch (\Throwable $e) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', $e->getMessage());
        }

        return redirect()->route('entities.show', $entity->id)
            ->with('success', 'Se ha reenviado el email de firma del contrato marco a '.($entity->signer_email ?: $entity->email).'.');
    }

    /**
     * Editar datos del firmante autorizado (solo si el contrato marco no está firmado).
     */
    public function edit_signer($id)
    {
        $this->assertCanEditEntityData();

        $entity = Entity::forUser(auth()->user())->findOrFail($id);

        if ($entity->hasSignedFrameworkContract()) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'El contrato marco ya está firmado; no se pueden modificar los datos del firmante.');
        }

        return view('entities.edit_signer', compact('entity'));
    }

    /**
     * Actualizar firmante/tipo de cliente y, si se marca, reenviar el email de firma.
     */
    public function update_signer(Request $request, $id)
    {
        $this->assertCanEditEntityData();

        $entity = Entity::forUser(auth()->user())->findOrFail($id);

        if ($entity->hasSignedFrameworkContract()) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'El contrato marco ya está firmado; no se pueden modificar los datos del firmante.');
        }

        $validated = $request->validate([
            'client_type' => 'required|in:legal_entity,natural_organizer',
            'signer_name' => 'required|string|max:255',
            'signer_last_name' => 'required|string|max:255',
            'signer_last_name2' => 'nullable|string|max:255',
            'signer_nif' => ['required', 'string', 'max:20', new \App\Rules\SpanishDocument],
            'signer_email' => 'required|email|max:255',
            'signer_birthday' => ValidCalendarDate::birthday(false),
            'signer_is_primary_manager' => 'nullable|boolean',
            'resend_contract' => 'nullable|boolean',
        ], [
            'signer_name.required' => 'Indique el nombre del firmante autorizado.',
            'signer_last_name.required' => 'Indique el primer apellido del firmante autorizado.',
            'signer_nif.required' => 'Indique el DNI/NIE del firmante autorizado.',
            'signer_email.required' => 'Indique el email del firmante autorizado para enviar el contrato.',
            'signer_email.email' => 'El email del firmante autorizado no es válido.',
        ]);

        $isNatural = ($validated['client_type'] ?? '') === Entity::CLIENT_TYPE_NATURAL_ORGANIZER;
        $validated['signer_is_primary_manager'] = $isNatural ? true : $request->boolean('signer_is_primary_manager');
        $validated['signer_birthday'] = $validated['signer_birthday'] ?? null;
        $shouldResend = $request->boolean('resend_contract', true);

        unset($validated['resend_contract']);

        $entity->update($validated);
        $entity->refresh();

        if (! $shouldResend) {
            return redirect()->route('entities.show', $entity->id)
                ->with('success', 'Datos del firmante actualizados. Recuerda reenviar el email de firma si el contrato sigue pendiente.');
        }

        try {
            app(EntityContractService::class)->sendSigningInvitation($entity);
        } catch (\Throwable $e) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'Firmante actualizado, pero no se pudo reenviar el contrato: '.$e->getMessage());
        }

        return redirect()->route('entities.show', $entity->id)
            ->with(
                'success',
                'Firmante actualizado. Se ha reenviado el email de firma a '.$entity->signer_email.' (el enlace anterior deja de ser válido).'
            );
    }

    /**
     * Reenviar invitación a gestor (Manager pendiente) o invitación pre-registro (email sin cuenta).
     */
    public function resend_manager_invitation(Request $request)
    {
        $request->validate([
            'entity_id' => 'required|integer|exists:entities,id',
            'manager_id' => 'nullable|integer|exists:managers,id',
            'pending_invitation_id' => 'nullable|integer|exists:pending_entity_manager_invitations,id',
        ]);

        if (! $request->filled('manager_id') && ! $request->filled('pending_invitation_id')) {
            return redirect()->back()->with('error', 'Indique el gestor o la invitación a reenviar.');
        }

        $entity = Entity::forUser(auth()->user())->findOrFail($request->entity_id);
        if (! $this->canResendManagerInvitation($entity)) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'No tienes permiso para reenviar invitaciones de gestores de esta entidad.');
        }

        if ($request->filled('pending_invitation_id')) {
            return $this->resendPendingEmailInvitation($entity, (int) $request->pending_invitation_id);
        }

        return $this->resendExistingManagerInvitation($entity, (int) $request->manager_id);
    }

    private function resendExistingManagerInvitation(Entity $entity, int $managerId): \Illuminate\Http\RedirectResponse
    {
        $manager = Manager::with('user')
            ->where('entity_id', $entity->id)
            ->findOrFail($managerId);

        if (! $manager->isPendingActivation() && ! $manager->isInvitationRejected()) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'Este gestor ya no está pendiente de aceptación; no hay invitación que reenviar.');
        }

        if (($manager->is_primary || $manager->pending_primary)
            && $entity->contract_status === Entity::CONTRACT_PENDING) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'No se puede reenviar la invitación del gestor responsable hasta que el representante autorizado firme el contrato marco.');
        }

        $user = $manager->user;
        if (! $user || empty($user->email)) {
            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'El gestor no tiene email para reenviar la invitación.');
        }

        $manager->status = null;
        $manager->confirmation_token = Str::random(64);
        $manager->confirmation_sent_at = now();
        $manager->save();

        try {
            app(CommunicationEmailService::class)->sendAndLog(
                recipientEmail: (string) $user->email,
                recipientRole: 'gestor_entidad',
                recipientUser: $user,
                messageType: 'entity_manager_invitation',
                templateKey: null,
                mailClass: EntityManagerInvitationMail::class,
                mailPayload: [
                    'entity_id' => $entity->id,
                    'user_id' => $user->id,
                    'manager_id' => $manager->id,
                    'is_primary' => (bool) $manager->is_primary,
                    'pending_primary' => (bool) $manager->pending_primary,
                    'manager_name' => trim(($user->name ?? '').' '.($user->last_name ?? '')),
                ],
                context: ['entity_id' => $entity->id],
            );
        } catch (\Throwable $e) {
            \Log::warning('Fallo reenviando invitación a gestor: '.$e->getMessage());

            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'No se pudo reenviar la invitación. Inténtalo de nuevo.');
        }

        return redirect()->route('entities.show', $entity->id)
            ->with('success', 'Invitación reenviada a '.$user->email.'.');
    }

    private function resendPendingEmailInvitation(Entity $entity, int $pendingId): \Illuminate\Http\RedirectResponse
    {
        PendingEntityManagerInvitation::ensureRejectedAtColumn();

        $pending = PendingEntityManagerInvitation::query()
            ->where('entity_id', $entity->id)
            ->findOrFail($pendingId);

        $pending->confirmation_token = PendingEntityManagerInvitation::issueToken();
        $pending->confirmation_sent_at = now();
        $pending->rejected_at = null;
        $pending->save();

        $email = PendingEntityManagerInvitation::normalizeEmail((string) $pending->email);

        try {
            app(CommunicationEmailService::class)->sendAndLog(
                recipientEmail: $email,
                recipientRole: 'gestor_entidad',
                recipientUser: null,
                messageType: 'entity_manager_preregister_invitation',
                templateKey: null,
                mailClass: EntityManagerPreregisterInviteMail::class,
                mailPayload: [
                    'entity_id' => $entity->id,
                    'pending_invitation_id' => $pending->id,
                ],
                context: ['entity_id' => $entity->id],
            );
        } catch (\Throwable $e) {
            \Log::warning('Fallo reenviando invitación pre-registro gestor: '.$e->getMessage());

            return redirect()->route('entities.show', $entity->id)
                ->with('error', 'No se pudo reenviar la invitación. Inténtalo de nuevo.');
        }

        return redirect()->route('entities.show', $entity->id)
            ->with('success', 'Invitación reenviada a '.$email.'.');
    }

    /**
     * Reenvío de invitaciones: superadmin, administración o gestor responsable aceptado.
     */
    private function canResendManagerInvitation(Entity $entity): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isAdministration()) {
            return true;
        }

        return $this->canManageSecondaryManagers($entity);
    }

    /**
     * Gestión de gestores secundarios: superadmin, administración con acceso o gestor principal aceptado.
     */
    private function canManageSecondaryManagers(Entity $entity): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->isAdministration() && $user->canAccessEntity((int) $entity->id)) {
            return true;
        }

        return $user->isPrimaryAcceptedManagerForEntity((int) $entity->id);
    }

    private function assertCanEditEntityData(): void
    {
        $user = auth()->user();
        if (! $user || (! $user->isSuperAdmin() && ! $user->isAdministration())) {
            abort(403, 'No tienes permiso para editar los datos de la entidad.');
        }
    }

    /**
     * Guardar preferencia del usuario para no mostrar el modal de switches comerciales al guardar entidad.
     */
    public function dismissBillingSwitchesModal(Request $request)
    {
        $this->assertCanEditEntityData();

        $user = auth()->user();
        if ($request->boolean('hide')) {
            $user->hide_entity_billing_switches_modal = true;
            $user->save();
        }

        return response()->json(['success' => true]);
    }

    // Modificar esta funcion para acceder tanto con email como con usuario
    private function resolveWizardAdministration(): ?Administration
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        $session = session('selected_administration');
        $id = null;
        if ($session) {
            $id = is_object($session) ? ($session->id ?? null) : ($session['id'] ?? null);
        }
        if (! $id) {
            $id = session('selected_administration_id');
        }

        if ($id) {
            $administration = Administration::with('manager.user')
                ->forUser($user)
                ->find($id);

            if ($administration && $user->canAccessAdministration((int) $administration->id)) {
                session([
                    'selected_administration_id' => (int) $administration->id,
                    'selected_administration' => $administration,
                ]);

                return $administration;
            }
        }

        $administration = PanelSelectionResolver::resolveAdministration($user);
        if (! $administration) {
            return null;
        }

        $administration->loadMissing('manager.user');
        session([
            'selected_administration_id' => (int) $administration->id,
            'selected_administration' => $administration,
        ]);

        return $administration;
    }
}
