<?php

namespace App\Services\M05;

use App\Exceptions\M11ConflictoException;
use App\Models\BeneficioSolicitud;
use App\Models\BeneficioSolicitudDocumento;
use App\Models\BeneficioSolicitudHistorial;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use App\Models\M09EntregaDestinatarioPrivado;
use App\Models\M09OrdenPago;
use App\Services\M09\M09PagoTerceroAutorizacionService;
use App\Services\M09\RegistrarEntregaBeneficioPendienteService;
use App\Services\M15\M15EventoConfirmacionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M05DirectorioBeneficiosService
{
    public const RECURSO_TIPO = 'beneficio_solicitud';

    private const ACCION_RESOLVER = 'BENEFICIO_RESOLVER';

    public function __construct(
        private readonly M05BeneficiosAccesoM11 $acceso,
        private readonly M05BeneficiosAuditoriaRegistro $auditoria,
        private readonly RegistrarEntregaBeneficioPendienteService $entregaM09,
        private readonly M15EventoConfirmacionService $m15Eventos,
        private readonly M05BeneficioVotacionService $votacion,
        private readonly M09PagoTerceroAutorizacionService $pagoTerceroM09,
        private readonly M05ElegibilidadService $elegibilidad,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listar(User $actor, int $page = 1, int $perPage = 20, ?string $estado = null): array
    {
        $this->acceso->puedeRevisarDirectorio($actor);
        $perPage = min(max($perPage, 1), 100);
        $q = BeneficioSolicitud::query()->with(['socio.user'])->whereNotIn('estado', ['BORRADOR']);
        if ($estado !== null && $estado !== '') {
            $q->where('estado', strtoupper($estado));
        }
        $paginator = $q->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => collect($paginator->items())->map(fn (BeneficioSolicitud $s) => $this->proyectarBandeja($s))->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

  /**
   * @return array{data: array<string, mixed>}
   */
    public function detalle(User $actor, int $id, bool $incluirRespaldo = true): array
    {
        $this->acceso->puedeRevisarDirectorio($actor);
        $solicitud = $this->obligarExpediente($id);

        return [
            'data' => $this->proyectarExpediente($solicitud, $incluirRespaldo, $this->accesoAutorizadoRespaldo($actor)),
        ];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function tomar(User $actor, int $id, int $revisionExpedienteEsperada): array
    {
        $this->acceso->puedeRevisarDirectorio($actor);
        $solicitud = $this->obligarExpediente($id);
        if ($solicitud->estado !== 'PENDIENTE') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo se toman solicitudes pendientes.');
        }
        if ((int) $solicitud->revision_expediente !== $revisionExpedienteEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión del expediente no coincide.');
        }

        return DB::transaction(function () use ($actor, $solicitud) {
            $solicitud->estado = 'EN_REVISION';
            $solicitud->revisor_id = $actor->id;
            $solicitud->en_revision_at = now();
            $solicitud->save();
            $this->historial($solicitud, $actor, 'tomada', 'En revisión por el Comité.', null);

            return [
                'status' => 200,
                'body' => ['data' => $this->proyectarExpediente($solicitud->fresh(['socio.user', 'documentos', 'historial']), true, true)],
            ];
        });
    }

    /**
     * @param  array{
     *   decision: string,
     *   revision_expediente_esperada: int,
     *   causal: string,
     *   mensaje_socio: string,
     *   nota_interna?: string|null,
     *   evidencia_id?: int|null
     * }  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function resolver(User $actor, int $id, array $payload, string $idempotencyKey): array
    {
        $this->acceso->puedeResolverDirectorio($actor);
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $previo = M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION_RESOLVER)
            ->where('recurso_tipo', self::RECURSO_TIPO)
            ->where('recurso_id', $id)
            ->where('clave', $clave)
            ->first();
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $solicitud = $this->obligarExpediente($id);
        $decision = strtolower(trim($payload['decision']));
        if (! in_array($decision, ['observar', 'rechazar', 'aprobar'], true)) {
            throw new HttpException(422, 'Decisión no válida.');
        }
        if ((int) $solicitud->revision_expediente !== (int) $payload['revision_expediente_esperada']) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión del expediente no coincide.');
        }
        if (! in_array($solicitud->estado, ['EN_REVISION', 'OBSERVADA'], true)) {
            if ($solicitud->estado === 'APROBADA' && $decision === 'aprobar') {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'La solicitud ya fue aprobada.');
            }
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El expediente no admite resolución en este estado.');
        }

        $causal = trim($payload['causal']);
        $mensajeSocio = trim($payload['mensaje_socio']);
        $notaInterna = isset($payload['nota_interna']) ? trim((string) $payload['nota_interna']) : null;
        if (strlen($causal) < 8 || strlen($mensajeSocio) < 8) {
            throw new HttpException(422, 'Causal y mensaje al socio deben tener al menos 8 caracteres.');
        }

        if ($decision === 'aprobar') {
            $evidenciaId = $payload['evidencia_id'] ?? null;
            if ($evidenciaId === null) {
                throw new HttpException(422, 'La aprobación requiere evidencia de acta (PV-03 sintético).');
            }
            if ($solicitud->importe_calculado_clp === null || $solicitud->importe_calculado_clp <= 0) {
                throw new HttpException(422, 'Importe congelado inválido.');
            }
            if ($solicitud->beneficio_codigo === 'NACIMIENTO') {
                $solicitud->loadMissing(['socio', 'documentos']);
                $tieneCert = $solicitud->documentos->contains(fn ($d) => $d->proposito === 'certificado_nacimiento');
                if ($tieneCert) {
                    $eval = $this->elegibilidad->evaluarNacimiento(
                        $solicitud->socio,
                        (string) $solicitud->fecha_evento,
                        $solicitud->carga_id,
                        true,
                        true,
                    );
                    if (($eval['hechos']['vinculo_m03_indeterminado'] ?? false) === true) {
                        throw new HttpException(422, 'BLOQUEO_APROBACION: vínculo M03 no acreditado; requiere revisión autorizada M03.');
                    }
                }
            }
            $solicitud->loadMissing('votos');
            $this->votacion->asegurarQuorumAprobacion($solicitud, (int) $evidenciaId);
        }

        $operacionId = hash('sha256', 'M05|RESOLVER|'.$actor->id.'|'.$id.'|'.$decision.'|'.Str::uuid());

        return DB::transaction(function () use ($actor, $solicitud, $decision, $causal, $mensajeSocio, $notaInterna, $payload, $clave, $operacionId, $id) {
            $estadoNuevo = match ($decision) {
                'observar' => 'OBSERVADA',
                'rechazar' => 'RECHAZADA',
                'aprobar' => 'APROBADA',
            };

            $solicitud->estado = $estadoNuevo;
            $solicitud->mensaje_socio = $mensajeSocio;
            $solicitud->nota_interna = $notaInterna !== '' ? $notaInterna : $causal;
            $solicitud->decision = strtoupper($decision);
            $solicitud->decision_at = now();
            if ($decision === 'aprobar') {
                $solicitud->evidencia_acta_id = (int) $payload['evidencia_id'];
            }
            $solicitud->save();

            $accionHist = match ($decision) {
                'observar' => 'observada',
                'rechazar' => 'rechazada',
                'aprobar' => 'aprobada',
            };
            $this->historial($solicitud, $actor, $accionHist, $notaInterna ?? $causal, $mensajeSocio);

            $accionM12 = match ($decision) {
                'observar' => 'RESOLUCION_OBSERVADA',
                'rechazar' => 'RESOLUCION_RECHAZADA',
                'aprobar' => 'RESOLUCION_APROBADA',
            };
            $detalleM12 = [
                'folio' => $solicitud->folio,
                'decision' => $solicitud->decision,
                'importe_calculado_clp' => $solicitud->importe_calculado_clp,
                'revision_expediente' => $solicitud->revision_expediente,
                'evidencia_acta_id' => $solicitud->evidencia_acta_id,
            ];
            $this->auditoria->resolucion($accionM12, $actor->id, (int) $solicitud->id, $detalleM12, $operacionId);

            $solicitud->loadMissing('socio.user');
            $titularUserId = $solicitud->socio?->user_id;
            if ($titularUserId !== null) {
                $eventoId = hash('sha256', 'M15|BENEFICIO_RESUELTO|solicitud:'.$solicitud->id.'|rev:'.$solicitud->revision_expediente);
                $this->m15Eventos->confirmarEnTransaccion(
                    productor: 'M05',
                    tipoEvento: 'BENEFICIO_RESUELTO',
                    eventoId: $eventoId,
                    entidadTipo: 'beneficio_solicitud',
                    entidadRef: (string) $solicitud->id,
                    payload: [
                        'destinatario_user_id' => (int) $titularUserId,
                        'contexto' => 'socio',
                        'solicitud_id' => (int) $solicitud->id,
                        'folio' => $solicitud->folio,
                        'decision' => $solicitud->estado,
                    ],
                    correlacionId: $operacionId,
                );
            }

            $entrega = null;
            if ($decision === 'aprobar') {
                if ($solicitud->beneficio_codigo === 'FALLECIMIENTO_AFILIADO' && ! $solicitud->destinatario_pago_verificado) {
                    if ($solicitud->motivo_revision_destinatario === null) {
                        $solicitud->motivo_revision_destinatario = 'DESTINATARIO_SIN_VERIFICAR';
                        $solicitud->save();
                    }
                } elseif ($solicitud->beneficio_codigo === 'FALLECIMIENTO_AFILIADO' && $solicitud->destinatario_pago_verificado) {
                    $privado = $solicitud->destinatario_pago_privado;
                    if (! is_array($privado) || $privado === []) {
                        throw new HttpException(422, 'BLOQUEO_M09: falta destinatario de pago privado para orden M09.');
                    }
                    $entrega = $this->entregaM09->registrarSiAusente(
                        $solicitud,
                        'M05-ENTREGA|'.$solicitud->id,
                        $privado,
                    );
                } else {
                    $entrega = $this->entregaM09->registrarSiAusente($solicitud, 'M05-ENTREGA|'.$solicitud->id);
                }
            }

            $body = [
                'data' => array_merge(
                    $this->proyectarExpediente($solicitud->fresh(['socio.user', 'documentos', 'historial', 'entregaM09']), true, true),
                    ['entrega_m09' => $entrega ? [
                        'entrega_id' => (int) $entrega->id,
                        'estado' => $entrega->estado,
                        'importe_clp' => (int) $entrega->importe_clp,
                    ] : null],
                ),
            ];

            M11MutacionIdempotencia::query()->create([
                'clave' => $clave,
                'actor_id' => $actor->id,
                'accion' => self::ACCION_RESOLVER,
                'recurso_tipo' => self::RECURSO_TIPO,
                'recurso_id' => $id,
                'http_status' => 200,
                'resultado' => $body,
            ]);

            return ['status' => 200, 'body' => $body];
        });
    }

    public function descargarDocumento(User $actor, int $solicitudId, int $documentoId): StreamedResponse
    {
        $solicitud = $this->obligarExpediente($solicitudId);
        /** @var BeneficioSolicitudDocumento|null $doc */
        $doc = $solicitud->documentos->firstWhere('id', $documentoId);
        if ($doc === null) {
            throw new HttpException(404);
        }
        if ($doc->sensibilidad === 'CLINICO') {
            $this->acceso->puedeDescargarDocumentoClinico($actor);
        } else {
            $this->acceso->puedeDescargarDocumento($actor);
        }
        if (! Storage::disk('local')->exists($doc->ruta_interna)) {
            throw new HttpException(404, 'Archivo no disponible.');
        }

        return Storage::disk('local')->download($doc->ruta_interna, $doc->nombre_original, [
            'Content-Type' => $doc->mime,
        ]);
    }

    private function accesoAutorizadoRespaldo(User $actor): bool
    {
        try {
            $this->acceso->puedeDescargarDocumento($actor);

            return true;
        } catch (HttpException) {
            return false;
        }
    }

    private function obligarExpediente(int $id): BeneficioSolicitud
    {
        $solicitud = BeneficioSolicitud::query()
            ->with(['socio.user', 'documentos', 'historial', 'entregaM09', 'votos.votante'])
            ->find($id);
        if ($solicitud === null || $solicitud->estado === 'BORRADOR') {
            throw new HttpException(404);
        }

        return $solicitud;
    }

    private function historial(
        BeneficioSolicitud $solicitud,
        User $actor,
        string $accion,
        ?string $detalleInterno,
        ?string $mensajeSocio,
    ): void {
        BeneficioSolicitudHistorial::query()->create([
            'solicitud_id' => $solicitud->id,
            'actor_id' => $actor->id,
            'accion' => $accion,
            'detalle_interno' => $detalleInterno,
            'mensaje_socio' => $mensajeSocio,
            'revision_expediente' => $solicitud->revision_expediente,
            'created_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  array{
     *   verificado: bool,
     *   motivo_revision?: string|null,
     *   destinatario_pago_privado?: array<string, mixed>|null
     * }  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function actualizarDestinatarioPago(User $actor, int $id, array $payload): array
    {
        $this->acceso->puedeResolverDirectorio($actor);
        $solicitud = BeneficioSolicitud::query()->with(['socio.user', 'documentos', 'entregaM09'])->find($id);
        if ($solicitud === null || $solicitud->beneficio_codigo !== 'FALLECIMIENTO_AFILIADO') {
            throw new HttpException(404);
        }

        $solicitud->destinatario_pago_verificado = (bool) $payload['verificado'];
        if ($solicitud->destinatario_pago_verificado) {
            $privado = $payload['destinatario_pago_privado'] ?? null;
            if (! is_array($privado) || ($privado['nombre'] ?? '') === '' || ($privado['run'] ?? '') === '') {
                throw new HttpException(422, 'Destinatario verificado requiere nombre y RUN en registro privado.');
            }
            $solicitud->destinatario_pago_privado = [
                'nombre' => (string) $privado['nombre'],
                'run' => (string) $privado['run'],
                'relacion' => (string) ($privado['relacion'] ?? 'heredero'),
            ];
            $solicitud->motivo_revision_destinatario = null;
        } else {
            $solicitud->destinatario_pago_privado = null;
            $solicitud->motivo_revision_destinatario = (string) ($payload['motivo_revision'] ?? 'DESTINATARIO_SIN_VERIFICAR');
        }
        return DB::transaction(function () use ($solicitud, $payload) {
            $nuevoPrivado = null;
            if ($solicitud->destinatario_pago_verificado) {
                $nuevoPrivado = $solicitud->destinatario_pago_privado;
            }
            $solicitud->save();

            $entrega = $solicitud->entregaM09;
            if ($entrega !== null && is_array($nuevoPrivado) && $nuevoPrivado !== []) {
                $fila = M09EntregaDestinatarioPrivado::query()->firstOrNew(['entrega_id' => $entrega->id]);
                $fila->datos_cifrados = encrypt($nuevoPrivado);
                $fila->save();

                $orden = M09OrdenPago::query()->where('entrega_beneficio_id', $entrega->id)->first();
                if ($orden !== null && $orden->estado !== 'PAGADO_ACREDITADO') {
                    $nuevoHash = $this->pagoTerceroM09->hashDestinatario($nuevoPrivado);
                    if ($orden->autorizacion_destinatario_hash !== null
                        && $orden->autorizacion_destinatario_hash !== $nuevoHash) {
                        $this->pagoTerceroM09->invalidarVisacionPorCambioDestinatario($orden, $nuevoHash);
                    } elseif ($orden->autorizacion_destinatario_hash === null) {
                        $orden->autorizacion_destinatario_hash = $nuevoHash;
                        $orden->pago_a_tercero = true;
                        $orden->revision_origen_expediente = (int) $solicitud->revision_expediente;
                        $orden->save();
                    }
                }
            }

            return ['status' => 200, 'body' => ['data' => $this->proyectarExpediente($solicitud->fresh(['socio.user', 'documentos', 'entregaM09']), true, true)]];
        });
    }

    private function proyectarBandeja(BeneficioSolicitud $s): array
    {
        $fila = [
            'id' => (int) $s->id,
            'folio' => $s->folio,
            'beneficio_codigo' => $s->beneficio_codigo,
            'estado' => $s->estado,
            'revision_expediente' => $s->revision_expediente,
            'importe_calculado_clp' => $s->importe_calculado_clp,
            'fecha_evento' => $s->fecha_evento?->format('Y-m-d'),
            'socio' => [
                'nombre' => $s->socio?->user?->name,
                'run' => $s->socio?->run,
            ],
        ];
        if ($s->beneficio_codigo === 'ENFERMEDAD_CATASTROFICA') {
            $fila['clasificacion_operativa'] = $s->clasificacion_operativa;
        }
        if ($s->beneficio_codigo === 'FALLECIMIENTO_AFILIADO') {
            $fila['destinatario_pago_verificado'] = (bool) $s->destinatario_pago_verificado;
            $fila['motivo_revision_destinatario'] = $s->motivo_revision_destinatario;
        }

        return $fila;
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectarExpediente(BeneficioSolicitud $s, bool $incluirRespaldo, bool $autorizadoRespaldo): array
    {
        $docs = [];
        foreach ($s->documentos as $d) {
            $fila = [
                'id' => (int) $d->id,
                'proposito' => $d->proposito,
                'sensibilidad' => $d->sensibilidad,
                'nombre_original' => $d->sensibilidad === 'CLINICO' ? null : $d->nombre_original,
            ];
            if ($incluirRespaldo && $autorizadoRespaldo) {
                $fila['descarga_autorizada'] = true;
            }
            $docs[] = $fila;
        }

        return [
            'id' => (int) $s->id,
            'folio' => $s->folio,
            'beneficio_codigo' => $s->beneficio_codigo,
            'estado' => $s->estado,
            'revision_expediente' => $s->revision_expediente,
            'revision' => (int) $s->revision,
            'fecha_evento' => $s->fecha_evento?->format('Y-m-d'),
            'clasificacion_operativa' => $s->clasificacion_operativa,
            'evento_catastrofe' => $s->evento_catastrofe,
            'fuente_informe' => $s->fuente_informe,
            'afectacion_acreditada' => $s->afectacion_acreditada,
            'solicitante_user_id' => $s->solicitante_user_id,
            'destinatario_pago_verificado' => (bool) $s->destinatario_pago_verificado,
            'motivo_revision_destinatario' => $s->motivo_revision_destinatario,
            'elegibilidad' => $this->elegibilidadExpediente($s),
            'importe_calculado_clp' => $s->importe_calculado_clp,
            'importe_exacto_clp' => $s->importe_exacto_clp,
            'base_clp' => $s->base_clp,
            'tasa_pct' => $s->tasa_pct,
            'regla_version_id' => $s->regla_version_id,
            'base_version_id' => $s->base_version_id,
            'mensaje_socio' => $s->mensaje_socio,
            'nota_interna' => $s->nota_interna,
            'decision' => $s->decision,
            'decision_at' => $s->decision_at?->toIso8601String(),
            'evidencia_acta_id' => $s->evidencia_acta_id,
            'en_revision_at' => $s->en_revision_at?->toIso8601String(),
            'socio' => [
                'id' => (int) $s->socio_id,
                'nombre' => $s->socio?->user?->name,
                'run' => $s->socio?->run,
            ],
            'documentos' => $autorizadoRespaldo ? $docs : array_map(fn ($d) => [
                'id' => $d['id'],
                'proposito' => $d['proposito'],
                'nombre_original' => null,
                'descarga_autorizada' => false,
            ], $docs),
            'historial' => $s->relationLoaded('historial')
                ? $s->historial->map(fn ($h) => [
                    'accion' => $h->accion,
                    'revision_expediente' => $h->revision_expediente,
                    'created_at' => $h->created_at?->toIso8601String(),
                ])->all()
                : [],
            'votacion' => $this->votacion->proyectarVotacion($s),
            'entrega_m09' => $s->relationLoaded('entregaM09') && $s->entregaM09
                ? [
                    'entrega_id' => (int) $s->entregaM09->id,
                    'estado' => $s->entregaM09->estado,
                    'importe_clp' => (int) $s->entregaM09->importe_clp,
                ]
                : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function elegibilidadExpediente(BeneficioSolicitud $s): ?array
    {
        if ($s->elegibilidad === null) {
            return null;
        }
        if ($s->beneficio_codigo === 'ENFERMEDAD_CATASTROFICA') {
            return [
                'clasificacion_operativa' => $s->elegibilidad['clasificacion_operativa'] ?? $s->clasificacion_operativa,
                'carencia_cumplida' => $s->elegibilidad['carencia_cumplida'] ?? null,
            ];
        }

        return $s->elegibilidad;
    }
}