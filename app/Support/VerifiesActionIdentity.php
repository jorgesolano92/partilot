<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

trait VerifiesActionIdentity
{
    /**
     * Si la petición incluye `verification_method`, valida contraseña o confirmación biométrica.
     */
    protected function verifyActionIdentityIfPresent(Request $request, User $user): ?JsonResponse
    {
        $method = (string) $request->input('verification_method', '');
        if ($method === '') {
            return null;
        }

        if ($method === 'password') {
            $password = (string) $request->input('password', '');
            if ($password === '' || ! Hash::check($password, (string) $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'La contraseña introducida no es correcta.',
                ], 422);
            }

            return null;
        }

        if ($method === 'biometric') {
            if (! $request->boolean('biometric_confirmed')) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se ha podido verificar tu identidad biométrica.',
                ], 422);
            }

            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Método de verificación no válido.',
        ], 422);
    }
}
