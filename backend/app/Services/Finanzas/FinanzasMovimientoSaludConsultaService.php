<?php

namespace App\Services\Finanzas;

use App\Enums\EstadoSolicitud;
use App\Enums\Finanzas\CategoriaMovimientoFinanciero;
use App\Enums\Finanzas\CausalRectificacionReembolso;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Models\CupoMovimiento;
use App\Models\FinanzasRectificacionReembolso;
use App\Models\MovimientoFinanciero;
use App\Models\Pago;
use App\Models\User;
use App\Services\M09\M09FinanzasAccesoM11;
use App\Services\Reembolso\CupoSaludService;
use Illuminate\Support\Facades\Gate;

final class FinanzasMovimientoSaludConsultaService
{
    public function __construct(
        private readonly M09FinanzasAccesoM11 $acceso,
        private readonly CupoSaludService $cupo,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listar(User $consultante, int $page, int $perPage): array
    {
        $this->asegurarConsulta($consultante);

        $query = MovimientoFinanciero::query()
            ->where('categoria', CategoriaMovimientoFinanciero::ReembolsoSalud)
            ->where('sentido', SentidoMovimientoFinanciero::Egreso)
            ->whereNull('movimiento_original_id')
            ->orderByDesc('fecha_efectiva')
            ->orderByDesc('id');

        $total = (clone $query)->count();
        $items = $query
            ->forPage(max(1, $page), min(50, max(1, $perPage)))
            ->get();

        $pagos = Pago::query()
            ->whereIn('movimiento_financiero_id', $items->pluck('id'))
            ->with(['solicitud.socio.user'])
            ->get()
            ->keyBy('movimiento_financiero_id');

        $rectificados = FinanzasRectificacionReembolso::query()
            ->whereIn('movimiento_financiero_id', $items->pluck('id'))
            ->pluck('id', 'movimiento_financiero_id');

        return [
            'data' => $items->map(function (MovimientoFinanciero $m) use ($pagos, $rectificados, $consultante) {
                $pago = $pagos->get($m->id);
                $elegible = $this->esElegibleRectificacion($m, $pago);
                $puedeRectificar = $elegible && Gate::forUser($consultante)->allows('rectificar', $m);

                return [
                    'movimiento_id' => $m->id,
                    'fecha_efectiva' => $m->fecha_efectiva->toDateString(),
                    'referencia' => $m->referencia,
                    'importe_clp' => (int) $m->monto_clp,
                    'socio_nombre' => $pago?->solicitud?->socio?->user?->name,
                    'solicitud_folio' => $pago?->solicitud?->folio,
                    'estado_rectificacion' => isset($rectificados[$m->id]) ? 'REVERTIDO' : ($elegible ? 'VIGENTE' : 'NO_APLICA'),
                    'puede_rectificar' => $puedeRectificar,
                ];
            })->all(),
            'meta' => [
                'page' => max(1, $page),
                'per_page' => min(50, max(1, $perPage)),
                'total' => $total,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detalle(User $consultante, int $movimientoId): array
    {
        $this->asegurarConsulta($consultante);

        $movimiento = MovimientoFinanciero::query()->findOrFail($movimientoId);
        if (! Gate::forUser($consultante)->allows('view', $movimiento)) {
            abort(403);
        }

        $pago = Pago::query()
            ->where('movimiento_financiero_id', $movimiento->id)
            ->with(['solicitud.socio.user', 'solicitud.documentos'])
            ->first();

        $contramovimiento = MovimientoFinanciero::query()
            ->where('movimiento_original_id', $movimiento->id)
            ->first();

        $rectificacion = FinanzasRectificacionReembolso::query()
            ->where('movimiento_financiero_id', $movimiento->id)
            ->first();

        $elegible = $this->esElegibleRectificacion($movimiento, $pago);
        $puedeRectificar = $elegible && Gate::forUser($consultante)->allows('rectificar', $movimiento);

        $solicitud = $pago?->solicitud;
        $socio = $solicitud?->socio;
        $anioCupo = $socio && $pago
            ? (int) (CupoMovimiento::query()->where('pago_id', $pago->id)->value('anio')
                ?? $solicitud->fecha_prestacion->year)
            : null;

        $consumoActual = $socio && $anioCupo ? $this->cupo->utilizadoEnAnio($socio, $anioCupo) : null;
        $disponibleActual = $socio && $anioCupo ? $this->cupo->saldoDisponible($socio, $anioCupo) : null;
        $montoPago = $pago ? (int) $pago->monto : (int) $movimiento->monto_clp;

        return [
            'movimiento' => [
                'movimiento_id' => $movimiento->id,
                'categoria' => $movimiento->categoria->value,
                'sentido' => $movimiento->sentido->value,
                'fecha_efectiva' => $movimiento->fecha_efectiva->toDateString(),
                'referencia' => $movimiento->referencia,
                'medio' => $movimiento->medio,
                'importe_clp' => $montoPago,
                'estado_rectificacion' => $rectificacion ? 'REVERTIDO' : ($elegible ? 'VIGENTE' : 'NO_APLICA'),
            ],
            'pago_original' => $pago ? [
                'pago_id' => $pago->id,
                'folio' => $solicitud?->folio,
                'socio_nombre' => $socio?->user?->name,
                'fecha_pago' => $pago->fecha_pago->toDateString(),
                'referencia' => $pago->referencia,
                'importe_clp' => $montoPago,
            ] : null,
            'versiones' => $solicitud && $pago ? [
                'revision_expediente' => (int) $solicitud->revision_expediente,
                'revision_financiera' => (int) $pago->revision_financiera,
                'solicitud_folio' => $solicitud->folio,
                'estado_solicitud' => $solicitud->estado->value,
            ] : null,
            'contramovimiento' => $contramovimiento ? [
                'movimiento_id' => $contramovimiento->id,
                'fecha_efectiva' => $contramovimiento->fecha_efectiva->toDateString(),
                'referencia' => $contramovimiento->referencia,
                'importe_clp' => (int) $contramovimiento->monto_clp,
                'movimiento_original_id' => $movimiento->id,
            ] : null,
            'rectificacion' => $rectificacion ? [
                'causal' => $rectificacion->causal,
                'motivo' => $rectificacion->motivo,
                'fecha_efectiva' => $rectificacion->fecha_efectiva->toDateString(),
                'restituyo_cupo' => (bool) $rectificacion->restituyo_cupo,
            ] : null,
            'efecto_esperado' => [
                'anio_cupo' => $anioCupo,
                'caja_ingreso_clp' => $montoPago,
                'consumo_neto_actual_clp' => $consumoActual,
                'disponible_actual_clp' => $disponibleActual,
                'por_causal' => array_map(function (CausalRectificacionReembolso $c) use ($montoPago, $consumoActual, $disponibleActual) {
                    $restituye = $c->autorizaRestitucionCupo();

                    return [
                        'causal' => $c->value,
                        'etiqueta' => match ($c) {
                            CausalRectificacionReembolso::ErrorAcreditacion => 'Error de acreditación',
                            CausalRectificacionReembolso::ErrorSinRestitucion => 'Error sin restitución de cupo',
                        },
                        'restituye_cupo' => $restituye,
                        'consumo_neto_tras_clp' => $restituye && $consumoActual !== null
                            ? $consumoActual - $montoPago
                            : $consumoActual,
                        'disponible_tras_clp' => $restituye && $disponibleActual !== null
                            ? $disponibleActual + $montoPago
                            : $disponibleActual,
                    ];
                }, CausalRectificacionReembolso::cases()),
            ],
            'documentos_respaldo' => $solicitud
                ? $solicitud->documentos->map(fn ($d) => [
                    'documento_id' => $d->id,
                    'etiqueta' => $d->tipo_requisito.' · '.$d->nombre_original,
                ])->all()
                : [],
            'acciones' => [
                'rectificar' => $puedeRectificar,
            ],
        ];
    }

    private function asegurarConsulta(User $consultante): void
    {
        if ($consultante->esDirectorio() && app()->environment(['local', 'testing'])) {
            $this->acceso->operativo();

            return;
        }

        $this->acceso->puedeConsultar($consultante);
    }

    private function esElegibleRectificacion(MovimientoFinanciero $movimiento, ?Pago $pago): bool
    {
        if ($movimiento->categoria !== CategoriaMovimientoFinanciero::ReembolsoSalud
            || $movimiento->sentido !== SentidoMovimientoFinanciero::Egreso
            || $movimiento->movimiento_original_id !== null) {
            return false;
        }

        if ($pago === null) {
            return false;
        }

        $solicitud = $pago->solicitud;
        if ($solicitud === null || $solicitud->estado !== EstadoSolicitud::Pagada) {
            return false;
        }

        if (FinanzasRectificacionReembolso::query()->where('movimiento_financiero_id', $movimiento->id)->exists()) {
            return false;
        }

        if (MovimientoFinanciero::query()->where('movimiento_original_id', $movimiento->id)->exists()) {
            return false;
        }

        return true;
    }
}