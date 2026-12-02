<?php

namespace App\Services\M06;

use App\Exceptions\M11ConflictoException;
use App\Models\M06ImportacionBonos;
use App\Models\M06ImportacionBonosIncidencia;
use App\Models\M06Liquidacion;
use App\Models\M06LiquidacionRevision;
use App\Models\Socio;
use App\Models\User;
use App\Services\Aportes\SocioPorRunResolver;
use App\Services\M05\VacacionesDecretoEvidenciaService;
use App\Support\BeneficioClaveOtorgamiento;
use App\Support\RunChileno;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M06ImportacionBonosService
{
    public function __construct(
        private readonly M06BonosAccesoM11 $acceso,
        private readonly M06BonosAuditoriaRegistro $auditoria,
        private readonly LectorBonosNavidadXlsx $lector,
        private readonly VacacionesDecretoEvidenciaService $decretosVacaciones,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function importar(
        User $actor,
        int $liquidacionId,
        string $perfilCodigo,
        int $perfilVersion,
        UploadedFile $archivo,
    ): array {
        $this->acceso->puedeImportar($actor);
        $liquidacion = $this->obligarLiquidacion($liquidacionId);
        if (! in_array($liquidacion->beneficio_codigo, ['NAVIDAD', 'VACACIONES'], true)) {
            throw new HttpException(422, 'La importación Excel aplica solo a liquidaciones Navidad o Vacaciones.');
        }
        if ($liquidacion->estado === 'CONFIRMADA') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La liquidación ya está confirmada.');
        }

        PerfilBonosSintetico::resolver($perfilCodigo, $perfilVersion);

        $maxBytes = (int) config('bienestar.bonos_masivos.max_bytes', 5 * 1024 * 1024);
        $tamano = $archivo->getSize() ?? 0;
        if ($tamano > $maxBytes) {
            throw new HttpException(422, 'El archivo supera el tamaño máximo permitido.');
        }
        if (strtolower($archivo->getClientOriginalExtension() ?: '') !== 'xlsx') {
            throw new HttpException(422, 'Solo se admiten archivos XLSX.');
        }

        $contenido = file_get_contents($archivo->getRealPath() ?: '');
        if ($contenido === false) {
            throw new HttpException(422, 'No fue posible leer el archivo enviado.');
        }
        $sha256 = hash('sha256', $contenido);

        $rutaTemporal = $archivo->getRealPath();
        if ($rutaTemporal) {
            try {
                IOFactory::load($rutaTemporal);
            } catch (\Throwable) {
                throw new HttpException(422, 'El archivo no es un libro Excel válido.');
            }
        }

        $existe = M06ImportacionBonos::query()
            ->where('liquidacion_id', $liquidacion->id)
            ->where('perfil_codigo', $perfilCodigo)
            ->where('sha256_archivo', $sha256)
            ->exists();
        if ($existe) {
            throw new M11ConflictoException('ARCHIVO_REPETIDO', 'Ya se registró esta importación para el lote y perfil.');
        }

        $perfil = PerfilBonosSintetico::resolver($perfilCodigo, $perfilVersion);
        $nombreAlmacen = 'bonos/importaciones/'.Str::uuid().'.xlsx';

        return DB::transaction(function () use (
            $actor,
            $liquidacion,
            $archivo,
            $perfilCodigo,
            $perfilVersion,
            $sha256,
            $contenido,
            $nombreAlmacen,
            $perfil,
            $liquidacionId,
        ) {
            Storage::disk('local')->put($nombreAlmacen, $contenido);

            $importacion = M06ImportacionBonos::query()->create([
                'liquidacion_id' => $liquidacion->id,
                'perfil_codigo' => $perfilCodigo,
                'perfil_version' => $perfilVersion,
                'sha256_archivo' => $sha256,
                'nombre_original' => $archivo->getClientOriginalName(),
                'ruta_interna' => $nombreAlmacen,
                'estado' => 'CARGADA',
                'creado_por' => $actor->id,
                'cargada_at' => now(),
            ]);

            $this->invalidarRevisionesActivas($liquidacion);

            try {
                $filas = $this->lector->filasDesdeRuta(Storage::disk('local')->path($nombreAlmacen), $perfil);
            } catch (\DomainException $e) {
                $importacion->estado = 'ARCHIVO_INVALIDO';
                $importacion->save();
                throw new HttpException(422, $e->getMessage());
            }

            $resultado = $this->procesarFilas($importacion, $liquidacion, $filas, $perfil);

            $liquidacion->importacion_activa_id = $importacion->id;
            $liquidacion->candidatos_generados_at = now();
            $liquidacion->origen_candidatos = 'EXCEL';
            if ($liquidacion->estado !== 'CONFIRMADA') {
                $liquidacion->estado = 'BORRADOR';
            }
            $liquidacion->save();

            $operacionId = hash('sha256', 'M06|IMPORT|'.$importacion->id);
            $this->auditoria->registrar('IMPORTACION_BONOS_CARGADA', $actor->id, [
                'liquidacion_id' => $liquidacion->id,
                'importacion_id' => $importacion->id,
                'sha256' => $sha256,
                'filas_incluidas' => $resultado['filas_incluidas'],
                'incidencias_bloqueantes' => $resultado['incidencias_bloqueantes'],
            ], (string) $liquidacion->id, $operacionId);

            return [
                'status' => 201,
                'body' => [
                    'data' => $this->proyectarImportacion($importacion->fresh(), true),
                ],
            ];
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function historial(User $actor, int $liquidacionId): array
    {
        $this->acceso->puedeConsultar($actor);
        $this->obligarLiquidacion($liquidacionId);

        $items = M06ImportacionBonos::query()
            ->where('liquidacion_id', $liquidacionId)
            ->orderByDesc('id')
            ->get()
            ->map(fn (M06ImportacionBonos $i) => $this->proyectarImportacion($i, false))
            ->all();

        return ['status' => 200, 'body' => ['data' => $items]];
    }

    /**
     * @param  list<array{hoja: string, numero_fila: int, valores: array<string, mixed>, formulas: array<string, bool>}>  $filas
     * @param  array<string, mixed>  $perfil
     * @return array{filas_incluidas: int, incidencias_bloqueantes: int}
     */
    private function procesarFilas(M06ImportacionBonos $importacion, M06Liquidacion $liquidacion, array $filas, array $perfil): array
    {
        DB::table('m06_liquidacion_candidatos')->where('liquidacion_id', $liquidacion->id)->delete();
        M06ImportacionBonosIncidencia::query()->where('importacion_id', $importacion->id)->delete();

        $socios = new SocioPorRunResolver();
        $sociosConUser = Socio::query()->with('user')->get()->keyBy('id');
        $runVistos = [];
        $candidatosPorSocio = [];
        $incidenciasInsert = [];
        $bloqueantes = 0;
        $totalIncidencias = 0;
        $filasTotal = 0;
        $filasIncluidas = 0;

        foreach ($filas as $filaLeida) {
            $filasTotal++;
            $valores = $filaLeida['valores'];
            $formulas = $filaLeida['formulas'];
            $hoja = $filaLeida['hoja'];
            $numeroFila = $filaLeida['numero_fila'];
            $incidenciasFila = [];
            $filaBloqueante = false;

            $camposPerfil = $liquidacion->beneficio_codigo === 'VACACIONES'
                ? ['nombre', 'apellidos', 'run', 'decreto_ref', 'respaldo_documento_id']
                : ['nombre', 'apellidos', 'run', 'importe_referencia'];
            foreach ($camposPerfil as $campo) {
                if (($formulas[$campo] ?? false)) {
                    $incidenciasFila[] = $this->incidenciaFila(
                        'FORMULA_EN_CAMPO',
                        $campo,
                        LectorBonosNavidadXlsx::columnaLetra($campo, $perfil),
                        $hoja,
                        $numeroFila,
                        'El campo contiene una fórmula; se requiere valor literal.',
                        true,
                        null,
                    );
                    $filaBloqueante = true;
                }
            }

            $nombre = $this->texto($valores['nombre'] ?? null);
            $apellidos = $this->texto($valores['apellidos'] ?? null);
            $runTexto = $this->texto($valores['run'] ?? null);
            $importeRefRaw = $valores['importe_referencia'] ?? null;

            if ($nombre === '') {
                $incidenciasFila[] = $this->incidenciaFila(
                    'CAMPO_AUSENTE',
                    'nombre',
                    LectorBonosNavidadXlsx::columnaLetra('nombre', $perfil),
                    $hoja,
                    $numeroFila,
                    'Nombre requerido.',
                    true,
                    null,
                );
                $filaBloqueante = true;
            }
            if ($apellidos === '') {
                $incidenciasFila[] = $this->incidenciaFila(
                    'CAMPO_AUSENTE',
                    'apellidos',
                    LectorBonosNavidadXlsx::columnaLetra('apellidos', $perfil),
                    $hoja,
                    $numeroFila,
                    'Apellidos requeridos.',
                    true,
                    null,
                );
                $filaBloqueante = true;
            }

            $socioId = null;
            $runNormalizado = null;
            if ($runTexto === '') {
                $incidenciasFila[] = $this->incidenciaFila(
                    'CAMPO_AUSENTE',
                    'run',
                    LectorBonosNavidadXlsx::columnaLetra('run', $perfil),
                    $hoja,
                    $numeroFila,
                    'RUN requerido.',
                    true,
                    null,
                );
                $filaBloqueante = true;
            } else {
                $runNormalizado = RunChileno::normalizar($runTexto);
                if (! RunChileno::valido($runTexto)) {
                    $incidenciasFila[] = $this->incidenciaFila(
                        'RUN_INVALIDO',
                        'run',
                        LectorBonosNavidadXlsx::columnaLetra('run', $perfil),
                        $hoja,
                        $numeroFila,
                        'RUN inválido o dígito verificador incorrecto.',
                        true,
                        null,
                    );
                    $filaBloqueante = true;
                } else {
                    if (isset($runVistos[$runNormalizado])) {
                        $incidenciasFila[] = $this->incidenciaFila(
                            'RUN_DUPLICADO',
                            'run',
                            LectorBonosNavidadXlsx::columnaLetra('run', $perfil),
                            $hoja,
                            $numeroFila,
                            'RUN duplicado en el archivo.',
                            true,
                            null,
                        );
                        $filaBloqueante = true;
                    } else {
                        $runVistos[$runNormalizado] = $numeroFila;
                    }

                    $socioId = $socios->socioIdPorRun($runNormalizado);
                    if ($socioId === null) {
                        $incidenciasFila[] = $this->incidenciaFila(
                            'RUN_DESCONOCIDO',
                            'run',
                            LectorBonosNavidadXlsx::columnaLetra('run', $perfil),
                            $hoja,
                            $numeroFila,
                            'No existe socio registrado para el RUN indicado.',
                            true,
                            null,
                        );
                        $filaBloqueante = true;
                    } elseif ($socioId !== null && $nombre !== '' && $apellidos !== '') {
                        $socio = $sociosConUser->get($socioId);
                        if ($socio !== null && ! $this->coincideIdentidad($nombre, $apellidos, (string) $socio->user?->name)) {
                            $incidenciasFila[] = $this->incidenciaFila(
                                'DISCREPANCIA_IDENTIDAD',
                                'nombre',
                                LectorBonosNavidadXlsx::columnaLetra('nombre', $perfil),
                                $hoja,
                                $numeroFila,
                                'Nombre o apellidos no coinciden con el padrón.',
                                true,
                                $socioId,
                            );
                            $filaBloqueante = true;
                        }
                    }
                }
            }

            $importeReferencia = $this->parseImporteReferencia($importeRefRaw);
            if ($liquidacion->beneficio_codigo !== 'VACACIONES' && $importeRefRaw !== null && $importeRefRaw !== '' && $importeReferencia === null) {
                $incidenciasFila[] = $this->incidenciaFila(
                    'IMPORTE_REF_INVALIDO',
                    'importe_referencia',
                    LectorBonosNavidadXlsx::columnaLetra('importe_referencia', $perfil),
                    $hoja,
                    $numeroFila,
                    'Importe de referencia no numérico.',
                    false,
                    $socioId,
                );
            }

            $evidenciaVac = null;
            if ($liquidacion->beneficio_codigo === 'VACACIONES') {
                foreach ($this->evaluarVacacionesEnFila(
                    $liquidacion,
                    $socioId,
                    $valores,
                    $perfil,
                    $hoja,
                    $numeroFila,
                ) as $inc) {
                    $incidenciasFila[] = $inc;
                    if ($inc['bloqueante']) {
                        $filaBloqueante = true;
                    }
                }
                if ($socioId !== null && ! $filaBloqueante) {
                    $respaldoId = (int) ($valores['respaldo_documento_id'] ?? 0);
                    try {
                        $evidenciaVac = $this->decretosVacaciones->leer($respaldoId);
                    } catch (\DomainException) {
                        $filaBloqueante = true;
                    }
                }
            }

            foreach ($incidenciasFila as $inc) {
                $incidenciasInsert[] = array_merge($inc, ['importacion_id' => $importacion->id]);
                $totalIncidencias++;
                if ($inc['bloqueante']) {
                    $bloqueantes++;
                }
            }

            if ($socioId !== null && ! $filaBloqueante) {
                $hechos = [
                    'origen' => 'EXCEL',
                    'importacion_id' => $importacion->id,
                    'hoja' => $hoja,
                    'fila' => $numeroFila,
                    'run' => $runNormalizado,
                    'nombre_archivo' => $nombre,
                    'apellidos_archivo' => $apellidos,
                    'importe_referencia_clp' => $importeReferencia,
                ];
                if ($evidenciaVac !== null) {
                    $hechos['decreto_ref'] = $evidenciaVac['decreto_ref'];
                    $hechos['respaldo_documento_id'] = (int) ($valores['respaldo_documento_id'] ?? 0);
                    $hechos['unidad_acreditada'] = $evidenciaVac['unidad_acreditada'];
                    $hechos['dias_habiles_continuos'] = $evidenciaVac['dias_habiles_continuos'];
                    $hechos['clave_otorgamiento_preview'] = BeneficioClaveOtorgamiento::generarVacaciones(
                        $socioId,
                        $liquidacion->periodo_clave,
                        $evidenciaVac['unidad_acreditada'],
                    );
                }
                $candidatosPorSocio[$socioId] = [
                    'socio_id' => $socioId,
                    'decision' => 'INCLUIDO',
                    'motivo' => null,
                    'hechos' => $hechos,
                ];
                $filasIncluidas++;
            } elseif ($socioId !== null && $filaBloqueante) {
                $candidatosPorSocio[$socioId] = [
                    'socio_id' => $socioId,
                    'decision' => 'EXCLUIDO',
                    'motivo' => 'Incidencia bloqueante en importación Excel.',
                    'hechos' => [
                        'origen' => 'EXCEL',
                        'importacion_id' => $importacion->id,
                        'hoja' => $hoja,
                        'fila' => $numeroFila,
                        'incidencia_bloqueante' => true,
                    ],
                ];
            }
        }

        if ($incidenciasInsert !== []) {
            foreach (array_chunk($incidenciasInsert, 200) as $lote) {
                DB::table('m06_importacion_bonos_incidencias')->insert($lote);
            }
        }

        foreach ($candidatosPorSocio as $c) {
            DB::table('m06_liquidacion_candidatos')->insert([
                'liquidacion_id' => $liquidacion->id,
                'socio_id' => $c['socio_id'],
                'decision' => $c['decision'],
                'motivo' => $c['motivo'],
                'hechos_m02' => json_encode($c['hechos'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $importacion->filas_total = $filasTotal;
        $importacion->filas_incluidas = $filasIncluidas;
        $importacion->incidencias_total = $totalIncidencias;
        $importacion->incidencias_bloqueantes = $bloqueantes;
        $importacion->estado = $bloqueantes > 0 ? 'CON_INCIDENCIAS' : 'LISTA';
        $importacion->save();

        return [
            'filas_incluidas' => $filasIncluidas,
            'incidencias_bloqueantes' => $bloqueantes,
        ];
    }

    private function invalidarRevisionesActivas(M06Liquidacion $liquidacion): void
    {
        $revisiones = M06LiquidacionRevision::query()
            ->where('liquidacion_id', $liquidacion->id)
            ->where('estado', '!=', 'CONFIRMADA')
            ->get();
        if ($revisiones->isEmpty()) {
            return;
        }
        foreach ($revisiones as $revision) {
            $revision->delete();
        }
        $liquidacion->revision_activa_id = null;
        if ($liquidacion->estado !== 'CONFIRMADA') {
            $liquidacion->estado = 'BORRADOR';
        }
        $liquidacion->version = (int) $liquidacion->version + 1;
        $liquidacion->save();
    }

  /**
   * @return array<string, mixed>
   */
    private function incidenciaFila(
        string $codigo,
        string $campo,
        ?string $columna,
        string $hoja,
        int $fila,
        string $mensaje,
        bool $bloqueante,
        ?int $socioId,
    ): array {
        return [
            'hoja' => $hoja,
            'numero_fila' => $fila,
            'columna' => $columna,
            'codigo' => $codigo,
            'mensaje' => $mensaje,
            'bloqueante' => $bloqueante,
            'socio_id' => $socioId,
            'created_at' => now(),
        ];
    }

    private function texto(mixed $valor): string
    {
        if ($valor === null) {
            return '';
        }

        return trim((string) $valor);
    }

    private function parseImporteReferencia(mixed $raw): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_int($raw)) {
            return $raw;
        }
        if (is_float($raw)) {
            return (int) round($raw);
        }
        $texto = str_replace(['.', ' '], '', (string) $raw);
        $texto = str_replace(',', '.', $texto);
        if (! is_numeric($texto)) {
            return null;
        }

        return (int) round((float) $texto);
    }

    private function coincideIdentidad(string $nombre, string $apellidos, string $nombrePadron): bool
    {
        $normalizar = static fn (string $t) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($t)) ?? '');
        $archivo = $normalizar($nombre.' '.$apellidos);
        $padron = $normalizar($nombrePadron);

        return $archivo === $padron;
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectarImportacion(M06ImportacionBonos $importacion, bool $conIncidencias): array
    {
        $data = [
            'importacion_id' => (int) $importacion->id,
            'liquidacion_id' => (int) $importacion->liquidacion_id,
            'perfil_codigo' => $importacion->perfil_codigo,
            'perfil_version' => (int) $importacion->perfil_version,
            'sha256_archivo' => $importacion->sha256_archivo,
            'nombre_original' => $importacion->nombre_original,
            'estado' => $importacion->estado,
            'filas_total' => (int) $importacion->filas_total,
            'filas_incluidas' => (int) $importacion->filas_incluidas,
            'incidencias_total' => (int) $importacion->incidencias_total,
            'incidencias_bloqueantes' => (int) $importacion->incidencias_bloqueantes,
            'cargada_at' => $importacion->cargada_at?->toIso8601String(),
        ];
        if ($conIncidencias) {
            $data['incidencias'] = M06ImportacionBonosIncidencia::query()
                ->where('importacion_id', $importacion->id)
                ->orderBy('numero_fila')
                ->get()
                ->map(fn (M06ImportacionBonosIncidencia $i) => [
                    'hoja' => $i->hoja,
                    'numero_fila' => (int) $i->numero_fila,
                    'columna' => $i->columna,
                    'codigo' => $i->codigo,
                    'mensaje' => $i->mensaje,
                    'bloqueante' => $i->bloqueante,
                    'socio_id' => $i->socio_id,
                ])
                ->all();
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $valores
     * @param  array<string, mixed>  $perfil
     * @return list<array<string, mixed>>
     */
    private function evaluarVacacionesEnFila(
        M06Liquidacion $liquidacion,
        ?int $socioId,
        array $valores,
        array $perfil,
        string $hoja,
        int $numeroFila,
    ): array {
        $incidencias = [];
        $decretoRef = $this->texto($valores['decreto_ref'] ?? null);
        $respaldoRaw = $valores['respaldo_documento_id'] ?? null;
        if ($decretoRef === '') {
            $incidencias[] = $this->incidenciaFila(
                'DECRETO_REF_AUSENTE',
                'decreto_ref',
                LectorBonosNavidadXlsx::columnaLetra('decreto_ref', $perfil),
                $hoja,
                $numeroFila,
                'Referencia de decreto requerida.',
                true,
                $socioId,
            );

            return $incidencias;
        }
        if ($respaldoRaw === null || $respaldoRaw === '') {
            $incidencias[] = $this->incidenciaFila(
                'RESPALDO_AUSENTE',
                'respaldo_documento_id',
                LectorBonosNavidadXlsx::columnaLetra('respaldo_documento_id', $perfil),
                $hoja,
                $numeroFila,
                'Identificador de respaldo requerido.',
                true,
                $socioId,
            );

            return $incidencias;
        }
        $respaldoId = filter_var($respaldoRaw, FILTER_VALIDATE_INT);
        if ($respaldoId === false || $respaldoId < 1) {
            $incidencias[] = $this->incidenciaFila(
                'RESPALDO_INVALIDO',
                'respaldo_documento_id',
                LectorBonosNavidadXlsx::columnaLetra('respaldo_documento_id', $perfil),
                $hoja,
                $numeroFila,
                'Respaldo documento inválido.',
                true,
                $socioId,
            );

            return $incidencias;
        }
        if ($socioId === null) {
            return $incidencias;
        }
        foreach ($this->decretosVacaciones->validarContraFila($socioId, $liquidacion->periodo_clave, $decretoRef, $respaldoId) as $msg) {
            $codigo = str_contains($msg, 'socio') ? 'DECRETO_OTRO_SOCIO' : 'DECRETO_INVALIDO';
            $incidencias[] = $this->incidenciaFila(
                $codigo,
                'decreto_ref',
                LectorBonosNavidadXlsx::columnaLetra('decreto_ref', $perfil),
                $hoja,
                $numeroFila,
                $msg,
                true,
                $socioId,
            );
        }
        try {
            $ev = $this->decretosVacaciones->leer($respaldoId);
        } catch (\DomainException $e) {
            $incidencias[] = $this->incidenciaFila(
                'RESPALDO_NO_VALIDO',
                'respaldo_documento_id',
                LectorBonosNavidadXlsx::columnaLetra('respaldo_documento_id', $perfil),
                $hoja,
                $numeroFila,
                $e->getMessage(),
                true,
                $socioId,
            );

            return $incidencias;
        }
        if ($ev['dias_habiles_continuos'] < BeneficioClaveOtorgamiento::MIN_DIAS_HABILES_VACACIONES) {
            $incidencias[] = $this->incidenciaFila(
                'DIAS_INSUFICIENTES',
                'respaldo_documento_id',
                LectorBonosNavidadXlsx::columnaLetra('respaldo_documento_id', $perfil),
                $hoja,
                $numeroFila,
                'Los días hábiles acreditados son insuficientes (mínimo 10).',
                true,
                $socioId,
            );
        }

        return $incidencias;
    }

    private function obligarLiquidacion(int $id): M06Liquidacion
    {
        $l = M06Liquidacion::query()->find($id);
        if ($l === null) {
            throw new HttpException(404);
        }

        return $l;
    }
}