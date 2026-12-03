<?php

namespace App\Services\M01;

use App\Models\M01CorreoSim;
use App\Models\M01EnlaceAcceso;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;

final class M01CorreoSimService
{
    public function __construct(
        private readonly M01CorreoEntregaService $entregas,
    ) {}

    public function registrarEntrega(
        User $user,
        string $proposito,
        string $rutaPortal,
        string $tokenPlano,
        ?M01EnlaceAcceso $enlace = null,
        ?string $destinatarioOverride = null,
    ): void {
        if (! config('bienestar.m01.correo_sim_habilitado', true)) {
            return;
        }

        $entrega = $this->encolar($user, $proposito, $rutaPortal, $tokenPlano, $enlace, $destinatarioOverride);

        if (config('bienestar.m01.correo_sim_procesar_inline', true)) {
            $this->entregas->procesarUnaPorId($entrega->id);
        }
    }

    public function encolar(
        User $user,
        string $proposito,
        string $rutaPortal,
        string $tokenPlano,
        ?M01EnlaceAcceso $enlace = null,
        ?string $destinatarioOverride = null,
    ): M01CorreoSim {
        $sello = null;
        if (config('bienestar.m01.correo_sim_guardar_sello', false)) {
            $sello = Crypt::encryptString($tokenPlano);
        }

        $horasVence = (int) config('bienestar.m01.correo_entrega_vence_horas', 48);

        return M01CorreoSim::query()->create([
            'user_id' => $user->id,
            'enlace_acceso_id' => $enlace?->id,
            'proposito' => $proposito,
            'destinatario' => mb_strtolower(trim($destinatarioOverride ?? $user->email)),
            'ruta_portal' => $rutaPortal,
            'token_sello' => $sello,
            'estado' => 'PENDIENTE',
            'intentos' => 0,
            'vence_at' => now('UTC')->addHours($horasVence),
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
            ->whereIn('estado', ['PENDIENTE', 'REINTENTO', 'INCIERTA', 'ACEPTADA_PROVEEDOR'])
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