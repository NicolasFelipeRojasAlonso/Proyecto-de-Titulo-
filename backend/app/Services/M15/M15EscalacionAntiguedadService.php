<?php

namespace App\Services\M15;

use App\Enums\EstadoIncorporacion;
use App\Enums\EstadoSolicitud;
use App\Models\BeneficioSolicitud;
use App\Models\M15EscalacionEmitida;
use App\Models\M15Notificacion;
use App\Models\Solicitud;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use App\Services\M12\M12BitacoraEscritor;
use App\Services\M15\Correo\M15CorreoEntregaService;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class M15EscalacionAntiguedadService
{
    public function __construct(
        private readonly M15AntiguedadExpedienteCatalogo $catalogo,
        private readonly M15EscalacionDestinatariosService $destinatarios,
        private readonly M15EscalacionAlcanceModuloService $alcance,
        private readonly M12BitacoraEscritor $bitacora,
        private readonly M15CorreoEntregaService $correo,
    ) {}

    public function ejecutarCicloEvaluacion(): int
    {
        $this->revalidarYCancelar();

        if (! $this->catalogo->politicaActiva()) {
            return 0;
        }

        $version = $this->catalogo->politicaRf20Version();
        $emitidas = 0;
        foreach ($this->catalogo->listarPendientes() as $exp) {
            if ($exp['nivel'] === null || ! $exp['antiguedad_disponible']) {
                continue;
            }
            if (! $this->expedienteSiguePendiente($exp['tipo'], (int) $exp['entidad_id'])) {
                continue;
            }
            $inicio = $exp['inicio_ciclo_at'];
            if (! $inicio instanceof CarbonInterface) {
                continue;
            }

            foreach ($this->destinatarios->destinatariosAutorizados($exp['tipo']) as $destinatario) {
                if ($this->proyectarEscalacion($exp, $destinatario, $inicio, (string) $exp['nivel'], $version)) {
                    $emitidas++;
                }
            }
        }

        return $emitidas;
    }

    public function revalidarYCancelar(): int
    {
        $canceladas = 0;
        $filas = M15EscalacionEmitida::query()
            ->where('estado', 'EMITIDA')
            ->whereNotNull('notificacion_id')
            ->get();

        foreach ($filas as $em) {
            $notif = M15Notificacion::query()->find($em->notificacion_id);
            if ($notif === null || $notif->suprimida_at !== null) {
                continue;
            }
            $dest = User::query()->find($em->destinatario_id);
            if ($dest === null) {
                $this->cancelar($em, $notif, 'destinatario_ausente');

                continue;
            }
            if (! $this->expedienteSiguePendiente($em->tipo_expediente, (int) $em->entidad_id)) {
                $this->cancelar($em, $notif, 'expediente_resuelto');
                $canceladas++;

                continue;
            }
            if (! $this->alcance->puedeRevisarExpediente($dest, $em->tipo_expediente)
                || ! $this->alcance->puedeConsultarAvisos($dest)) {
                $this->cancelar($em, $notif, 'alcance_revocado');
                $canceladas++;
            }
        }

        return $canceladas;
    }

    /**
     * @param  array<string, mixed>  $exp
     */
    private function proyectarEscalacion(
        array $exp,
        User $destinatario,
        CarbonInterface $inicioCiclo,
        string $nivel,
        ?int $politicaVersion,
    ): bool {
        $dedup = $this->dedupKey($exp['tipo'], (int) $exp['entidad_id'], $inicioCiclo, $nivel, (int) $destinatario->id);
        if (M15EscalacionEmitida::query()->where('dedup_key', $dedup)->where('estado', 'EMITIDA')->exists()) {
            return false;
        }

        return DB::transaction(function () use ($exp, $destinatario, $inicioCiclo, $nivel, $politicaVersion, $dedup) {
            $plantilla = M15PlantillasCatalogo::portal('ESCALACION_ANTIGUEDAD');
            $titulo = $plantilla['titulo'].' · '.$exp['folio'].' · '.$exp['nivel_texto'];
            $eventoId = $dedup;
            $publicId = 'esc-'.substr($dedup, 0, 14);

            $notif = null;
            try {
                $notif = M15Notificacion::query()->create([
                    'public_id' => $publicId,
                    'evento_id' => $eventoId,
                    'destinatario_id' => $destinatario->id,
                    'contexto' => 'directorio',
                    'codigo_evento' => 'ESCALACION_ANTIGUEDAD',
                    'plantilla_version' => $plantilla['plantilla_version'],
                    'titulo' => $titulo,
                    'destino_ruta' => $exp['destino_ruta'],
                    'destino_ref' => $exp['destino_ref'],
                    'creada_at' => now('UTC'),
                ]);
            } catch (QueryException) {
                return false;
            }

            M15EscalacionEmitida::query()->create([
                'dedup_key' => $dedup,
                'tipo_expediente' => $exp['tipo'],
                'entidad_id' => $exp['entidad_id'],
                'ciclo_inicio_at' => $inicioCiclo,
                'nivel' => $nivel,
                'destinatario_id' => $destinatario->id,
                'politica_rf20_version' => $politicaVersion,
                'notificacion_id' => $notif->id,
                'estado' => 'EMITIDA',
                'emitida_at' => now('UTC'),
            ]);

            $this->bitacora->agregarDesdeM15(
                'ESCALACION_ANTIGUEDAD_EMITIDA',
                (int) $destinatario->id,
                [
                    'folio' => $exp['folio'],
                    'tipo' => $exp['tipo'],
                    'nivel' => $nivel,
                    'dias' => $exp['dias_pendientes'],
                    'dedup_key' => $dedup,
                ],
                $exp['tipo'],
                (string) $exp['entidad_id'],
                $dedup,
            );
            $this->correo->registrarPendiente($notif);

            return true;
        });
    }

    private function cancelar(M15EscalacionEmitida $em, M15Notificacion $notif, string $motivo): void
    {
        DB::transaction(function () use ($em, $notif, $motivo) {
            $em->estado = 'CANCELADA';
            $em->cancelada_at = now('UTC');
            $em->save();
            if ($notif->suprimida_at === null) {
                $notif->suprimida_at = now('UTC');
                $notif->save();
            }
            $this->correo->cancelarPorNotificacion((int) $notif->id);
            $this->bitacora->agregarDesdeM15(
                'ESCALACION_ANTIGUEDAD_CANCELADA',
                (int) $notif->destinatario_id,
                ['motivo' => $motivo, 'dedup_key' => $em->dedup_key],
                $em->tipo_expediente,
                (string) $em->entidad_id,
                $em->dedup_key.'|cancel',
                secuencia: 2,
            );
        });
    }

    private function dedupKey(string $tipo, int $entidadId, CarbonInterface $ciclo, string $nivel, int $destinatarioId): string
    {
        return hash('sha256', implode('|', [
            'M15',
            'ESC',
            $tipo,
            (string) $entidadId,
            $ciclo->toIso8601String(),
            $nivel,
            (string) $destinatarioId,
        ]));
    }

    private function expedienteSiguePendiente(string $tipo, int $entidadId): bool
    {
        return match (strtoupper($tipo)) {
            'SALUD' => Solicitud::query()->whereKey($entidadId)->whereIn('estado', [EstadoSolicitud::Pendiente, EstadoSolicitud::EnRevision])->exists(),
            'BENEFICIO' => BeneficioSolicitud::query()->whereKey($entidadId)->whereIn('estado', ['PENDIENTE', 'EN_REVISION'])->exists(),
            'INCORPORACION' => SolicitudIncorporacion::query()->whereKey($entidadId)->where('estado', EstadoIncorporacion::Pendiente)->exists(),
            default => false,
        };
    }
}