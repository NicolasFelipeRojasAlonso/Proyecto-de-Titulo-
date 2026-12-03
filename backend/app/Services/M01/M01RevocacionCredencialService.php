<?php

namespace App\Services\M01;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class M01RevocacionCredencialService
{
    public function aplicarNuevaContrasena(User $user, string $nuevaContrasena, bool $verificarContacto = false): void
    {
        $datos = [
            'password' => Hash::make($nuevaContrasena),
            'm01_auth_version' => (int) ($user->m01_auth_version ?? 1) + 1,
        ];
        if ($verificarContacto) {
            $datos['email_verified_at'] = $user->email_verified_at ?? now('UTC');
        }

        $user->forceFill($datos)->save();
        $user->tokens()->delete();
    }

    public function invalidarEnlacesPendientes(User $user, ?string $exceptoProposito = null): void
    {
        $q = DB::table('m01_enlaces_acceso')
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->whereNull('revoked_at');
        if ($exceptoProposito !== null) {
            $q->where('proposito', '!=', $exceptoProposito);
        }
        $q->update(['revoked_at' => now('UTC'), 'updated_at' => now('UTC')]);
    }
}