<?php

namespace App\Services\Incorporacion;

use App\Enums\EstadoIncorporacion;
use App\Models\CargaFamiliar;
use App\Models\IncorporacionHistorial;
use App\Models\Socio;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use App\Services\Reembolso\ReglasReembolso;
use Illuminate\Support\Facades\DB;

/**
 * PENDIENTE_VALIDACION_CLIENTE_APROBACION_COLEGIADA: resolución administrativa individual.
 */
class AprobarIncorporacionService
{
    public function ejecutar(SolicitudIncorporacion $solicitud, User $actor, ?string $observacion = null): SolicitudIncorporacion
    {
        if ($solicitud->estado !== EstadoIncorporacion::Pendiente) {
            throw new \DomainException('Solo se pueden aprobar solicitudes pendientes.');
        }

        if ($solicitud->user->socio) {
            throw new \DomainException('El postulante ya tiene un registro de socio.');
        }

        return DB::transaction(function () use ($solicitud, $actor, $observacion) {
            $fechaIngreso = now()->startOfDay();
            $fechaHabilitacion = ReglasReembolso::fechaHabilitacionBeneficios($fechaIngreso);

            Socio::query()->create([
                'user_id' => $solicitud->user_id,
                'run' => $solicitud->run,
                'grado' => $solicitud->grado,
                'calidad_contractual' => $solicitud->calidad_contractual,
                'fecha_ingreso' => $fechaIngreso,
                'fecha_habilitacion_beneficios' => $fechaHabilitacion,
                'unidad' => 'Municipalidad de Peralillo',
                'prevision' => 'fonasa',
            ]);

            $socio = Socio::query()->where('user_id', $solicitud->user_id)->firstOrFail();

            foreach ($solicitud->cargas as $carga) {
                $nueva = CargaFamiliar::query()->create([
                    'socio_id' => $socio->id,
                    'nombre' => $carga->nombre,
                    'run' => $carga->run,
                    'estado' => 'vigente',
                    'revision_identidad' => 1,
                ]);
                DB::table('carga_familiar_vigencias')->insert([
                    'carga_id' => $nueva->id,
                    'desde' => $fechaIngreso->toDateString(),
                    'hasta_exclusivo' => null,
                    'fuente' => 'M03_INCORPORACION',
                    'resolucion_ref' => 'INC|'.$solicitud->folio,
                    'identidad_version_id' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $solicitud->estado = EstadoIncorporacion::Aprobada;
            $solicitud->observacion_resolucion = $observacion ? trim($observacion) : null;
            $solicitud->resuelto_por = $actor->id;
            $solicitud->resuelto_at = now();
            $solicitud->save();

            IncorporacionHistorial::query()->create([
                'solicitud_incorporacion_id' => $solicitud->id,
                'user_id' => $actor->id,
                'accion' => 'aprobada',
                'detalle' => $observacion ? trim($observacion) : 'Incorporación aprobada',
                'created_at' => now(),
            ]);

            return $solicitud->fresh(['cargas', 'historial', 'user.socio']);
        });
    }
}