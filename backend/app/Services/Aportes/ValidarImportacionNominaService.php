<?php

namespace App\Services\Aportes;

use App\Enums\EstadoImportacionDescuento;
use App\Enums\EstadoImportacionFila;
use App\Models\ImportacionDescuento;
use App\Models\User;
use App\Services\M07\M07EventoAuditoriaRegistro;
use App\Services\M07\M07OperacionBitacora;
use App\Models\ImportacionDescuentoFila;
use App\Support\RunChileno;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ValidarImportacionNominaService
{
    public function __construct(
        private readonly LectorNominaXlsx $lector,
    ) {}

    public function ejecutar(ImportacionDescuento $importacion, User $actor): ImportacionDescuento
    {
        if ($importacion->estado === EstadoImportacionDescuento::Descartada) {
            throw new \DomainException('El lote fue descartado.');
        }
        if ($importacion->estado === EstadoImportacionDescuento::Confirmada) {
            throw new \DomainException('El lote ya está confirmado.');
        }

        $perfil = PerfilNominaSintetico::resolver(
            $importacion->perfil_codigo,
            $importacion->perfil_version,
        );
        $codigoDescuento = (string) $perfil['codigo_descuento'];
        $formatoFecha = (string) $perfil['formato_fecha'];

        $ruta = Storage::disk('local')->path($importacion->ruta_interna);
        if (! is_readable($ruta)) {
            throw new \DomainException('No se encontró el archivo almacenado de la importación.');
        }

        try {
            $filasLeidas = $this->lector->filasDesdeRuta($ruta, $perfil);
        } catch (\DomainException $e) {
            return $this->marcarArchivoInvalido($importacion, $e->getMessage());
        }

        if ($filasLeidas === []) {
            return $this->marcarArchivoInvalido($importacion, 'La planilla no contiene filas de datos.');
        }

        return DB::transaction(function () use ($importacion, $filasLeidas, $perfil, $codigoDescuento, $formatoFecha, $actor) {
            $socios = new SocioPorRunResolver();
            ImportacionDescuentoFila::query()
                ->where('importacion_descuento_id', $importacion->id)
                ->delete();

            $runVistos = [];
            $socioCodigo47 = [];
            $conteos = [
                'total' => 0,
                'validas' => 0,
                'excluidas' => 0,
                'errores' => 0,
                'bloqueantes' => 0,
            ];
            $totalMonto = 0;
            $hayBloqueante = false;

            foreach ($filasLeidas as $filaLeida) {
                $conteos['total']++;
                $incidencias = [];
                $valores = $filaLeida['valores'];
                $formulas = $filaLeida['formulas'];
                $hoja = $filaLeida['hoja'];
                $numeroFila = $filaLeida['numero_fila'];

                foreach (['codigo_movimiento', 'nombre', 'apellido', 'run', 'monto_transferido', 'fecha_pago'] as $campo) {
                    if (($formulas[$campo] ?? false)) {
                        $incidencias[] = $this->incidencia(
                            'FORMULA_EN_CAMPO',
                            $campo,
                            LectorNominaXlsx::columnaLetra($campo, $perfil),
                            $hoja,
                            $numeroFila,
                            'El campo contiene una fórmula; se requiere valor literal.',
                            true,
                        );
                    }
                }

                $codigo = $this->texto($valores['codigo_movimiento'] ?? null);
                $nombre = $this->texto($valores['nombre'] ?? null);
                $apellido = $this->texto($valores['apellido'] ?? null);
                $runTexto = $this->texto($valores['run'] ?? null);
                $montoRaw = $valores['monto_transferido'] ?? null;
                $fechaRaw = $valores['fecha_pago'] ?? null;

                if ($codigo === '') {
                    $incidencias[] = $this->incidencia(
                        'CAMPO_AUSENTE',
                        'codigo_movimiento',
                        LectorNominaXlsx::columnaLetra('codigo_movimiento', $perfil),
                        $hoja,
                        $numeroFila,
                        'Código de movimiento requerido.',
                        true,
                    );
                }

                $estadoFila = EstadoImportacionFila::Valida;
                $socioId = null;
                $runNormalizado = null;
                $montoClp = null;
                $fechaPago = null;

                if ($codigo !== '' && $codigo !== $codigoDescuento) {
                    $estadoFila = EstadoImportacionFila::Excluida;
                    $incidencias[] = $this->incidencia(
                        'CODIGO_EXCLUIDO',
                        'codigo_movimiento',
                        LectorNominaXlsx::columnaLetra('codigo_movimiento', $perfil),
                        $hoja,
                        $numeroFila,
                        "Código {$codigo} distinto de {$codigoDescuento}; fila excluida del descuento.",
                        false,
                    );
                } else {
                    if ($nombre === '') {
                        $incidencias[] = $this->incidencia(
                            'CAMPO_AUSENTE',
                            'nombre',
                            LectorNominaXlsx::columnaLetra('nombre', $perfil),
                            $hoja,
                            $numeroFila,
                            'Nombre requerido.',
                            true,
                        );
                    }
                    if ($apellido === '') {
                        $incidencias[] = $this->incidencia(
                            'CAMPO_AUSENTE',
                            'apellido',
                            LectorNominaXlsx::columnaLetra('apellido', $perfil),
                            $hoja,
                            $numeroFila,
                            'Apellido requerido.',
                            true,
                        );
                    }
                    if ($runTexto === '') {
                        $incidencias[] = $this->incidencia(
                            'CAMPO_AUSENTE',
                            'run',
                            LectorNominaXlsx::columnaLetra('run', $perfil),
                            $hoja,
                            $numeroFila,
                            'RUN requerido.',
                            true,
                        );
                    } else {
                        $runNormalizado = RunChileno::normalizar($runTexto);
                        if (! RunChileno::valido($runTexto)) {
                            $incidencias[] = $this->incidencia(
                                'RUN_INVALIDO',
                                'run',
                                LectorNominaXlsx::columnaLetra('run', $perfil),
                                $hoja,
                                $numeroFila,
                                'RUN inválido o dígito verificador incorrecto.',
                                true,
                            );
                        } else {
                            if (isset($runVistos[$runNormalizado])) {
                                $incidencias[] = $this->incidencia(
                                    'RUN_DUPLICADO',
                                    'run',
                                    LectorNominaXlsx::columnaLetra('run', $perfil),
                                    $hoja,
                                    $numeroFila,
                                    'RUN duplicado en el archivo (detectado por RUN normalizado).',
                                    true,
                                );
                            } else {
                                $runVistos[$runNormalizado] = $numeroFila;
                            }

                            $socioId = $socios->socioIdPorRun($runNormalizado);
                            if ($socioId === null) {
                                $incidencias[] = $this->incidencia(
                                    'RUN_NO_RESUELVE',
                                    'run',
                                    LectorNominaXlsx::columnaLetra('run', $perfil),
                                    $hoja,
                                    $numeroFila,
                                    'No existe socio registrado para el RUN indicado.',
                                    true,
                                );
                            } elseif ($socioId !== null) {
                                if (isset($socioCodigo47[$socioId])) {
                                    $incidencias[] = $this->incidencia(
                                        'CODIGO_47_DUPLICADO_SOCIO',
                                        'codigo_movimiento',
                                        LectorNominaXlsx::columnaLetra('codigo_movimiento', $perfil),
                                        $hoja,
                                        $numeroFila,
                                        'Más de un descuento código 47 para el mismo socio en el archivo.',
                                        true,
                                    );
                                } else {
                                    $socioCodigo47[$socioId] = $numeroFila;
                                }
                            }
                        }
                    }

                    $montoClp = $this->validarMonto($montoRaw, $perfil, $hoja, $numeroFila, $incidencias);
                    $fechaPago = $this->validarFecha($fechaRaw, $formatoFecha, $perfil, $hoja, $numeroFila, $incidencias);
                }

                $bloqueantesFila = array_filter($incidencias, fn (array $i) => $i['bloqueante']);
                if ($bloqueantesFila !== []) {
                    $estadoFila = EstadoImportacionFila::Error;
                    $hayBloqueante = true;
                    $conteos['errores']++;
                    $conteos['bloqueantes'] += count($bloqueantesFila);
                } elseif ($estadoFila === EstadoImportacionFila::Excluida) {
                    $conteos['excluidas']++;
                } else {
                    $conteos['validas']++;
                    if ($montoClp !== null) {
                        $totalMonto += $montoClp;
                    }
                }

                ImportacionDescuentoFila::query()->create([
                    'importacion_descuento_id' => $importacion->id,
                    'hoja' => $hoja,
                    'numero_fila' => $numeroFila,
                    'codigo_movimiento' => $codigo !== '' ? $codigo : null,
                    'nombre' => $nombre !== '' ? $nombre : null,
                    'apellido' => $apellido !== '' ? $apellido : null,
                    'run_texto' => $runTexto !== '' ? $runTexto : null,
                    'run_normalizado' => $runNormalizado,
                    'socio_id' => $socioId,
                    'monto_clp' => $montoClp,
                    'fecha_pago' => $fechaPago,
                    'estado_fila' => $estadoFila,
                    'incidencias' => $incidencias !== [] ? $incidencias : null,
                ]);
            }

            $importacion->contadores = $conteos;
            $importacion->total_monto_clp = $conteos['validas'] > 0 ? $totalMonto : null;
            if ($hayBloqueante) {
                $importacion->estado = EstadoImportacionDescuento::Cargada;
                $importacion->validada_at = null;
            } else {
                $importacion->estado = EstadoImportacionDescuento::Validada;
                $importacion->validada_at = now();
            }
            $importacion->save();

            if ($importacion->estado === EstadoImportacionDescuento::Validada) {
                $validadaAt = $importacion->validada_at?->format('Y-m-d H:i:s') ?? now('UTC')->format('Y-m-d H:i:s');
                app(M07EventoAuditoriaRegistro::class)->registrar(
                    'IMPORTACION_VALIDADA',
                    $actor->id,
                    (int) $importacion->periodo_aporte_id,
                    (int) $importacion->id,
                    [
                        'estado' => $importacion->estado->value,
                        'contadores' => $conteos,
                        'total_nomina_clp' => $importacion->total_monto_clp,
                    ],
                    'importacion_descuento',
                    (string) $importacion->id,
                    M07OperacionBitacora::desdeReferencia('IMPORTACION_VALIDAR', $importacion->id.'|'.$validadaAt),
                    correlacionId: (string) $importacion->periodo_aporte_id,
                );
            }

            return $importacion->fresh(['periodoAporte', 'filas']);
        });
    }

  /**
   * @param  list<array<string, mixed>>  $incidencias
   */
    private function validarMonto(
        mixed $montoRaw,
        array $perfil,
        string $hoja,
        int $numeroFila,
        array &$incidencias,
    ): ?int {
        if ($montoRaw === null || $montoRaw === '') {
            $incidencias[] = $this->incidencia(
                'CAMPO_AUSENTE',
                'monto_transferido',
                LectorNominaXlsx::columnaLetra('monto_transferido', $perfil),
                $hoja,
                $numeroFila,
                'Monto requerido.',
                true,
            );

            return null;
        }

        if (is_string($montoRaw)) {
            $montoRaw = str_replace(['.', ','], ['', ''], $montoRaw);
        }

        if (! is_numeric($montoRaw)) {
            $incidencias[] = $this->incidencia(
                'MONTO_INVALIDO',
                'monto_transferido',
                LectorNominaXlsx::columnaLetra('monto_transferido', $perfil),
                $hoja,
                $numeroFila,
                'Monto debe ser un entero CLP positivo.',
                true,
            );

            return null;
        }

        $monto = (int) $montoRaw;
        if ($monto <= 0 || (float) $montoRaw != $monto) {
            $incidencias[] = $this->incidencia(
                'MONTO_INVALIDO',
                'monto_transferido',
                LectorNominaXlsx::columnaLetra('monto_transferido', $perfil),
                $hoja,
                $numeroFila,
                'Monto debe ser un entero CLP positivo.',
                true,
            );

            return null;
        }

        return $monto;
    }

  /**
   * @param  list<array<string, mixed>>  $incidencias
   */
    private function validarFecha(
        mixed $fechaRaw,
        string $formatoFecha,
        array $perfil,
        string $hoja,
        int $numeroFila,
        array &$incidencias,
    ): ?string {
        if ($fechaRaw === null || $fechaRaw === '') {
            $incidencias[] = $this->incidencia(
                'CAMPO_AUSENTE',
                'fecha_pago',
                LectorNominaXlsx::columnaLetra('fecha_pago', $perfil),
                $hoja,
                $numeroFila,
                'Fecha de pago requerida.',
                true,
            );

            return null;
        }

        try {
            if ($fechaRaw instanceof \DateTimeInterface) {
                $fecha = Carbon::instance($fechaRaw);
            } else {
                $texto = (string) $fechaRaw;
                $fecha = Carbon::createFromFormat($formatoFecha, $texto);
                if (! $fecha || $fecha->format($formatoFecha) !== $texto) {
                    throw new \InvalidArgumentException('Formato de fecha inválido.');
                }
            }
        } catch (\Throwable) {
            $incidencias[] = $this->incidencia(
                'FECHA_INVALIDA',
                'fecha_pago',
                LectorNominaXlsx::columnaLetra('fecha_pago', $perfil),
                $hoja,
                $numeroFila,
                "Fecha debe cumplir el formato {$formatoFecha}.",
                true,
            );

            return null;
        }

        return $fecha->toDateString();
    }

    private function marcarArchivoInvalido(ImportacionDescuento $importacion, string $motivo): ImportacionDescuento
    {
        ImportacionDescuentoFila::query()
            ->where('importacion_descuento_id', $importacion->id)
            ->delete();

        $hoja = (string) (config('bienestar.aportes.perfiles.'.$importacion->perfil_codigo.'.hoja') ?? 'Nomina');

        ImportacionDescuentoFila::query()->create([
            'importacion_descuento_id' => $importacion->id,
            'hoja' => $hoja,
            'numero_fila' => 0,
            'estado_fila' => EstadoImportacionFila::Error,
            'incidencias' => [
                $this->incidencia('ARCHIVO_INVALIDO', 'archivo', '-', $hoja, 0, $motivo, true),
            ],
        ]);

        $importacion->estado = EstadoImportacionDescuento::Cargada;
        $importacion->validada_at = null;
        $importacion->contadores = [
            'total' => 0,
            'validas' => 0,
            'excluidas' => 0,
            'errores' => 1,
            'bloqueantes' => 1,
        ];
        $importacion->total_monto_clp = null;
        $importacion->save();

        return $importacion->fresh(['periodoAporte', 'filas']);
    }

  /** @return array<string, mixed> */
    private function incidencia(
        string $codigo,
        string $campo,
        string $columna,
        string $hoja,
        int $fila,
        string $motivo,
        bool $bloqueante,
    ): array {
        return [
            'codigo' => $codigo,
            'campo' => $campo,
            'columna' => $columna,
            'hoja' => $hoja,
            'fila' => $fila,
            'motivo' => $motivo,
            'bloqueante' => $bloqueante,
        ];
    }

    private function texto(mixed $valor): string
    {
        if ($valor === null) {
            return '';
        }

        return trim((string) $valor);
    }
}