<?php

namespace App\Services\M15\Correo;

use App\Models\M15EntregaCorreo;
use App\Models\M15Notificacion;
use App\Models\User;
use App\Services\M15\M15DestinoAutorizadoResolver;
use App\Services\M15\M15DestinoDirectorioResolver;
use App\Services\M15\M15EscalacionAlcanceModuloService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class M15CorreoEntregaService
{
    public function __construct(
        private readonly M15CorreoTransporteSimulado $transporte,
        private readonly M15DestinoAutorizadoResolver $destinoSocio,
        private readonly M15DestinoDirectorioResolver $destinoDirectorio,
        private readonly M15EscalacionAlcanceModuloService $alcance,
    ) {}

    public function registrarPendiente(M15Notificacion $notificacion): void
    {
        if (! config('bienestar.m15.correo_prueba_habilitado', false)) {
            return;
        }
        try {
            M15EntregaCorreo::query()->create([
                'notificacion_id' => $notificacion->id,
                'destinatario_id' => $notificacion->destinatario_id,
                'canal' => 'CORREO',
                'estado' => 'PENDIENTE',
            ]);
        } catch (QueryException) {
            // uq notificacion+destinatario+canal
        }
    }

    public function cancelarPorNotificacion(int $notificacionId): void
    {
        M15EntregaCorreo::query()
            ->where('notificacion_id', $notificacionId)
            ->whereIn('estado', ['PENDIENTE', 'REINTENTO'])
            ->update([
                'estado' => 'CANCELADA',
                'cancelada_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
    }

    public function procesarPendientes(): int
    {
        if (! config('bienestar.m15.correo_prueba_habilitado', false)) {
            return 0;
        }
        $procesadas = 0;
        $entregas = M15EntregaCorreo::query()
            ->whereIn('estado', ['PENDIENTE', 'REINTENTO'])
            ->orderBy('id')
            ->limit(50)
            ->get();

        foreach ($entregas as $entrega) {
            if ($this->procesarUna($entrega)) {
                $procesadas++;
            }
        }

        return $procesadas;
    }

    private function procesarUna(M15EntregaCorreo $entrega): bool
    {
        return DB::transaction(function () use ($entrega) {
            $entrega = M15EntregaCorreo::query()->whereKey($entrega->id)->lockForUpdate()->firstOrFail();
            if (! in_array($entrega->estado, ['PENDIENTE', 'REINTENTO'], true)) {
                return false;
            }

            $notif = M15Notificacion::query()->find($entrega->notificacion_id);
            $user = User::query()->find($entrega->destinatario_id);
            if ($notif === null || $user === null || $notif->suprimida_at !== null) {
                $entrega->estado = 'CANCELADA';
                $entrega->cancelada_at = now('UTC');
                $entrega->save();

                return false;
            }

            if (! $this->puedeEnviarCorreo($user, $notif)) {
                $entrega->estado = 'CANCELADA';
                $entrega->cancelada_at = now('UTC');
                $entrega->ultimo_error = 'Revalidación: contacto, permiso o alcance';
                $entrega->save();

                return false;
            }

            $portal = rtrim((string) config('app.url', 'http://127.0.0.1:5173'), '/');
            $path = $this->pathPortal($user, $notif);
            $enlace = $path !== null ? $portal.$path : $portal.'/login';
            $asunto = 'Aviso del portal de Bienestar';
            $cuerpo = "Hay un aviso disponible en el portal.\nIngrese en: {$enlace}\n(Sin datos sensibles ni adjuntos).";

            $entrega->intentos++;
            $resultado = $this->transporte->enviar((string) $user->email, $asunto, $cuerpo);

            if ($resultado->codigo === M15CorreoResultado::ACEPTADA) {
                $entrega->estado = 'ACEPTADA_PROVEEDOR';
                $entrega->proveedor_mensaje_id = $resultado->proveedorMensajeId;
                $entrega->enviada_at = now('UTC');
                $entrega->ultimo_error = null;
                $entrega->save();

                return true;
            }

            if ($resultado->codigo === M15CorreoResultado::RECHAZO) {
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

    private function puedeEnviarCorreo(User $user, M15Notificacion $notif): bool
    {
        if ($user->email_verified_at === null) {
            return false;
        }
        if ($notif->contexto === 'directorio') {
            if (! $user->esDirectorio() || ! $this->alcance->puedeConsultarAvisos($user)) {
                return false;
            }
            $dest = $this->destinoDirectorio->resolver($user, $notif->destino_ruta, $notif->destino_ref);

            return $dest['disponible'];
        }

        $dest = $this->destinoSocio->resolver($user, $notif->destino_ruta, $notif->destino_ref);

        return $dest['disponible'];
    }

    private function pathPortal(User $user, M15Notificacion $notif): ?string
    {
        if ($notif->contexto === 'directorio') {
            $dest = $this->destinoDirectorio->resolver($user, $notif->destino_ruta, $notif->destino_ref);

            return $dest['path'];
        }
        $dest = $this->destinoSocio->resolver($user, $notif->destino_ruta, $notif->destino_ref);

        return $dest['path'];
    }
}