<?php

namespace App\Services\M05;

use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Services\M03\ConsultaVigenciaCargaFamiliarService;
use App\Services\Reembolso\ReglasReembolso;
use Carbon\Carbon;

final class M05ElegibilidadService
{
    public function __construct(
        private readonly ConsultaVigenciaCargaFamiliarService $vigenciaCarga,
        private readonly M05ConsultaAfiliacionM02Service $afiliacionM02,
    ) {}
    /**
     * @return array{ok: bool, hechos: array<string, mixed>, errores: list<string>}
     */
    public function evaluarNacimiento(
        Socio $socio,
        string $fechaEvento,
        ?int $cargaId,
        bool $exigirCarencia = true,
        bool $exigirAcreditacionM03 = false,
    ): array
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

        if ($exigirCarencia && ! $hechos['carencia_cumplida']) {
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

                if ($exigirAcreditacionM03) {
                    $m03 = $this->vigenciaCarga->vigenciaEnFecha($carga, $fecha->toDateString());
                    $hechos['m03_vigencia'] = $m03;
                    if (! $m03['acreditada'] && $m03['codigo'] === 'SIN_EVIDENCIA_HISTORICA') {
                        $hechos['vinculo_m03_indeterminado'] = true;
                        $hechos['incertidumbre_m03'] = $m03['mensaje'];
                    } elseif (! $m03['acreditada']) {
                        $errores[] = $m03['mensaje'];
                    }
                }
            }
        }

        return [
            'ok' => $errores === [],
            'hechos' => $hechos,
            'errores' => $errores,
        ];
    }

    /**
     * @param  array<string, mixed>  $reglaDatos
     * @return array{ok: bool, hechos: array<string, mixed>, errores: list<string>}
     */
    public function evaluarEscolaridad(
        Socio $socio,
        string $periodoEscolar,
        string $categoriaEstudio,
        ?int $cargaId,
        array $reglaDatos,
    ): array {
        $errores = [];
        $eleg = $reglaDatos['elegibilidad'] ?? [];
        $fechaEval = (string) ($eleg['fecha_evaluacion_edad'] ?? Carbon::today()->toDateString());
        $edadMax = (int) ($eleg['edad_max_inclusive_anos'] ?? 24);

        $hechos = [
            'beneficio' => 'ESCOLARIDAD',
            'periodo_escolar' => $periodoEscolar,
            'categoria_estudio' => $categoriaEstudio,
            'fecha_evaluacion_edad' => $fechaEval,
            'edad_max_inclusive_anos' => $edadMax,
            'referencia_devengo_abril' => $reglaDatos['referencia_devengo'] ?? 'PRIMERA_QUINCENA_ABRIL',
        ];

        if (trim($periodoEscolar) === '') {
            $errores[] = 'Debe indicar el período escolar.';
        }
        if (trim($categoriaEstudio) === '') {
            $errores[] = 'Debe indicar la categoría de estudio.';
        }

        if ($cargaId === null) {
            $errores[] = 'Debe seleccionar una carga familiar reconocida.';
        } else {
            $carga = CargaFamiliar::query()->where('id', $cargaId)->where('socio_id', $socio->id)->first();
            if ($carga === null) {
                $errores[] = 'La carga no pertenece al socio.';
            } elseif (strtolower($carga->estado) !== 'vigente') {
                $errores[] = 'La carga no está vigente en la ficha actual.';
            } elseif ($carga->fecha_nacimiento === null) {
                $errores[] = 'Falta fecha de nacimiento de la carga para evaluar edad.';
            } else {
                $edad = $this->edadEnFecha($carga->fecha_nacimiento->toDateString(), $fechaEval);
                $hechos['carga_id'] = (int) $carga->id;
                $hechos['carga_edad_anos'] = $edad;
                if ($edad > $edadMax) {
                    $errores[] = "Supera el límite de {$edadMax} años a la fecha de evaluación.";
                }
            }
        }

        return ['ok' => $errores === [], 'hechos' => $hechos, 'errores' => $errores];
    }

    /**
     * @param  array<string, mixed>  $reglaDatos
     * @return array{ok: bool, hechos: array<string, mixed>, errores: list<string>}
     */
    public function evaluarFallecimientoFamiliar(
        Socio $socio,
        string $fechaDefuncion,
        ?int $cargaId,
        array $reglaDatos,
    ): array {
        $fecha = Carbon::parse($fechaDefuncion)->startOfDay();
        $hechos = [
            'beneficio' => 'FALLECIMIENTO_FAMILIAR',
            'fecha_defuncion' => $fecha->toDateString(),
        ];
        $errores = [];

        if ($cargaId === null) {
            $errores[] = 'Debe seleccionar la carga familiar.';

            return ['ok' => false, 'hechos' => $hechos, 'errores' => $errores];
        }

        $carga = CargaFamiliar::query()->where('id', $cargaId)->first();
        if ($carga === null) {
            $errores[] = 'Carga no encontrada.';
        } elseif ((int) $carga->socio_id !== (int) $socio->id) {
            $errores[] = 'La carga no pertenece al socio titular.';
        } else {
            $m03 = $this->vigenciaCarga->vigenciaEnFecha($carga, $fecha->toDateString());
            $hechos['m03_vigencia'] = $m03;
            $hechos['carga_id'] = (int) $carga->id;
            if (! $m03['acreditada']) {
                $errores[] = $m03['mensaje'];
            }
        }

        return ['ok' => $errores === [], 'hechos' => $hechos, 'errores' => $errores];
    }

    /**
     * @param  array<string, mixed>  $reglaDatos
     * @return array{ok: bool, hechos: array<string, mixed>, errores: list<string>}
     */
    public function evaluarEnfermedadCatastrofica(Socio $socio, ?string $fechaEvento, array $reglaDatos): array
    {
        $fecha = $fechaEvento !== null
            ? Carbon::parse($fechaEvento)->startOfDay()
            : Carbon::today()->startOfDay();
        $habilitacion = $socio->fecha_habilitacion_beneficios
            ?? ReglasReembolso::fechaHabilitacionBeneficios($socio->fecha_ingreso);

        $clasificacion = (string) ($reglaDatos['clasificacion_operativa_defecto'] ?? 'CATASTROFICA_POR_VALIDAR');

        $hechos = [
            'beneficio' => 'ENFERMEDAD_CATASTROFICA',
            'fecha_evento' => $fecha->toDateString(),
            'carencia_cumplida' => $fecha->gte($habilitacion->copy()->startOfDay()),
            'clasificacion_operativa' => $clasificacion,
        ];
        $errores = [];
        if (! $hechos['carencia_cumplida']) {
            $errores[] = 'Carencia de beneficios no cumplida a la fecha del evento.';
        }

        return ['ok' => $errores === [], 'hechos' => $hechos, 'errores' => $errores];
    }

    /**
     * @param  array<string, mixed>  $reglaDatos
     * @return array{ok: bool, hechos: array<string, mixed>, errores: list<string>}
     */
    public function evaluarCatastrofeSiniestro(
        Socio $socio,
        ?string $fechaEvento,
        ?string $eventoCatastrofe,
        ?string $fuenteInforme,
        ?string $afectacion,
        array $reglaDatos,
    ): array {
        $fecha = $fechaEvento !== null ? Carbon::parse($fechaEvento)->startOfDay() : null;
        $admitidas = array_map('strtoupper', $reglaDatos['fuentes_informe_admitidas'] ?? ['FIBE', 'BOMBEROS', 'DIDECO']);

        $hechos = [
            'beneficio' => 'CATASTROFE_SINIESTRO',
            'fecha_evento' => $fecha?->toDateString(),
            'evento_catastrofe' => $eventoCatastrofe,
            'fuente_informe' => $fuenteInforme !== null ? strtoupper($fuenteInforme) : null,
            'afectacion_acreditada' => $afectacion,
            'fuentes_admitidas' => $admitidas,
        ];
        $errores = [];
        if ($fecha === null) {
            $errores[] = 'Debe indicar la fecha del evento.';
        }
        if ($eventoCatastrofe === null || trim($eventoCatastrofe) === '') {
            $errores[] = 'Debe describir el evento.';
        }
        if ($afectacion === null || trim($afectacion) === '') {
            $errores[] = 'Debe indicar la afectación acreditada.';
        }
        if ($fuenteInforme === null || trim($fuenteInforme) === '') {
            $errores[] = 'Debe indicar la fuente del informe.';
        } elseif (! in_array(strtoupper($fuenteInforme), $admitidas, true)) {
            $errores[] = 'Fuente de informe no autorizada por la política vigente.';
        }

        $habilitacion = $socio->fecha_habilitacion_beneficios
            ?? ReglasReembolso::fechaHabilitacionBeneficios($socio->fecha_ingreso);
        if ($fecha !== null) {
            $hechos['carencia_cumplida'] = $fecha->gte($habilitacion->copy()->startOfDay());
            if (! $hechos['carencia_cumplida']) {
                $errores[] = 'Carencia de beneficios no cumplida a la fecha del evento.';
            }
        }

        return ['ok' => $errores === [], 'hechos' => $hechos, 'errores' => $errores];
    }

    /**
     * @param  array<string, mixed>  $reglaDatos
     * @return array{ok: bool, hechos: array<string, mixed>, errores: list<string>}
     */
    public function evaluarFallecimientoAfiliado(
        Socio $causante,
        string $fechaDefuncion,
        array $reglaDatos,
    ): array {
        $fechaRef = (string) ($reglaDatos['elegibilidad']['fecha_referencia_m02'] ?? $fechaDefuncion);
        $m02res = $this->afiliacionM02->vigenciaAfiliadoEnFecha($causante, $fechaRef);

        $hechos = [
            'beneficio' => 'FALLECIMIENTO_AFILIADO',
            'fecha_defuncion' => $fechaDefuncion,
            'socio_causante_id' => (int) $causante->id,
            'm02_afiliacion' => [
                'acreditada' => $m02res['acreditada'],
                'codigo' => $m02res['codigo'],
                'fecha_referencia' => $m02res['fecha_referencia'],
                'fuente' => $m02res['fuente'],
            ],
        ];
        $errores = [];
        if (! $m02res['acreditada']) {
            $errores[] = $m02res['mensaje'];
        }

        return ['ok' => $errores === [], 'hechos' => $hechos, 'errores' => $errores];
    }

    private function edadEnFecha(string $fechaNacimiento, string $fechaEvaluacion): int
    {
        $nac = Carbon::parse($fechaNacimiento)->startOfDay();
        $eval = Carbon::parse($fechaEvaluacion)->startOfDay();

        return (int) $nac->diffInYears($eval);
    }
}