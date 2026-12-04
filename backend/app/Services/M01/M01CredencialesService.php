<?php

namespace App\Services\M01;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class M01CredencialesService
{
    public const MENSAJE_PUBLICO = 'Credenciales inválidas.';

    public function autenticar(string $email, string $password): User
    {
        $user = User::query()->where('email', $email)->first();
        if ($user === null || ! Hash::check($password, $user->password)) {
            $this->rechazarPublico();
        }

        $estado = (string) ($user->m01_estado_cuenta ?? 'activa');
        if ($estado === 'invitada' || $estado === 'suspendida') {
            $this->rechazarPublico();
        }

        return $user;
    }

    private function rechazarPublico(): never
    {
        throw ValidationException::withMessages([
            'email' => [self::MENSAJE_PUBLICO],
        ]);
    }
}