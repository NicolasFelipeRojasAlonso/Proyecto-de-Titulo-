<?php

namespace App\Services\M05;

use App\Exceptions\M11ConflictoException;
use App\Models\BeneficioSolicitud;
use App\Models\BeneficioSolicitudDocumento;
use App\Models\Socio;
use App\Models\BeneficioSolicitudHistorial;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use App\Services\M14\M14CalculoPorcentajeService;
use App\Services\M14\M14ResolucionVersionService;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M05BeneficiosSolicitudService
{
    public const RECURSO_TIPO = 'beneficio_solicitud';

  private const ACCION_ENVIAR = 'BENEFICIO_ENVIAR';

    public function __construct(
        private readonly M05Pv03ColegiadaSinteticaPolicy $politicaColegiada,
        private readonly M05BeneficiosAccesoM11 $acceso,
        private readonly M05ElegibilidadService $elegibilidad,
        private readonly M05BeneficioReglaDatosService $reglaDatos,
        private readonly M14ResolucionVersionService $resolucion,
        private readonly M14CalculoPorcentajeService $calculo,
        private readonly M05BeneficiosAuditoriaRegistro $auditoria,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function crearBorrador(User $user, string $beneficioCodigo): array
    {
        $socio = $this->acceso->socioDesdeSesion($user);
        $this->acceso->puedeCrear($user, $socio);

        $regla = DB::table('reglas_configuracion')
            ->where('codigo', $beneficioCodigo)
            ->where('clase', 'BENEFICIO')
            ->first();
        if (! $regla) {
            throw new HttpException(404);
        }
        $agenda = $this->resolucion->resolverEstadoAgenda((int) $regla->id);
        if ($agenda['estado_efectivo'] !== 'VIGENTE' || $agenda['version_id'] === null) {
            throw new HttpException(422, 'El beneficio no está abierto a postulación en la fecha de referencia.');
        }
        if ($beneficioCodigo === 'FALLECIMIENTO_AFILIADO') {
            throw new HttpException(422, 'El fallecimiento del afiliado se registra por vía administrativa del Comité.');
        }

        $solicitud = BeneficioSolicitud::query()->create([
            'socio_id' => $socio->id,
            'beneficio_codigo' => $beneficioCodigo,
            'regla_id' => (int) $regla->id,
            'estado' => 'BORRADOR',
            'revision' => 1,
        ]);

        return ['status' => 201, 'body' => ['data' => $this->proyectar($solicitud->fresh('documentos'))]];
    }

    /**
     * @param  array{
     *   fecha_evento?: string,
     *   carga_id?: int|null,
     *   fecha_referencia_regla?: string|null,
     *   periodo_escolar?: string|null,
     *   categoria_estudio?: string|null
     * }  $datos
     * @return array{status: int, body: array<string, mixed>}
     */
    public function actualizarBorrador(User $user, int $id, int $versionEsperada, array $datos): array
    {
        $solicitud = $this->obligarPropia($user, $id);
        if ($solicitud->estado !== 'BORRADOR') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo se editan borradores.');
        }
        if ((int) $solicitud->revision !== $versionEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión del borrador no coincide.');
        }

        $fechaEvento = $datos['fecha_evento'] ?? $solicitud->fecha_evento?->toDateString();
        $cargaId = array_key_exists('carga_id', $datos) ? $datos['carga_id'] : $solicitud->carga_id;
        $periodoEscolar = $datos['periodo_escolar'] ?? $solicitud->periodo_escolar;
        $categoriaEstudio = $datos['categoria_estudio'] ?? $solicitud->categoria_estudio;
        $eventoCatastrofe = $datos['evento_catastrofe'] ?? $solicitud->evento_catastrofe;
        $fuenteInforme = $datos['fuente_informe'] ?? $solicitud->fuente_informe;
        $afectacion = $datos['afectacion_acreditada'] ?? $solicitud->afectacion_acreditada;
        $fechaRef = $datos['fecha_referencia_regla'] ?? $fechaEvento ?? $this->resolucion->fechaCivil();

        $solicitud->fecha_referencia_regla = $fechaRef;
        $regla = $this->reglaDatos->datosVigentes($solicitud);
        $eval = $this->evaluarElegibilidadBorrador(
            $solicitud,
            $regla,
            $fechaEvento,
            $cargaId,
            $periodoEscolar,
            $categoriaEstudio,
            $eventoCatastrofe,
            $fuenteInforme,
            $afectacion,
        );
        if ($eval !== null && ! $eval['ok']) {
            throw new HttpException(422, implode(' ', $eval['errores']));
        }

        $solicitud->fecha_evento = $fechaEvento;
        $solicitud->carga_id = $cargaId;
        $solicitud->periodo_escolar = $periodoEscolar;
        $solicitud->categoria_estudio = $categoriaEstudio;
        $solicitud->evento_catastrofe = $eventoCatastrofe;
        $solicitud->fuente_informe = $fuenteInforme;
        $solicitud->afectacion_acreditada = $afectacion;
        if ($solicitud->beneficio_codigo === 'ENFERMEDAD_CATASTROFICA' && $eval !== null && $eval['ok']) {
            $solicitud->clasificacion_operativa = (string) ($eval['hechos']['clasificacion_operativa'] ?? 'CATASTROFICA_POR_VALIDAR');
        }
        $solicitud->revision = (int) $solicitud->revision + 1;
        $solicitud->save();

        return ['status' => 200, 'body' => ['data' => $this->proyectar($solicitud->fresh('documentos'))]];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function previsualizar(User $user, int $id): array
    {
        $solicitud = $this->obligarPropia($user, $id);
        if ($solicitud->estado !== 'BORRADOR') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo se previsualizan borradores.');
        }

        $preview = $this->resolverCalculoVigente($solicitud);
        if (isset($preview['code'])) {
            throw new M11ConflictoException($preview['code'], $this->mensajeCodigo($preview['code']));
        }

        return [
            'status' => 200,
            'body' => [
                'data' => [
                    'solicitud_id' => (int) $solicitud->id,
                    'revision' => (int) $solicitud->revision,
                    'regla_version_id' => $preview['regla_version_id'],
                    'base_version_id' => $preview['base_version_id'],
                    'calculo' => $preview['calculo'],
                    'documento_ids' => $solicitud->documentos->pluck('id')->all(),
                ],
            ],
        ];
    }

    /**
     * @param  array{version_esperada: int, regla_version_esperada_id: int, base_version_esperada_id: int|null, documento_ids?: list<int>}  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function enviar(
        User $user,
        int $id,
        array $payload,
        string $idempotencyKey,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $solicitud = $this->obligarPropia($user, $id);
        $previo = $this->buscarIdempotencia($user, $id, $clave);
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        if ($solicitud->estado !== 'BORRADOR') {
            if ($solicitud->estado === 'PENDIENTE' && $solicitud->idempotency_envio === $clave) {
                return ['status' => 200, 'body' => ['data' => $this->proyectar($solicitud)]];
            }
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La solicitud ya fue enviada.');
        }

        if ((int) $solicitud->revision !== (int) $payload['version_esperada']) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión del borrador no coincide.');
        }

        $preview = $this->resolverCalculoVigente($solicitud);
        if (isset($preview['code']) && $preview['code'] === 'BASE_NO_VIGENTE') {
            throw new M11ConflictoException('BASE_NO_VIGENTE', 'No hay base vigente para la fecha de referencia.');
        }

        $reglaEsperada = (int) $payload['regla_version_esperada_id'];
        $baseEsperada = $payload['base_version_esperada_id'] !== null ? (int) $payload['base_version_esperada_id'] : null;

        if ((int) $preview['regla_version_id'] !== $reglaEsperada
            || (int) ($preview['base_version_id'] ?? 0) !== (int) ($baseEsperada ?? 0)) {
            throw new M11ConflictoException('REGLA_CAMBIADA', 'La configuración cambió; revise el importe y vuelva a confirmar.');
        }

        $reglaDatos = $this->reglaDatos->datosVigentes($solicitud);
        $this->obligarCamposMinimos($solicitud);

        $eval = $this->evaluarElegibilidadEnvio($solicitud, $reglaDatos);
        if (! $eval['ok']) {
            throw new HttpException(422, implode(' ', $eval['errores']));
        }

        $docIds = array_map('intval', $payload['documento_ids'] ?? []);
        $this->validarDocumentosRequeridos($solicitud, $reglaDatos, $docIds);

        $claveCanon = $this->claveCanonica($solicitud);
        if (DB::table('beneficios_otorgamiento_reservas')->where('clave_canonica', $claveCanon)->exists()) {
            throw new M11ConflictoException('OTORGAMIENTO_DUPLICADO', 'Ya existe una solicitud para este evento.');
        }

        $calculo = $preview['calculo'];
        $operacionId = hash('sha256', 'M05|ENVIAR|'.$user->id.'|'.$id.'|'.Str::uuid());

        $solicitudId = (int) $solicitud->id;

        return DB::transaction(function () use ($user, $solicitud, $solicitudId, $clave, $preview, $eval, $calculo, $claveCanon, $operacionId) {
            try {
                DB::table('beneficios_otorgamiento_reservas')->insert([
                    'clave_canonica' => $claveCanon,
                    'beneficio_codigo' => $solicitud->beneficio_codigo,
                    'socio_id' => $solicitud->socio_id,
                    'solicitud_id' => $solicitud->id,
                    'estado' => 'RESERVADO',
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                throw new M11ConflictoException('OTORGAMIENTO_DUPLICADO', 'Ya existe una solicitud para este evento.');
            }

            $solicitud->estado = 'PENDIENTE';
            $solicitud->revision_expediente = 1;
            $solicitud->modalidad_resolucion = $this->politicaColegiada->modalidadParaBeneficio((string) $solicitud->beneficio_codigo);
            $solicitud->regla_version_id = (int) $preview['regla_version_id'];
            $solicitud->base_version_id = $preview['base_version_id'] !== null ? (int) $preview['base_version_id'] : null;
            $solicitud->base_clp = (int) $calculo['base_clp'];
            $solicitud->tasa_pct = (string) $calculo['tasa_pct'];
            $solicitud->importe_exacto_clp = (string) $calculo['importe_exacto_clp'];
            $solicitud->importe_calculado_clp = (int) $calculo['importe_redondeado_clp'];
            $solicitud->elegibilidad = $this->elegibilidadParaPersistencia($solicitud->beneficio_codigo, $eval['hechos']);
            if ($solicitud->beneficio_codigo === 'ENFERMEDAD_CATASTROFICA') {
                $solicitud->clasificacion_operativa = (string) ($eval['hechos']['clasificacion_operativa'] ?? 'CATASTROFICA_POR_VALIDAR');
            }
            $solicitud->calculo_snapshot = $preview;
            $solicitud->idempotency_envio = $clave;
            $solicitud->folio = sprintf('BEN-%s-%03d', now()->format('Y'), (int) $solicitud->id);
            $solicitud->save();

            BeneficioSolicitudHistorial::query()->create([
                'solicitud_id' => $solicitud->id,
                'actor_id' => $user->id,
                'accion' => 'enviada',
                'detalle_interno' => 'Solicitud enviada al Comité.',
                'mensaje_socio' => null,
                'revision_expediente' => (int) $solicitud->revision_expediente,
                'created_at' => now('UTC'),
            ]);

            $this->auditoria->solicitudEnviada(
                $user->id,
                (int) $solicitud->id,
                (string) $solicitud->folio,
                [
                    'beneficio_codigo' => $solicitud->beneficio_codigo,
                    'regla_version_id' => $solicitud->regla_version_id,
                    'base_version_id' => $solicitud->base_version_id,
                    'importe_calculado_clp' => $solicitud->importe_calculado_clp,
                ],
                $operacionId,
            );

            $body = ['data' => $this->proyectar($solicitud->fresh())];
            $this->persistirIdempotencia($user, $clave, $solicitudId, 200, $body);

            return ['status' => 200, 'body' => $body];
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function adjuntarDocumento(User $user, int $id, string $proposito, UploadedFile $archivo): array
    {
        $solicitud = $this->obligarPropia($user, $id);
        if ($solicitud->estado !== 'BORRADOR') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo se adjuntan documentos en borrador.');
        }
        $this->validarArchivo($archivo);

        $path = $archivo->store("beneficios/{$solicitud->id}", 'local');
        $sensibilidad = in_array($proposito, ['informe_especialista', 'certificado_especialista'], true)
            ? 'CLINICO'
            : 'ESTANDAR';
        $doc = BeneficioSolicitudDocumento::query()->create([
            'solicitud_id' => $solicitud->id,
            'proposito' => $proposito,
            'sensibilidad' => $sensibilidad,
            'nombre_original' => $archivo->getClientOriginalName(),
            'mime' => $archivo->getMimeType() ?? 'application/octet-stream',
            'tamano_bytes' => $archivo->getSize() ?? 0,
            'ruta_interna' => $path,
            'creado_at' => now(),
        ]);

        $solicitud->revision = (int) $solicitud->revision + 1;
        $solicitud->save();

        return [
            'status' => 201,
            'body' => [
                'data' => [
                    'documento_id' => (int) $doc->id,
                    'proposito' => $proposito,
                    'revision' => (int) $solicitud->revision,
                ],
            ],
        ];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function adjuntarDocumentoSubsanacion(User $user, int $id, string $proposito, UploadedFile $archivo): array
    {
        $socio = $this->acceso->socioDesdeSesion($user);
        $this->acceso->puedeConsultarPropia($user, $socio);
        $solicitud = BeneficioSolicitud::query()->with('documentos')->find($id);
        if ($solicitud === null || (int) $solicitud->socio_id !== (int) $socio->id) {
            throw new HttpException(404);
        }
        if ($solicitud->estado !== 'OBSERVADA') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo se adjunta subsanación en expedientes observados.');
        }
        $this->validarArchivo($archivo);

        $path = $archivo->store("beneficios/{$solicitud->id}/subsanacion", 'local');
        $doc = BeneficioSolicitudDocumento::query()->create([
            'solicitud_id' => $solicitud->id,
            'proposito' => $proposito,
            'sensibilidad' => in_array($proposito, ['informe_especialista', 'certificado_especialista'], true) ? 'CLINICO' : 'ESTANDAR',
            'es_subsanacion' => true,
            'nombre_original' => $archivo->getClientOriginalName(),
            'mime' => $archivo->getMimeType() ?? 'application/octet-stream',
            'tamano_bytes' => $archivo->getSize() ?? 0,
            'ruta_interna' => $path,
            'creado_at' => now(),
        ]);

        return [
            'status' => 201,
            'body' => [
                'data' => [
                    'documento_id' => (int) $doc->id,
                    'proposito' => $proposito,
                    'es_subsanacion' => true,
                ],
            ],
        ];
    }

    public function mostrar(User $user, int $id): array
    {
        $socio = $this->acceso->socioDesdeSesion($user);
        $this->acceso->puedeConsultarPropia($user, $socio);
        $solicitud = BeneficioSolicitud::query()->with(['documentos'])->find($id);
        if ($solicitud === null || (int) $solicitud->socio_id !== (int) $socio->id) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
        }

        return ['data' => $this->proyectar($solicitud)];
    }

    /**
     * @return array{data: list<array<string, mixed>>}
     */
    public function listar(User $user): array
    {
        $socio = $this->acceso->socioDesdeSesion($user);
        $this->acceso->puedeConsultarPropia($user, $socio);
        $items = BeneficioSolicitud::query()
            ->where('socio_id', $socio->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (BeneficioSolicitud $s) => $this->proyectar($s))
            ->all();

        return ['data' => $items];
    }

    /**
     * @return array{
     *   regla_version_id: int,
     *   base_version_id: int|null,
     *   calculo: array<string, mixed>,
     *   code?: string
     * }
     */
    private function resolverCalculoVigente(BeneficioSolicitud $solicitud): array
    {
        $fechaRef = $solicitud->fecha_referencia_regla?->toDateString()
            ?? $solicitud->fecha_evento?->toDateString()
            ?? $this->resolucion->fechaCivil();

        $reglaId = (int) $solicitud->regla_id;
        $agenda = $this->resolucion->resolverEstadoAgenda($reglaId, $fechaRef);
        if ($agenda['estado_efectivo'] !== 'VIGENTE' || $agenda['version_id'] === null) {
            return ['regla_version_id' => 0, 'base_version_id' => null, 'calculo' => [], 'code' => 'BASE_NO_VIGENTE'];
        }

        $version = DB::table('configuracion_versiones')->where('id', $agenda['version_id'])->first();
        $datos = json_decode($version->datos, true, 512, JSON_THROW_ON_ERROR);
        if (! isset($datos['calculo']['metodo']) || $datos['calculo']['metodo'] !== 'PORCENTAJE_BASE') {
            return ['regla_version_id' => (int) $version->id, 'base_version_id' => null, 'calculo' => [], 'code' => 'BASE_NO_VIGENTE'];
        }

        $calculo = $this->calculo->calcular(
            $this->resolucion,
            (string) $datos['calculo']['base_codigo'],
            (string) $datos['calculo']['tasa_pct'],
            $fechaRef,
            (string) ($datos['calculo']['redondeo_codigo'] ?? 'HALF_UP'),
        );

        if (isset($calculo['code'])) {
            return [
                'regla_version_id' => (int) $version->id,
                'base_version_id' => null,
                'calculo' => $calculo,
                'code' => $calculo['code'],
            ];
        }

        return [
            'regla_version_id' => (int) $version->id,
            'base_version_id' => $calculo['base_version_id'],
            'calculo' => $calculo,
        ];
    }

    private function claveCanonica(BeneficioSolicitud $solicitud): string
    {
        $reglaDatos = $this->reglaDatos->datosVigentes($solicitud);
        $unidad = (string) (($reglaDatos['otorgamiento_unidad'] ?? 'EVENTO'));

        $partes = [
            $solicitud->beneficio_codigo,
            (string) $solicitud->socio_id,
            (string) ($solicitud->carga_id ?? ''),
        ];

        if ($unidad === 'PERIODO_ESCOLAR') {
            $partes[] = (string) ($solicitud->periodo_escolar ?? '');
        } else {
            $partes[] = $solicitud->fecha_evento?->toDateString() ?? '';
        }

        return hash('sha256', implode('|', $partes));
    }

    /**
     * @param  array<string, mixed>  $reglaDatos
     * @return array{ok: bool, hechos: array<string, mixed>, errores: list<string>}|null
     */
    private function evaluarElegibilidadBorrador(
        BeneficioSolicitud $solicitud,
        array $reglaDatos,
        ?string $fechaEvento,
        ?int $cargaId,
        ?string $periodoEscolar,
        ?string $categoriaEstudio,
        ?string $eventoCatastrofe = null,
        ?string $fuenteInforme = null,
        ?string $afectacion = null,
    ): ?array {
        return match ($solicitud->beneficio_codigo) {
            'NACIMIENTO' => $fechaEvento !== null
                ? $this->elegibilidad->evaluarNacimiento($solicitud->socio, $fechaEvento, $cargaId, false)
                : null,
            'ESCOLARIDAD' => ($periodoEscolar !== null && $categoriaEstudio !== null)
                ? $this->elegibilidad->evaluarEscolaridad(
                    $solicitud->socio,
                    $periodoEscolar,
                    $categoriaEstudio,
                    $cargaId,
                    $reglaDatos,
                )
                : null,
            'FALLECIMIENTO_FAMILIAR' => $fechaEvento !== null
                ? $this->elegibilidad->evaluarFallecimientoFamiliar($solicitud->socio, $fechaEvento, $cargaId, $reglaDatos)
                : null,
            'ENFERMEDAD_CATASTROFICA' => $fechaEvento !== null
                ? $this->elegibilidad->evaluarEnfermedadCatastrofica($solicitud->socio, $fechaEvento, $reglaDatos)
                : null,
            'CATASTROFE_SINIESTRO' => ($fechaEvento !== null && $eventoCatastrofe !== null && $fuenteInforme !== null)
                ? $this->elegibilidad->evaluarCatastrofeSiniestro(
                    $solicitud->socio,
                    $fechaEvento,
                    $eventoCatastrofe,
                    $fuenteInforme,
                    $afectacion,
                    $reglaDatos,
                )
                : null,
            'FALLECIMIENTO_AFILIADO' => $fechaEvento !== null
                ? $this->elegibilidad->evaluarFallecimientoAfiliado($solicitud->socio, $fechaEvento, $reglaDatos)
                : null,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $reglaDatos
     * @return array{ok: bool, hechos: array<string, mixed>, errores: list<string>}
     */
    private function evaluarElegibilidadEnvio(BeneficioSolicitud $solicitud, array $reglaDatos): array
    {
        return match ($solicitud->beneficio_codigo) {
            'NACIMIENTO' => $this->elegibilidad->evaluarNacimiento(
                $solicitud->socio,
                $solicitud->fecha_evento->toDateString(),
                (int) $solicitud->carga_id,
                true,
                $solicitud->relationLoaded('documentos')
                    ? $solicitud->documentos->contains(fn ($d) => $d->proposito === 'certificado_nacimiento')
                    : $solicitud->documentos()->where('proposito', 'certificado_nacimiento')->exists(),
            ),
            'ESCOLARIDAD' => $this->elegibilidad->evaluarEscolaridad(
                $solicitud->socio,
                (string) $solicitud->periodo_escolar,
                (string) $solicitud->categoria_estudio,
                (int) $solicitud->carga_id,
                $reglaDatos,
            ),
            'FALLECIMIENTO_FAMILIAR' => $this->elegibilidad->evaluarFallecimientoFamiliar(
                $solicitud->socio,
                $solicitud->fecha_evento->toDateString(),
                (int) $solicitud->carga_id,
                $reglaDatos,
            ),
            'ENFERMEDAD_CATASTROFICA' => $this->elegibilidad->evaluarEnfermedadCatastrofica(
                $solicitud->socio,
                $solicitud->fecha_evento->toDateString(),
                $reglaDatos,
            ),
            'CATASTROFE_SINIESTRO' => $this->elegibilidad->evaluarCatastrofeSiniestro(
                $solicitud->socio,
                $solicitud->fecha_evento->toDateString(),
                (string) $solicitud->evento_catastrofe,
                (string) $solicitud->fuente_informe,
                (string) $solicitud->afectacion_acreditada,
                $reglaDatos,
            ),
            'FALLECIMIENTO_AFILIADO' => $this->elegibilidad->evaluarFallecimientoAfiliado(
                $solicitud->socio,
                $solicitud->fecha_evento->toDateString(),
                $reglaDatos,
            ),
            default => throw new HttpException(422, 'Beneficio no habilitado en piloto.'),
        };
    }

    private function obligarCamposMinimos(BeneficioSolicitud $solicitud): void
    {
        $reglaDatos = $this->reglaDatos->datosVigentes($solicitud);
        $requiereCarga = (bool) ($reglaDatos['requiere_carga'] ?? true);
        if ($requiereCarga && $solicitud->carga_id === null) {
            throw new HttpException(422, 'Complete la carga familiar.');
        }

        if ($solicitud->beneficio_codigo === 'ESCOLARIDAD') {
            if ($solicitud->periodo_escolar === null || $solicitud->categoria_estudio === null) {
                throw new HttpException(422, 'Complete período escolar y categoría de estudio.');
            }

            return;
        }

        if ($solicitud->beneficio_codigo === 'CATASTROFE_SINIESTRO') {
            if ($solicitud->fecha_evento === null || $solicitud->evento_catastrofe === null
                || $solicitud->fuente_informe === null || $solicitud->afectacion_acreditada === null) {
                throw new HttpException(422, 'Complete evento, fecha, fuente y afectación.');
            }

            return;
        }

        if ($solicitud->fecha_evento === null) {
            throw new HttpException(422, 'Complete fecha del evento.');
        }
    }

    /**
     * @param  array<string, mixed>  $reglaDatos
     * @param  list<int>  $docIds
     */
    private function validarDocumentosRequeridos(BeneficioSolicitud $solicitud, array $reglaDatos, array $docIds): void
    {
        $requeridos = $reglaDatos['requisitos_documento'] ?? match ($solicitud->beneficio_codigo) {
            'NACIMIENTO' => ['certificado_nacimiento'],
            'ESCOLARIDAD' => ['certificado_alumno_regular'],
            'FALLECIMIENTO_FAMILIAR' => ['certificado_defuncion'],
            'ENFERMEDAD_CATASTROFICA' => ['certificado_especialista', 'informe_especialista'],
            'CATASTROFE_SINIESTRO' => ['certificado_fibe', 'informe_tecnico_institucion'],
            'FALLECIMIENTO_AFILIADO' => ['certificado_defuncion_afiliado'],
            default => [],
        };
        $requiereUnoDe = (bool) ($reglaDatos['requisitos_documento_uno_de'] ?? in_array(
            $solicitud->beneficio_codigo,
            ['ENFERMEDAD_CATASTROFICA', 'CATASTROFE_SINIESTRO'],
            true,
        ));

        $adjuntos = $solicitud->documentos;
        if ($adjuntos->isEmpty()) {
            throw new HttpException(422, 'Faltan documentos requeridos.');
        }

        if ($requiereUnoDe) {
            $tieneAlguno = $adjuntos->contains(fn ($d) => in_array($d->proposito, $requeridos, true));
            if (! $tieneAlguno) {
                throw new HttpException(422, 'Falta al menos un documento respaldatorio autorizado.');
            }
        } else {
            foreach ($requeridos as $proposito) {
                $tiene = $adjuntos->contains(fn ($d) => $d->proposito === $proposito);
                if (! $tiene) {
                    throw new HttpException(422, "Falta documento: {$proposito}.");
                }
            }
        }

        $propositosValidos = $requeridos;
        foreach ($adjuntos as $doc) {
            if ($docIds !== [] && ! in_array((int) $doc->id, $docIds, true)) {
                continue;
            }
            if (! in_array($doc->proposito, $propositosValidos, true)) {
                throw new HttpException(422, 'Documento no válido para este beneficio.');
            }
        }

        if ($docIds !== []) {
            $validos = $adjuntos->whereIn('id', $docIds)->count();
            if ($validos !== count($docIds)) {
                throw new HttpException(422, 'Documento fuera del borrador.');
            }
        }
    }

    private function obligarPropia(User $user, int $id): BeneficioSolicitud
    {
        $solicitud = BeneficioSolicitud::query()->with(['documentos', 'socio'])->find($id);
        if ($solicitud === null) {
            throw new HttpException(404);
        }
        if ($solicitud->beneficio_codigo === 'FALLECIMIENTO_AFILIADO') {
            $this->acceso->puedeRegistrarAdministrativo($user);

            return $solicitud;
        }

        $socio = $this->acceso->socioDesdeSesion($user);
        $this->acceso->puedeCrear($user, $socio);
        if ((int) $solicitud->socio_id !== (int) $socio->id) {
            throw new HttpException(404);
        }

        return $solicitud;
    }

    private function mensajeCodigo(string $code): string
    {
        return match ($code) {
            'BASE_NO_VIGENTE' => 'No hay base vigente para la fecha de referencia.',
            default => $code,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectar(BeneficioSolicitud $solicitud): array
    {
        return [
            'id' => (int) $solicitud->id,
            'beneficio_codigo' => $solicitud->beneficio_codigo,
            'estado' => $solicitud->estado,
            'folio' => $solicitud->folio,
            'revision' => (int) $solicitud->revision,
            'revision_expediente' => $solicitud->revision_expediente,
            'fecha_evento' => $solicitud->fecha_evento?->format('Y-m-d'),
            'carga_id' => $solicitud->carga_id,
            'periodo_escolar' => $solicitud->periodo_escolar,
            'categoria_estudio' => $solicitud->categoria_estudio,
            'regla_version_id' => $solicitud->regla_version_id,
            'base_version_id' => $solicitud->base_version_id,
            'importe_calculado_clp' => $solicitud->importe_calculado_clp,
            'importe_exacto_clp' => $solicitud->importe_exacto_clp,
            'base_clp' => $solicitud->base_clp,
            'tasa_pct' => $solicitud->tasa_pct,
            'mensaje_socio' => $solicitud->mensaje_socio,
            'clasificacion_operativa' => $solicitud->clasificacion_operativa,
            'evento_catastrofe' => $solicitud->evento_catastrofe,
            'fuente_informe' => $solicitud->fuente_informe,
            'afectacion_acreditada' => $solicitud->afectacion_acreditada,
            'documentos' => $solicitud->relationLoaded('documentos')
                ? $solicitud->documentos->map(fn ($d) => [
                    'id' => (int) $d->id,
                    'proposito' => $d->proposito,
                    'nombre_original' => $solicitud->beneficio_codigo === 'ENFERMEDAD_CATASTROFICA' && $d->sensibilidad === 'CLINICO'
                        ? null
                        : $d->nombre_original,
                    'es_subsanacion' => (bool) $d->es_subsanacion,
                ])->all()
                : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $hechos
     * @return array<string, mixed>
     */
    private function elegibilidadParaPersistencia(string $beneficioCodigo, array $hechos): array
    {
        if ($beneficioCodigo === 'ENFERMEDAD_CATASTROFICA') {
            return [
                'beneficio' => $hechos['beneficio'] ?? 'ENFERMEDAD_CATASTROFICA',
                'clasificacion_operativa' => $hechos['clasificacion_operativa'] ?? null,
                'carencia_cumplida' => $hechos['carencia_cumplida'] ?? null,
                'fecha_evento' => $hechos['fecha_evento'] ?? null,
            ];
        }

        return $hechos;
    }

    private function validarArchivo(UploadedFile $file): void
    {
        $mime = $file->getMimeType();
        $permitidos = ['application/pdf', 'image/jpeg', 'image/jpg', 'image/png'];
        if (! in_array($mime, $permitidos, true)) {
            throw new HttpException(422, 'Tipo de archivo no permitido.');
        }
        if (($file->getSize() ?? 0) > 8 * 1024 * 1024) {
            throw new HttpException(422, 'Cada archivo debe pesar menos de 8 MB.');
        }
    }

    private function buscarIdempotencia(User $user, int $solicitudId, string $clave): ?M11MutacionIdempotencia
    {
        return M11MutacionIdempotencia::query()
            ->where('actor_id', $user->id)
            ->where('accion', self::ACCION_ENVIAR)
            ->where('recurso_tipo', self::RECURSO_TIPO)
            ->where('recurso_id', $solicitudId)
            ->where('clave', $clave)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function persistirIdempotencia(User $user, string $clave, int $solicitudId, int $status, array $body): void
    {
        M11MutacionIdempotencia::query()->create([
            'clave' => $clave,
            'actor_id' => $user->id,
            'accion' => self::ACCION_ENVIAR,
            'recurso_tipo' => self::RECURSO_TIPO,
            'recurso_id' => $solicitudId,
            'http_status' => $status,
            'resultado' => $body,
        ]);
    }

    /**
     * Registro administrativo BEN-07 (causante ≠ solicitante de sesión).
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    public function crearBorradorAdministrativo(User $actor, int $socioCausanteId): array
    {
        $this->acceso->puedeRegistrarAdministrativo($actor);
        $causante = Socio::query()->find($socioCausanteId);
        if ($causante === null) {
            throw new HttpException(404, 'Socio causante no encontrado.');
        }
        $regla = DB::table('reglas_configuracion')
            ->where('codigo', 'FALLECIMIENTO_AFILIADO')
            ->where('clase', 'BENEFICIO')
            ->first();
        if (! $regla) {
            throw new HttpException(404);
        }

        $solicitud = BeneficioSolicitud::query()->create([
            'socio_id' => $causante->id,
            'socio_causante_id' => $causante->id,
            'solicitante_user_id' => $actor->id,
            'beneficio_codigo' => 'FALLECIMIENTO_AFILIADO',
            'regla_id' => (int) $regla->id,
            'estado' => 'BORRADOR',
            'revision' => 1,
        ]);

        return ['status' => 201, 'body' => ['data' => $this->proyectar($solicitud->fresh('documentos'))]];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function actualizarBorradorAdministrativo(User $actor, int $id, int $versionEsperada, array $datos): array
    {
        $solicitud = $this->obligarAdministrativo($actor, $id);
        $datos['carga_id'] = null;

        return $this->actualizarBorrador($actor, $id, $versionEsperada, $datos);
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function adjuntarDocumentoAdministrativo(User $actor, int $id, string $proposito, UploadedFile $archivo): array
    {
        $this->obligarAdministrativo($actor, $id);

        return $this->adjuntarDocumento($actor, $id, $proposito, $archivo);
    }

    /**
     * @param  array{version_esperada: int, regla_version_esperada_id: int, base_version_esperada_id: int|null, documento_ids?: list<int>}  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function enviarAdministrativo(User $actor, int $id, array $payload, string $idempotencyKey): array
    {
        $this->obligarAdministrativo($actor, $id);

        return $this->enviar($actor, $id, $payload, $idempotencyKey);
    }

    private function obligarAdministrativo(User $actor, int $id): BeneficioSolicitud
    {
        $this->acceso->puedeRegistrarAdministrativo($actor);
        $solicitud = BeneficioSolicitud::query()->with(['documentos', 'socio'])->find($id);
        if ($solicitud === null || $solicitud->beneficio_codigo !== 'FALLECIMIENTO_AFILIADO') {
            throw new HttpException(404);
        }

        return $solicitud;
    }
}