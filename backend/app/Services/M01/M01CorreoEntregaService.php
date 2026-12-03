<?php

namespace App\Services\M01;

use App\Models\M01CorreoSim;
use App\Models\M01EnlaceAcceso;
use App\Models\User;
use App\Services\M01\Correo\M01CorreoResultado;
use App\Services\M01\Correo\M01CorreoTransporteSimulado;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class M01CorreoEntregaService
{
    public function __construct(
        private readonly M01CorreoTransporteSimulado $transporte,
    ) {}

    public function procesarPendientes(?Carbon $reloj = null): int
    {
        $reloj ??= now('UTC');
        $procesadas = 0;
        $entregas = M01CorreoSim::query()
            ->whereIn('estado', ['PENDIENTE', 'REINTENTO', 'INCIERTA'])
            ->orderBy('id')
            ->limit(50)
            ->get();

        foreach ($entregas as $entrega) {
            if ($this->procesarUna($entrega, $reloj)) {
                $procesadas++;
            }
        }

        return $procesadas;
    }

    public function procesarUnaPorId(int $id, ?Carbon $reloj = null): bool
    {
        $entrega = M01CorreoSim::query()->find($id);
        if ($entrega === null) {
            return false;
        }

        return $this->procesarUna($entrega, $reloj ?? Carbon::now('UTC'));
    }

    private function procesarUna(M01CorreoSim $entrega, Carbon $reloj): bool
    {
        return DB::transaction(function () use ($entrega, $reloj) {
            $entrega = M01CorreoSim::query()->whereKey($entrega->id)->lockForUpdate()->firstOrFail();
            if (! in_array((string) $entrega->estado, ['PENDIENTE', 'REINTENTO', 'INCIERTA'], true)) {
                return false;
            }

            if ($entrega->vence_at !== null && $reloj->greaterThanOrEqualTo($entrega->vence_at)) {
                $this->finalizar($entrega, 'CANCELADA', purgarSello: true);

                return true;
            }

            $user = $entrega->user_id !== null ? User::query()->find($entrega->user_id) : null;
            if ($user === null) {
                $this->finalizar($entrega, 'CANCELADA', purgarSello: true);

                return false;
            }

            $enlace = $entrega->enlace_acceso_id !== null
                ? M01EnlaceAcceso::query()->find($entrega->enlace_acceso_id)
                : null;
            if ($enlace === null || $enlace->consumed_at !== null || $enlace->revoked_at !== null
                || $enlace->expires_at->lessThanOrEqualTo($reloj)) {
                $this->finalizar($entrega, 'CANCELADA', purgarSello: true);

                return false;
            }

            if ((string) $entrega->estado === 'INCIERTA' && $entrega->proveedor_mensaje_id !== null) {
                if ($this->reconciliarIncierta($entrega)) {
                    return true;
                }

                return false;
            }

            $portal = rtrim((string) config('app.url', 'http://127.0.0.1:5173'), '/');
            $ruta = trim((string) $entrega->ruta_portal, '/');
            $asunto = 'Acceso al portal de Bienestar';
            $cuerpo = "Siga las instrucciones en el portal para {$entrega->proposito}.\nRuta: {$portal}/{$ruta}\n";

            $entrega->intentos = (int) $entrega->intentos + 1;
            $resultado = $this->transporte->enviar((string) $entrega->destinatario, $asunto, $cuerpo);

            if ($resultado->codigo === M01CorreoResultado::ACEPTADA) {
                $entrega->estado = 'ACEPTADA_PROVEEDOR';
                $entrega->proveedor_mensaje_id = $resultado->proveedorMensajeId;
                $entrega->enviada_at = $reloj;
                $entrega->ultimo_error = null;
                $entrega->save();
                $this->purgarSelloSiFinal($entrega);

                return true;
            }

            if ($resultado->codigo === M01CorreoResultado::RECHAZO) {
                $entrega->estado = 'REINTENTO';
                $entrega->ultimo_error = $resultado->detalle;
                $entrega->save();

                return false;
            }

            $entrega->estado = 'INCIERTA';
            $entrega->proveedor_mensaje_id = $resultado->proveedorMensajeId;
            $entrega->ultimo_error = $resultado->detalle;
            $entrega->save();

            return false;
        });
    }

    private function reconciliarIncierta(M01CorreoSim $entrega): bool
    {
        if (! config('bienestar.m01.correo_sim_dedup_incierta', true)) {
            return false;
        }
        $id = (string) $entrega->proveedor_mensaje_id;
        $dup = M01CorreoSim::query()
            ->where('proveedor_mensaje_id', $id)
            ->where('estado', 'ACEPTADA_PROVEEDOR')
            ->exists();
        if ($dup) {
            $entrega->estado = 'ACEPTADA_PROVEEDOR';
            $entrega->enviada_at = now('UTC');
            $entrega->ultimo_error = 'Reconciliada por deduplicación de proveedor simulado.';
            $entrega->save();
            $this->purgarSelloSiFinal($entrega);

            return true;
        }

        return false;
    }

    private function finalizar(M01CorreoSim $entrega, string $estado, bool $purgarSello): void
    {
        $entrega->estado = $estado;
        if ($estado === 'CANCELADA') {
            $entrega->cancelada_at = now('UTC');
        }
        $entrega->save();
        if ($purgarSello) {
            $this->purgarSelloSiFinal($entrega);
        }
    }

    private function purgarSelloSiFinal(M01CorreoSim $entrega): void
    {
        if (! in_array((string) $entrega->estado, ['ACEPTADA_PROVEEDOR', 'CANCELADA'], true)) {
            return;
        }
        if ($entrega->token_sello === null) {
            return;
        }
        if ((string) $entrega->estado === 'ACEPTADA_PROVEEDOR'
            && config('bienestar.m01.correo_sim_guardar_sello', false)
            && ! config('bienestar.m01.correo_sim_purgar_sello_al_finalizar', true)) {
            return;
        }
        $entrega->forceFill(['token_sello' => null])->save();
    }
}