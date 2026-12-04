<?php

namespace App\Services\Incorporacion;

use App\Enums\EstadoIncorporacion;
use App\Models\CargaFamiliar;
use App\Models\IncorporacionHistorial;
use App\Models\Socio;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use App\Services\M02\M02IncorporacionResolucionBarrera;
use App\Services\M12\M12BitacoraEscritor;
use App\Services\Reembolso\ReglasReembolso;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * PENDIENTE_VALIDACION_CLIENTE_APROBACION_COLEGIADA: resolución administrativa individual.
 */
class AprobarIncorporacionService
{
    public function __construct(
        private readonly M12BitacoraEscritor $bitacora,
    ) {}

    public function ejecutar(
        SolicitudIncorporacion $solicitud,
        User $actor,
        ?string $observacion = null,
        ?string $fechaEfectiva = null,
    ): SolicitudIncorporacion {
        try {
            return DB::transaction(function () use ($solicitud, $actor, $observacion, $fechaEfectiva) {
            M02IncorporacionResolucionBarrera::sincronizarAntesLock();
            /** @var SolicitudIncorporacion $bloqueada */
            $bloqueada = SolicitudIncorporacion::query()->whereKey($solicitud->id)->lockForUpdate()->firstOrFail();

            if ($bloqueada->estado === EstadoIncorporacion::Aprobada) {
                return $bloqueada->fresh(['cargas', 'historial', 'user.socio']);
            }

            if ($bloqueada->estado !== EstadoIncorporacion::Pendiente) {
                throw new \DomainException('Solo se pueden aprobar solicitudes pendientes.');
            }

            $bloqueada->loadMissing('user', 'cargas');
            if ($bloqueada->user->socio) {
                throw new \DomainException('El postulante ya tiene un registro de socio.');
            }

            $fechaIngreso = $fechaEfectiva !== null && $fechaEfectiva !== ''
                ? Carbon::parse($fechaEfectiva)->startOfDay()
                : now()->startOfDay();
            $fechaHabilitacion = ReglasReembolso::fechaHabilitacionBeneficios($fechaIngreso);
            $hoy = now()->startOfDay();

            Socio::query()->create([
                'user_id' => $bloqueada->user_id,
                'run' => $bloqueada->run,
                'grado' => $bloqueada->grado,
                'calidad_contractual' => $bloqueada->calidad_contractual,
                'fecha_ingreso' => $fechaIngreso,
                'fecha_habilitacion_beneficios' => $fechaHabilitacion,
                'unidad' => 'Municipalidad de Peralillo',
                'prevision' => 'fonasa',
            ]);

            $socio = Socio::query()->where('user_id', $bloqueada->user_id)->firstOrFail();

            foreach ($bloqueada->cargas as $index => $carga) {
                if (Config::get('bienestar.incorporacion.simular_fallo_materializacion_carga') && $index === 0) {
                    throw new \RuntimeException('M02_FALLO_MATERIALIZACION_CARGA_SIMULADO');
                }

                $estadoCarga = $fechaIngreso->gt($hoy) ? 'programada' : 'vigente';
                $nueva = CargaFamiliar::query()->create([
                    'socio_id' => $socio->id,
                    'nombre' => $carga->nombre,
                    'run' => $carga->run,
                    'estado' => $estadoCarga,
                    'revision_identidad' => 1,
                ]);
                DB::table('carga_familiar_vigencias')->insert([
                    'carga_id' => $nueva->id,
                    'desde' => $fechaIngreso->toDateString(),
                    'hasta_exclusivo' => null,
                    'fuente' => 'M03_INCORPORACION',
                    'resolucion_ref' => 'INC|'.$bloqueada->folio,
                    'identidad_version_id' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $bloqueada->estado = EstadoIncorporacion::Aprobada;
            $bloqueada->observacion_resolucion = $observacion ? trim($observacion) : null;
            $bloqueada->resuelto_por = $actor->id;
            $bloqueada->resuelto_at = now();
            $bloqueada->save();

            IncorporacionHistorial::query()->create([
                'solicitud_incorporacion_id' => $bloqueada->id,
                'user_id' => $actor->id,
                'accion' => 'aprobada',
                'detalle' => $observacion ? trim($observacion) : 'Incorporación aprobada',
                'created_at' => now(),
            ]);

            $operacionId = hash('sha256', 'M02|APROBAR|'.$bloqueada->id.'|'.$actor->id);
            $this->bitacora->agregarDesdeM02(
                'INCORPORACION_APROBADA',
                $actor->id,
                [
                    'folio' => $bloqueada->folio,
                    'socio_id' => $socio->id,
                    'cargas' => $bloqueada->cargas->count(),
                ],
                'solicitud_incorporacion',
                $bloqueada->folio,
                $operacionId,
            );

            return $bloqueada->fresh(['cargas', 'historial', 'user.socio']);
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'database is locked')) {
                throw new \DomainException('Conflicto concurrente al resolver la solicitud.');
            }

            throw $e;
        }
    }
}