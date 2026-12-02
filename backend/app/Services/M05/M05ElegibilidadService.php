<?php

namespace App\Services\M05;

use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Services\Reembolso\ReglasReembolso;
use Carbon\Carbon;

final class M05ElegibilidadService
{
    /**
     * @return array{ok: bool, hechos: array<string, mixed>, errores: list<string>}
     */
    public function evaluarNacimiento(Socio $socio, string $fechaEvento, ?int $cargaId): array
    {
        $fecha = Carbon::parse($fechaEvento)->startOfDay();
        $habilitacion = $socio->fecha_habilitacion_beneficios
            ?? ReglasReembolso::fechaHabilitacionBeneficios($socio->fecha_ingreso);

        $hechos = [
            'socio_id' => $socio->id,
            'fecha_evento' => $fecha->toDateString(),
            'fecha_habilitacion' => $habilitacion->toDateString(),
            'carencia_cumplida' => $fecha->gte($habilitacion->copy()->startOfDay()),
        ];
        $errores = [];

        if (! $hechos['carencia_cumplida']) {
            $errores[] = 'Carencia de beneficios no cumplida a la fecha del evento.';
        }

        if ($cargaId === null) {
            $errores[] = 'Debe seleccionar una carga familiar reconocida.';
        } else {
            $carga = CargaFamiliar::query()->where('id', $cargaId)->where('socio_id', $socio->id)->first();
            if ($carga === null) {
                $errores[] = 'La carga no pertenece al socio.';
            } elseif (strtolower($carga->estado) !== 'vigente') {
                $errores[] = 'La carga no está vigente.';
            } else {
                $hechos['carga_id'] = (int) $carga->id;
                $hechos['carga_run'] = $carga->run;
                $hechos['carga_estado'] = $carga->estado;
            }
        }

        return [
            'ok' => $errores === [],
            'hechos' => $hechos,
            'errores' => $errores,
        ];
    }
}