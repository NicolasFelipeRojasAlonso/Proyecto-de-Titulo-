<?php

namespace App\Services\M01;

use App\Models\M01CorreoSim;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;

final class M01CorreoSimService
{
    public function registrarEntrega(User $user, string $proposito, string $rutaPortal, string $tokenPlano): void
    {
        if (! config('bienestar.m01.correo_sim_habilitado', true)) {
            return;
        }

        $sello = null;
        if (config('bienestar.m01.correo_sim_guardar_sello', false)) {
            $sello = Crypt::encryptString($tokenPlano);
        }

        M01CorreoSim::query()->create([
            'user_id' => $user->id,
            'proposito' => $proposito,
            'destinatario' => $user->email,
            'ruta_portal' => $rutaPortal,
            'token_sello' => $sello,
        ]);
    }

    public function ultimoTokenParaDestinatario(string $email, string $proposito): ?string
    {
        if (! config('bienestar.m01.correo_sim_guardar_sello', false)) {
            return null;
        }

        $row = M01CorreoSim::query()
            ->where('destinatario', mb_strtolower(trim($email)))
            ->where('proposito', $proposito)
            ->orderByDesc('id')
            ->first();
        if ($row === null || $row->token_sello === null) {
            return null;
        }

        try {
            return Crypt::decryptString($row->token_sello);
        } catch (\Throwable) {
            return null;
        }
    }
}