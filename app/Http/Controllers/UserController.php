<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\ValidCalendarDate;
use App\Models\Seller;
use App\Models\Manager;
use App\Http\Controllers\ParticipationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserController extends Controller
{
    /**
     * Solo super_admin puede acceder al módulo de usuarios.
     */
    private function authorizeUsersModule(): void
    {
        $auth = auth()->user();
        if (! $auth || ! $auth->isSuperAdmin()) {
            abort(403, 'El módulo de usuarios solo está disponible para el superadministrador de Partilot.');
        }
    }

    private function existingEmailMessage(string $email): string
    {
        $existing = $email !== '' ? User::where('email', $email)->first() : null;
        if ($existing && $existing->managers()->exists()) {
            return 'Este usuario ya fue registrado automáticamente al dar de alta la entidad o administración como gestor. Revise su correo o solicite el reenvío de credenciales desde la ficha correspondiente.';
        }
        if ($existing && $existing->sellers()->exists()) {
            return 'Este email ya pertenece a un vendedor registrado en Partilot.';
        }

        return 'Ya existe un usuario registrado con este email.';
    }

    /**
     * Perfil administración (no superadmin): solo usuarios de su red (gestores/vendedores).
     * @deprecated La administración ya no accede al módulo de usuarios.
     */
    private function authorizeUserVisibleToAdministration(User $user): void
    {
        $this->authorizeUsersModule();

        $auth = auth()->user();
        if ($auth && $auth->isAdministration() && ! $auth->isSuperAdmin() && ! $user->isAccessibleToAdministrationViewer($auth)) {
            abort(403, 'No autorizado.');
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $this->authorizeUsersModule();

        $query = User::query()
            ->whereNull('panel_account_type')
            ->excludingAdministrationContactRecords()
            ->orderByDesc('created_at');
        $auth = auth()->user();
        if ($auth && $auth->isAdministration() && ! $auth->isSuperAdmin()) {
            $query->forAdministrationScopedViewer($auth);
        }
        $users = $query->get();

        return view('users.index', compact('users'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $this->authorizeUsersModule();
        return view('users.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->authorizeUsersModule();

        $request->validate([
            'name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'last_name2' => 'nullable|string|max:255',
            'nif_cif' => ['required', 'string', 'max:20', new \App\Rules\SpanishDocument, new \App\Rules\UserNif],
            'birthday' => ValidCalendarDate::birthday(),
            'email' => 'required|email|unique:users',
            'phone' => 'required|string|max:20',
            'password' => 'required|string|min:8',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ], [
            'email.unique' => $this->existingEmailMessage((string) $request->input('email')),
        ]);

        try {
            DB::beginTransaction();

            // Procesar imagen si se subió
            $imagePath = null;
            if ($request->hasFile('image')) {
                $imagePath = $request->file('image')->store('users', 'public');
            }

            // Crear usuario con rol 'client' por defecto
            // Si hay vendedores pendientes con este email, el UserObserver cambiará el rol a 'seller'
            $user = User::create([
                'name' => $request->name,
                'last_name' => $request->last_name,
                'last_name2' => $request->last_name2,
                'nif_cif' => $request->nif_cif,
                'birthday' => $request->birthday,
                'email' => $request->email,
                'phone' => $request->phone,
                'password' => Hash::make($request->password),
                'image' => $imagePath,
                'status' => true,
                'role' => User::ROLE_CLIENT, // Rol por defecto: cliente
            ]);

            // El UserObserver se encargará de vincular vendedores automáticamente
            Log::info("Usuario creado: {$user->id} - {$user->email}");

            DB::commit();

            return redirect()->route('users.show', $user->id)
                ->with('success', 'Usuario creado exitosamente.');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error al crear usuario: " . $e->getMessage());
            
            return back()->withInput()
                ->with('error', 'Error al crear el usuario. Por favor, inténtalo de nuevo.');
        }
    }

    /**
     * Display the specified resource.
     * Acepta ?tab=cartera|historial para abrir directamente en esa pestaña.
     */
    public function show(Request $request, User $user)
    {
        $this->authorizeUserVisibleToAdministration($user);
        $tab = $request->query('tab');
        return view('users.show', compact('user', 'tab'));
    }

    /**
     * Cartera del usuario: participaciones en cartera (propias + recibidas como regalo).
     */
    public function wallet(User $user)
    {
        $this->authorizeUserVisibleToAdministration($user);
        $participationController = app(ParticipationController::class);
        $items = $participationController->getWalletDataForUser($user);
        return view('users.wallet', compact('user', 'items'));
    }

    /**
     * Historial del usuario: digitalizaciones, regalos, cobros, donaciones.
     */
    public function history(User $user)
    {
        $this->authorizeUserVisibleToAdministration($user);
        $participationController = app(ParticipationController::class);
        $historial = $participationController->getHistorialDataForUser($user);
        return view('users.history', compact('user', 'historial'));
    }

    /**
     * Cambiar estado (Activo/Bloqueado) del usuario vía AJAX.
     */
    public function toggleStatus(Request $request, User $user)
    {
        $this->authorizeUserVisibleToAdministration($user);
        $user->update(['status' => !$user->status]);
        return response()->json([
            'success' => true,
            'status' => (bool) $user->fresh()->status,
            'status_text' => $user->status ? 'Activo' : 'Bloqueado',
            'status_class' => $user->status ? 'success' : 'danger',
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $user)
    {
        $this->authorizeUserVisibleToAdministration($user);
        return view('users.edit', compact('user'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, User $user)
    {
        $this->authorizeUserVisibleToAdministration($user);
        $request->validate([
            'name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'last_name2' => 'nullable|string|max:255',
            'nif_cif' => ['required', 'string', 'max:20', new \App\Rules\SpanishDocument, new \App\Rules\UserNif($user->id)],
            'birthday' => ValidCalendarDate::birthday(),
            'email' => 'required|email|unique:users,email,' . $user->id,
            'phone' => 'required|string|max:20',
            'password' => 'nullable|string|min:8',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        try {
            DB::beginTransaction();

            // Procesar imagen si se subió
            $imagePath = $user->image;
            if ($request->hasFile('image')) {
                // Eliminar imagen anterior si existe
                if ($user->image && Storage::disk('public')->exists($user->image)) {
                    Storage::disk('public')->delete($user->image);
                }
                $imagePath = $request->file('image')->store('users', 'public');
            }

            // Preparar datos de actualización
            $updateData = [
                'name' => $request->name,
                'last_name' => $request->last_name,
                'last_name2' => $request->last_name2,
                'nif_cif' => $request->nif_cif,
                'birthday' => $request->birthday,
                'email' => $request->email,
                'phone' => $request->phone,
                'image' => $imagePath,
            ];

            // Actualizar contraseña solo si se proporcionó
            if ($request->filled('password')) {
                $updateData['password'] = Hash::make($request->password);
            }

            $user->update($updateData);

            // Actualizar vendedores vinculados si el email cambió
            if ($request->email !== $user->getOriginal('email')) {
                $this->updateLinkedSellers($user);
            }

            DB::commit();

            return redirect()->route('users.show', $user->id)
                ->with('success', 'Usuario actualizado exitosamente.');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error al actualizar usuario: " . $e->getMessage());
            
            return back()->withInput()
                ->with('error', 'Error al actualizar el usuario. Por favor, inténtalo de nuevo.');
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(User $user)
    {
        $this->authorizeUserVisibleToAdministration($user);
        if ($user->isPanelAccount()) {
            return back()->with('error', 'No se puede eliminar una cuenta de acceso al panel (administración o entidad).');
        }

        try {
            DB::beginTransaction();

            // Eliminar imagen si existe
            if ($user->image && Storage::disk('public')->exists($user->image)) {
                Storage::disk('public')->delete($user->image);
            }

            // Eliminar vendedores relacionados
            $sellers = Seller::where('user_id', $user->id)->get();
            foreach ($sellers as $seller) {
                // Eliminar relaciones many-to-many antes de eliminar el seller
                $seller->entities()->detach();
                $seller->groups()->detach();
                $seller->delete();
            }

            // Eliminar gestores relacionados
            Manager::where('user_id', $user->id)->delete();

            // Eliminar el usuario
            $user->delete();

            DB::commit();

            return redirect()->route('users.index')
                ->with('success', 'Usuario eliminado exitosamente.');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error al eliminar usuario: " . $e->getMessage());
            
            return back()->with('error', 'Error al eliminar el usuario. Por favor, inténtalo de nuevo.');
        }
    }

    /**
     * Obtener datos para DataTable
     */
    public function data(Request $request)
    {
        $this->authorizeUsersModule();

        $query = User::query()
            ->whereNull('panel_account_type')
            ->excludingAdministrationContactRecords();
        $auth = auth()->user();
        if ($auth && $auth->isAdministration() && ! $auth->isSuperAdmin()) {
            $query->forAdministrationScopedViewer($auth);
        }

        // Aplicar filtros
        if ($request->filled('entity')) {
            // Filtrar por entidad a través de vendedores vinculados
            $query->whereHas('sellers', function($q) use ($request) {
                $q->where('entity_id', $request->entity);
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return datatables($query)
            ->addColumn('pending_amount', function($user) {
                // Calcular importe pendiente (implementar lógica según necesidades)
                return 0.00;
            })
            ->addColumn('actions', function($user) {
                return view('users.actions', compact('user'))->render();
            })
            ->rawColumns(['actions'])
            ->make(true);
    }

    /**
     * API: Verificar si existe un usuario por email (para venta digital).
     * Solo vendedores. Devuelve exists y user_id si existe.
     */
    public function apiCheckUserExists(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        $user = User::where('email', $request->email)->first();
        return response()->json([
            'exists' => $user !== null,
            'user_id' => $user?->id,
            'can_offer_registration' => $user === null,
        ]);
    }

    /**
     * Verificar si el email ya está en uso en usuarios (para validación AJAX)
     */
    public function checkEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'exclude_id' => 'nullable|integer'
        ]);

        $query = User::where('email', $request->email);
        
        // Excluir el ID actual si se está editando
        if ($request->exclude_id) {
            $query->where('id', '!=', $request->exclude_id);
        }

        $exists = $query->exists();

        return response()->json([
            'exists' => $exists,
            'message' => $exists ? 'Este email ya está en uso por otro usuario' : null
        ]);
    }

    /**
     * Actualizar vendedores vinculados cuando cambia el email del usuario
     */
    private function updateLinkedSellers(User $user)
    {
        $linkedSellers = Seller::where('user_id', $user->id)->get();
        
        foreach ($linkedSellers as $seller) {
            $seller->update([
                'email' => $user->email,
                'name' => $user->name,
                'last_name' => $user->last_name,
                'last_name2' => $user->last_name2,
                'nif_cif' => $user->nif_cif,
                'birthday' => $user->birthday,
                'phone' => $user->phone,
                'image' => $user->image,
                'status' => $user->status,
            ]);
        }
        
        Log::info("Vendedores vinculados actualizados para usuario: {$user->id}");
    }

    /**
     * API: Obtener perfil del usuario autenticado
     */
    public function apiGetProfile(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'No autenticado'], 401);
        }

        return response()->json([
            'success' => true,
            'user' => $user,
        ]);
    }

    /**
     * API: Actualizar datos personales del usuario autenticado
     */
    public function apiUpdateProfile(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'No autenticado'], 401);
        }

        $validated = $request->validate([
            'name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'last_name2' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255|unique:users,email,' . $user->id,
            'phone' => 'nullable|string|max:32',
            'birthday' => 'nullable|string|max:32',
            'nif_cif' => empty($user->nif_cif)
                ? ['nullable', 'string', 'max:20', new \App\Rules\SpanishDocument, new \App\Rules\UserNif($user->id)]
                : 'nullable|string|max:20',
            'push_notifications' => 'nullable|boolean',
            'promo_campaigns' => 'nullable|boolean',
        ]);

        if (array_key_exists('name', $validated)) {
            $nameVal = trim((string) ($validated['name'] ?? ''));
            if ($nameVal !== '') {
                $user->name = $nameVal;
            }
        }
        if (array_key_exists('last_name', $validated)) {
            $user->last_name = $validated['last_name'] !== null ? trim($validated['last_name']) : null;
        }
        if (array_key_exists('last_name2', $validated)) {
            $user->last_name2 = $validated['last_name2'] !== null ? trim($validated['last_name2']) : null;
        }
        if (array_key_exists('email', $validated)) {
            $emailVal = trim((string) ($validated['email'] ?? ''));
            if ($emailVal !== '') {
                $user->email = $emailVal;
            }
        }
        if (array_key_exists('phone', $validated)) {
            $user->phone = $validated['phone'] !== null ? trim($validated['phone']) : null;
        }
        // La fecha de nacimiento solo se puede establecer si no existía previamente
        if (array_key_exists('birthday', $validated) && empty($user->birthday)) {
            $bday = trim((string) ($validated['birthday'] ?? ''));
            if ($bday !== '') {
                $user->birthday = $bday;
            }
        }
        // El NIF/NIE/DNI/CIF una vez introducido y validado no se puede modificar
        if (array_key_exists('nif_cif', $validated) && empty($user->nif_cif)) {
            $dni = strtoupper(trim((string) ($validated['nif_cif'] ?? '')));
            if ($dni !== '') {
                $user->nif_cif = $dni;
            }
        }
        if (array_key_exists('push_notifications', $validated) && $validated['push_notifications'] !== null) {
            $user->push_notifications = (bool) $validated['push_notifications'];
        }
        if (array_key_exists('promo_campaigns', $validated) && $validated['promo_campaigns'] !== null) {
            $user->promo_campaigns = (bool) $validated['promo_campaigns'];
        }

        $user->save();
        $this->updateLinkedSellers($user);

        return response()->json([
            'success' => true,
            'message' => 'Datos actualizados correctamente',
            'user' => $user->fresh(),
        ]);
    }

    /**
     * API: Subir avatar del usuario autenticado
     */
    public function apiUploadAvatar(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'No autenticado'], 401);
        }

        $request->validate([
            'avatar' => 'required|image|max:5120',
        ]);

        $path = $request->file('avatar')->store('users', 'public');
        $user->image = $path;
        $user->save();
        $this->updateLinkedSellers($user);

        return response()->json([
            'success' => true,
            'message' => 'Imagen actualizada correctamente',
            'user' => $user->fresh(),
        ]);
    }
}
