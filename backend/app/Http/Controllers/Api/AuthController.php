<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\M11\ResolverCapacidadesEfectivas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = \App\Models\User::query()->where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Credenciales inválidas.'],
            ]);
        }

        $token = $user->createToken('spa')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'nombre' => $user->name,
                'email' => $user->email,
                'rol' => $user->rol->value,
                'cargo' => $user->esDirectorio() ? 'Secretaría del Directorio' : 'Socio',
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    public function me(Request $request, ResolverCapacidadesEfectivas $capacidades)
    {
        $user = $request->user()->loadMissing('socio');
        $socio = $user->socio;

        return response()->json([
            'id' => $user->id,
            'nombre' => $user->name,
            'email' => $user->email,
            'rol' => $user->rol->value,
            'cargo' => $user->esDirectorio() ? 'Secretaría del Directorio' : 'Socio',
            'tiene_socio' => (bool) $socio,
            'fecha_ingreso' => $socio?->fecha_ingreso?->format('Y-m-d'),
            'fecha_habilitacion_beneficios' => $socio?->fecha_habilitacion_beneficios?->format('Y-m-d'),
            'capacidades_m11' => $capacidades->resolver($user)->toArray(),
        ]);
    }
}