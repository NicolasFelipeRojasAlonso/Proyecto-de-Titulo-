<?php

namespace App\Services\M09;

use App\Exceptions\M11ConflictoException;
use App\Models\BeneficioSolicitud;
use App\Models\M09EntregaBeneficio;
use App\Models\M09OrdenPago;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use App\Enums\Finanzas\CategoriaMovimientoFinanciero;
use App\Enums\Finanzas\OrigenMovimientoFinanciero;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Models\CuentaCaja;
use App\Models\MovimientoFinanciero;
use App\Models\ComprobanteFinancieroPrivado;
use App\Services\Finanzas\ComprobantePrivadoService;
use App\Models\M06LiquidacionPartida;
use App\Services\M06\M06LiquidacionAvanceService;
use App\Services\M15\M15EventoConfirmacionService;
use App\Support\ReferenciaBancariaNormalizador;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M09OrdenPagoBeneficioService
{
    public const RECURSO_ENTREGA = 'm09_entrega_beneficio';

    public const RECURSO_ORDEN = 'm09_orden_pago';

    private const ACCION_RECIBIR = 'M09_RECIBIR_ENTREGA';

    private const ACCION_VISAR = 'M09_VISAR_ORDEN';

    private const ACCION_REGISTRAR = 'M09_REGISTRAR_ORDEN';

    public function __construct(
        private readonly M09FinanzasAccesoM11 $acceso,
        private readonly M09FinanzasAuditoriaRegistro $auditoria,
        private readonly ComprobantePrivadoService $comprobantes,
        private readonly M06LiquidacionAvanceService $m06Avance,
        private readonly M15EventoConfirmacionService $m15Eventos,
        private readonly M09PagoTerceroAutorizacionService $pagoTercero,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listarOrdenes(User $actor, int $page = 1, int $perPage = 20, ?string $estado = null): array
    {
        $this->acceso->puedeConsultar($actor);
        $perPage = min(max($perPage, 1), 100);
        $q = M09OrdenPago::query()->with(['socio.user']);
        if ($estado) {
            $q->where('estado', strtoupper($estado));
        }
        $paginator = $q->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);
        $items = $paginator->items();
        $partidaIds = collect($items)->pluck('liquidacion_partida_id')->filter()->unique()->values()->all();
        $liquidacionPorPartida = [];
        if ($partidaIds !== []) {
            $liquidacionPorPartida = M06LiquidacionPartida::query()
                ->whereIn('id', $partidaIds)
                ->with('revision:id,liquidacion_id')
                ->get()
                ->mapWithKeys(function (M06LiquidacionPartida $p) {
                    $lid = $p->revision?->liquidacion_id;

                    return [$p->id => $lid !== null ? (int) $lid : null];
                })
                ->all();
        }

        return [
            'data' => collect($items)->map(function (M09OrdenPago $o) use ($liquidacionPorPartida) {
                $partidaId = $o->liquidacion_partida_id;
                $liquidacionId = $partidaId !== null ? ($liquidacionPorPartida[$partidaId] ?? null) : null;

                return $this->proyectarOrden($o, $liquidacionId);
            })->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    /**
     * @return array{data: array<string, mixed>}
     */
    public function detalleOrden(User $actor, int $ordenId): array
    {
        $this->acceso->puedeConsultar($actor);

        return ['data' => $this->proyectarOrden($this->obligarOrden($ordenId))];
    }

    /**
     * @return array{data: array<string, mixed>}
     */
    public function pagoTerceroSintetico(User $actor, int $ordenId): array
    {
        $this->acceso->puedeRegistrar($actor);

        return ['data' => $this->pagoTercero->proyeccionSinteticaVerificable($this->obligarOrden($ordenId))];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function recibirEntrega(User $actor, int $entregaId, string $idempotencyKey): array
    {
        $this->acceso->puedeConsultar($actor);
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $previo = M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION_RECIBIR)
            ->where('recurso_tipo', self::RECURSO_ENTREGA)
            ->where('recurso_id', $entregaId)
            ->where('clave', $clave)
            ->first();
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $entrega = M09EntregaBeneficio::query()->find($entregaId);
        if ($entrega === null) {
            throw new HttpException(404);
        }

        $ordenExistente = M09OrdenPago::query()->where('entrega_beneficio_id', $entregaId)->first();
        if ($ordenExistente !== null) {
            $body = ['data' => $this->proyectarOrden($ordenExistente->load('socio.user'))];
            $this->persistirIdempotencia($actor, $clave, self::ACCION_RECIBIR, self::RECURSO_ENTREGA, $entregaId, 200, $body);

            return ['status' => 200, 'body' => $body];
        }

        if ($entrega->estado !== 'PENDIENTE_M09') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La entrega no está pendiente de recepción.');
        }

        if ($entrega->origen_modulo === 'M06' || $entrega->liquidacion_partida_id !== null) {
            return $this->recibirEntregaM06($actor, $entrega, $clave, $entregaId);
        }

        $solicitud = BeneficioSolicitud::query()->find($entrega->beneficio_solicitud_id);
        if ($solicitud === null || $solicitud->estado !== 'APROBADA') {
            throw new HttpException(422, 'Solicitud de beneficio no aprobada.');
        }

        return DB::transaction(function () use ($actor, $entrega, $solicitud, $clave, $entregaId) {
            try {
                $orden = M09OrdenPago::query()->create([
                    'entrega_beneficio_id' => $entrega->id,
                    'beneficio_solicitud_id' => $solicitud->id,
                    'liquidacion_partida_id' => null,
                    'socio_id' => $entrega->socio_id,
                    'folio_origen' => (string) $solicitud->folio,
                    'concepto' => 'Beneficio '.$solicitud->beneficio_codigo,
                    'importe_clp' => (int) $entrega->importe_clp,
                    'revision' => 1,
                    'evidencia_acta_id' => $solicitud->evidencia_acta_id,
                    'estado' => 'PENDIENTE_VISACION',
                ]);
            } catch (\Illuminate\Database\QueryException) {
                $orden = M09OrdenPago::query()->where('entrega_beneficio_id', $entrega->id)->firstOrFail();
            }

            $this->pagoTercero->vincularAlCrearOrden($orden, $solicitud, (int) $entrega->id);
            $orden->save();

            $entrega->estado = 'CONFIRMADO_M09';
            $entrega->save();

            $operacionId = hash('sha256', 'M09|RECIBIR|'.$entrega->id);
            $this->auditoria->registrar('ORDEN_RECIBIDA', $actor->id, [
                'orden_id' => $orden->id,
                'importe_clp' => $orden->importe_clp,
                'folio_origen' => $orden->folio_origen,
            ], (string) $orden->id, $operacionId);

            $body = ['data' => $this->proyectarOrden($orden->fresh('socio.user'))];
            $this->persistirIdempotencia($actor, $clave, self::ACCION_RECIBIR, self::RECURSO_ENTREGA, $entregaId, 201, $body);

            return ['status' => 201, 'body' => $body];
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    private function recibirEntregaM06(User $actor, M09EntregaBeneficio $entrega, string $clave, int $entregaId): array
    {
        $payload = $entrega->payload ?? [];
        $partidaId = (int) ($entrega->liquidacion_partida_id ?? 0);
        if ($partidaId < 1) {
            throw new HttpException(422, 'Entrega M06 sin partida vinculada.');
        }

        return DB::transaction(function () use ($actor, $entrega, $clave, $entregaId, $payload, $partidaId) {
            try {
                $orden = M09OrdenPago::query()->create([
                    'entrega_beneficio_id' => $entrega->id,
                    'beneficio_solicitud_id' => null,
                    'liquidacion_partida_id' => $partidaId,
                    'socio_id' => $entrega->socio_id,
                    'folio_origen' => $entrega->origen_folio,
                    'concepto' => 'Bono '.($payload['beneficio_codigo'] ?? 'MASIVO').' '.($payload['periodo_clave'] ?? ''),
                    'importe_clp' => (int) $entrega->importe_clp,
                    'revision' => 1,
                    'evidencia_acta_id' => $payload['evidencia_acta_id'] ?? null,
                    'estado' => 'PENDIENTE_VISACION',
                ]);
            } catch (\Illuminate\Database\QueryException) {
                $orden = M09OrdenPago::query()->where('entrega_beneficio_id', $entrega->id)->firstOrFail();
            }

            M06LiquidacionPartida::query()->where('id', $partidaId)->update(['m09_orden_id' => $orden->id]);

            $entrega->estado = 'CONFIRMADO_M09';
            $entrega->save();

            $operacionId = hash('sha256', 'M09|RECIBIR_M06|'.$entrega->id);
            $this->auditoria->registrar('ORDEN_RECIBIDA', $actor->id, [
                'orden_id' => $orden->id,
                'origen_modulo' => 'M06',
                'liquidacion_partida_id' => $partidaId,
                'importe_clp' => $orden->importe_clp,
            ], (string) $orden->id, $operacionId);

            $body = ['data' => $this->proyectarOrden($orden->fresh('socio.user'))];
            $this->persistirIdempotencia($actor, $clave, self::ACCION_RECIBIR, self::RECURSO_ENTREGA, $entregaId, 201, $body);

            return ['status' => 201, 'body' => $body];
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function visarOrden(User $actor, int $ordenId, int $revisionEsperada, string $idempotencyKey): array
    {
        $this->acceso->puedeVisar($actor);
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $previo = M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION_VISAR)
            ->where('recurso_tipo', self::RECURSO_ORDEN)
            ->where('recurso_id', $ordenId)
            ->where('clave', $clave)
            ->first();
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $orden = $this->obligarOrden($ordenId);
        if ((int) $orden->revision !== $revisionEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión de la orden no coincide.');
        }
        if ($orden->estado !== 'PENDIENTE_VISACION') {
            if ($orden->estado === 'LISTA_PAGO') {
                $body = ['data' => $this->proyectarOrden($orden)];

                return ['status' => 200, 'body' => $body];
            }
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La orden no admite visación.');
        }

        return DB::transaction(function () use ($actor, $orden, $clave, $ordenId) {
            $orden = M09OrdenPago::query()->lockForUpdate()->findOrFail($orden->id);
            $this->pagoTercero->asegurarAutorizacionVigente($orden);
            $orden->estado = 'LISTA_PAGO';
            $orden->visado_por = $actor->id;
            $orden->visado_at = now();
            $orden->save();

            $operacionId = hash('sha256', 'M09|VISAR|'.$orden->id);
            $this->auditoria->registrar('ORDEN_VISADA', $actor->id, [
                'orden_id' => $orden->id,
                'importe_clp' => $orden->importe_clp,
            ], (string) $orden->id, $operacionId);

            $body = ['data' => $this->proyectarOrden($orden->fresh('socio.user'))];
            $this->persistirIdempotencia($actor, $clave, self::ACCION_VISAR, self::RECURSO_ORDEN, $ordenId, 200, $body);

            return ['status' => 200, 'body' => $body];
        });
    }

    /**
     * @param  array{cuenta_id: int, referencia_pago: string, fecha_pago_efectiva: string, comprobante_documento_id: int, revision_esperada: int}  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function registrarTransferencia(User $actor, int $ordenId, array $payload, string $idempotencyKey): array
    {
        $this->acceso->puedeRegistrar($actor);
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $previo = M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION_REGISTRAR)
            ->where('recurso_tipo', self::RECURSO_ORDEN)
            ->where('recurso_id', $ordenId)
            ->where('clave', $clave)
            ->first();
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $revision = (int) $payload['revision_esperada'];
        $cuentaId = (int) $payload['cuenta_id'];
        $referencia = trim($payload['referencia_pago']);
        $fecha = trim($payload['fecha_pago_efectiva']);
        $comprobanteId = (int) $payload['comprobante_documento_id'];
        if ($referencia === '' || strlen($referencia) < 3) {
            throw new HttpException(422, 'Referencia de pago inválida.');
        }

        $orden = $this->obligarOrden($ordenId);
        if ((int) $orden->revision !== $revision) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión de la orden no coincide.');
        }
        if ($orden->estado === 'PAGADO_ACREDITADO') {
            $body = ['data' => $this->proyectarOrden($orden)];
            $this->m06Avance->trasOrdenAcreditada($orden);

            return ['status' => 200, 'body' => $body];
        }
        if ($orden->estado !== 'LISTA_PAGO') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La orden debe estar visada (LISTA_PAGO) para registrar el pago.');
        }

        $cuenta = CuentaCaja::query()->find($cuentaId);
        if ($cuenta === null) {
            throw new HttpException(422, 'Cuenta de caja no autorizada o inexistente.');
        }

        try {
            $this->comprobantes->validarPresente($comprobanteId);
        } catch (\DomainException $e) {
            throw new HttpException(422, $e->getMessage());
        }

        return DB::transaction(function () use ($actor, $orden, $clave, $ordenId, $cuenta, $referencia, $fecha, $comprobanteId) {
            $orden = M09OrdenPago::query()->lockForUpdate()->findOrFail($orden->id);
            if ($orden->movimiento_financiero_id !== null) {
                $body = ['data' => $this->proyectarOrden($orden->fresh('socio.user'))];
                $this->persistirIdempotencia($actor, $clave, self::ACCION_REGISTRAR, self::RECURSO_ORDEN, $ordenId, 200, $body);
                $this->m06Avance->trasOrdenAcreditada($orden);

                return ['status' => 200, 'body' => $body];
            }

            if ($orden->estado !== 'LISTA_PAGO') {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'La orden ya no admite registro de pago.');
            }

            $this->pagoTercero->asegurarAutorizacionVigente($orden, permitirVincularLegado: true);

            $medio = 'transferencia';
            $refNorm = ReferenciaBancariaNormalizador::normalizar($referencia, $cuenta->id, $medio);

            $movimiento = MovimientoFinanciero::query()->create([
                'cuenta_id' => $cuenta->id,
                'categoria' => CategoriaMovimientoFinanciero::BeneficioSocio,
                'sentido' => SentidoMovimientoFinanciero::Egreso,
                'origen' => OrigenMovimientoFinanciero::BeneficioSocio,
                'monto_clp' => (int) $orden->importe_clp,
                'fecha_efectiva' => $fecha,
                'medio' => $medio,
                'referencia' => $referencia,
                'referencia_normalizada' => $refNorm.'|orden:'.$orden->id,
                'documento_id' => $comprobanteId,
                'estado' => 'ACREDITADO',
                'imputacion_estado' => 'DISPONIBLE',
                'registrado_por' => $actor->id,
            ]);

            $comprobanteReg = ComprobanteFinancieroPrivado::query()->find($comprobanteId);

            $orden->estado = 'PAGADO_ACREDITADO';
            $orden->movimiento_financiero_id = $movimiento->id;
            $orden->cuenta_id = $cuenta->id;
            $orden->cartola_movimiento_id = (string) Str::uuid();
            $orden->comprobante_nombre = $comprobanteReg?->nombre_original ?? 'comprobante-'.$comprobanteId;
            $orden->comprobante_ruta = $comprobanteReg?->ruta_interna;
            $orden->referencia_pago = $referencia;
            $orden->fecha_pago_efectiva = $fecha;
            $orden->registrado_por = $actor->id;
            $orden->registrado_at = now();
            $orden->save();

            $operacionId = hash('sha256', 'M09|REGISTRAR|'.$orden->id);
            $detalleM12 = [
                'orden_id' => $orden->id,
                'movimiento_financiero_id' => $movimiento->id,
                'importe_clp' => $orden->importe_clp,
                'socio_id' => $orden->socio_id,
            ];
            if ($orden->pago_a_tercero) {
                $detalleM12['pago_a_tercero'] = true;
                $detalleM12['autorizacion_destinatario_hash'] = $orden->autorizacion_destinatario_hash;
            }
            $this->auditoria->registrar('PAGO_BENEFICIO_ACREDITADO', $actor->id, $detalleM12, (string) $orden->id, $operacionId);

            $orden->loadMissing('socio.user');
            $titularUserId = $orden->socio?->user_id;
            if ($titularUserId !== null && ! $orden->pago_a_tercero) {
                $eventoId = hash('sha256', 'M15|PAGO_ACREDITADO|orden:'.$orden->id);
                $this->m15Eventos->confirmarEnTransaccion(
                    productor: 'M09',
                    tipoEvento: 'PAGO_ACREDITADO',
                    eventoId: $eventoId,
                    entidadTipo: 'm09_orden_pago',
                    entidadRef: (string) $orden->id,
                    payload: [
                        'destinatario_user_id' => (int) $titularUserId,
                        'contexto' => 'socio',
                        'orden_id' => (int) $orden->id,
                        'cartola_movimiento_id' => (string) $orden->cartola_movimiento_id,
                        'importe_clp' => (int) $orden->importe_clp,
                    ],
                    correlacionId: $operacionId,
                );
            }

            $body = ['data' => $this->proyectarOrden($orden->fresh('socio.user'))];
            $this->persistirIdempotencia($actor, $clave, self::ACCION_REGISTRAR, self::RECURSO_ORDEN, $ordenId, 200, $body);

            $ordenFresh = $orden->fresh('socio.user');
            $this->m06Avance->trasOrdenAcreditada($ordenFresh);

            return ['status' => 200, 'body' => $body];
        });
    }

    /**
     * @return array{data: list<array<string, mixed>>}
     */
    public function listarEntregasPendientes(User $actor): array
    {
        $this->acceso->puedeConsultar($actor);
        $items = M09EntregaBeneficio::query()
            ->where('estado', 'PENDIENTE_M09')
            ->orderBy('id')
            ->get()
            ->map(fn (M09EntregaBeneficio $e) => [
                'entrega_id' => (int) $e->id,
                'beneficio_solicitud_id' => $e->beneficio_solicitud_id !== null ? (int) $e->beneficio_solicitud_id : null,
                'liquidacion_partida_id' => $e->liquidacion_partida_id !== null ? (int) $e->liquidacion_partida_id : null,
                'origen_modulo' => $e->origen_modulo,
                'importe_clp' => (int) $e->importe_clp,
                'origen_folio' => $e->origen_folio,
                'estado' => $e->estado,
            ])
            ->all();

        return ['data' => $items];
    }

    private function obligarOrden(int $id): M09OrdenPago
    {
        $orden = M09OrdenPago::query()->with(['socio.user'])->find($id);
        if ($orden === null) {
            throw new HttpException(404);
        }

        return $orden;
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectarOrden(M09OrdenPago $o, ?int $liquidacionId = null): array
    {
        return [
            'orden_id' => (int) $o->id,
            'entrega_id' => (int) $o->entrega_beneficio_id,
            'beneficio_solicitud_id' => $o->beneficio_solicitud_id !== null ? (int) $o->beneficio_solicitud_id : null,
            'liquidacion_partida_id' => $o->liquidacion_partida_id !== null ? (int) $o->liquidacion_partida_id : null,
            'liquidacion_id' => $liquidacionId,
            'folio_origen' => $o->folio_origen,
            'concepto' => $o->concepto,
            'importe_clp' => (int) $o->importe_clp,
            'revision' => (int) $o->revision,
            'evidencia_acta_id' => $o->evidencia_acta_id,
            'estado' => $o->estado,
            'pago_a_tercero' => (bool) $o->pago_a_tercero,
            'revision_origen_expediente' => $o->revision_origen_expediente !== null ? (int) $o->revision_origen_expediente : null,
            'socio' => [
                'id' => (int) $o->socio_id,
                'nombre' => $o->socio?->user?->name,
                'run' => $o->socio?->run,
            ],
            'cartola_movimiento_id' => $o->cartola_movimiento_id,
            'movimiento_financiero_id' => $o->movimiento_financiero_id !== null ? (int) $o->movimiento_financiero_id : null,
            'visado_at' => $o->visado_at?->toIso8601String(),
            'registrado_at' => $o->registrado_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function persistirIdempotencia(
        User $actor,
        string $clave,
        string $accion,
        string $recursoTipo,
        int $recursoId,
        int $status,
        array $body,
    ): void {
        M11MutacionIdempotencia::query()->create([
            'clave' => $clave,
            'actor_id' => $actor->id,
            'accion' => $accion,
            'recurso_tipo' => $recursoTipo,
            'recurso_id' => $recursoId,
            'http_status' => $status,
            'resultado' => $body,
        ]);
    }
}