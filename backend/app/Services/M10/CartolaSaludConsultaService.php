<?php

namespace App\Services\M10;

use App\Models\CupoMovimiento;
use App\Models\Pago;
use App\Models\Socio;
use App\Services\M04\SaludCupoProyeccionService;
use App\Services\M07\AporteIndividualCartolaProyeccionService;
use App\Services\M09\BeneficioAyudaProyeccionService;
use App\Services\M09\SaludPagoProyeccionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
final class CartolaSaludConsultaService
{
    public function __construct(
        private readonly SaludCupoProyeccionService $cupoM04,
        private readonly SaludPagoProyeccionService $pagoM09,
        private readonly AporteIndividualCartolaProyeccionService $aportesM07,
        private readonly BeneficioAyudaProyeccionService $ayudasM09,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function resumen(Socio $socio, int $anio): array
    {
        $salud = $this->cupoM04->resumenCupo($socio, $anio);

        return [
            'anio' => $anio,
            'revision_cartola' => $this->revisionCartola($socio, $anio),
            'consultada_at' => now('UTC')->toIso8601String(),
            'salud' => array_merge(['estado' => 'DISPONIBLE'], $salud),
            'ayudas' => $this->ayudasM09->resumenSeccion($socio, $anio),
            'aportes' => $this->aportesM07->resumenSeccion($socio, $anio),
        ];
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function ayudasBeneficio(
        Socio $socio,
        int $anio,
        int $page,
        int $perPage,
        ?int $mes = null,
        ?int $bonoOrdenId = null,
    ): array {
        return $this->ayudasM09->listarAcreditados($socio, $anio, $page, $perPage, $mes, $bonoOrdenId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function movimientosAyudasParaExport(Socio $socio, int $anio, ?int $mes = null, ?int $bonoOrdenId = null): array
    {
        return $this->ayudasM09->listarAcreditadosParaExport($socio, $anio, $mes, $bonoOrdenId);
    }

    public function revisionCartolaAyudas(Socio $socio, int $anio): string
    {
        return $this->ayudasM09->revisionCartolaAyudas($socio, $anio);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detalleAyuda(Socio $socio, string $movimientoId): ?array
    {
        return $this->ayudasM09->detalleAyuda($socio, $movimientoId);
    }

    public function ayudaPropia(Socio $socio, string $movimientoId): ?\App\Models\M09OrdenPago
    {
        return $this->ayudasM09->ayudaPropia($socio, $movimientoId);
    }

    public function pagosSalud(Socio $socio, int $anioCupo, int $page, int $perPage): array
    {
        $query = Pago::query()
            ->whereHas('solicitud', function ($q) use ($socio, $anioCupo) {
                $q->where('socio_id', $socio->id)
                    ->whereYear('fecha_prestacion', $anioCupo);
            })
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id');

        /** @var LengthAwarePaginator<int, Pago> $paginator */
        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => $paginator->getCollection()->map(fn (Pago $p) => $this->pagoM09->mapearPagoSalud($p))->values()->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'revision_cartola' => $this->revisionCartola($socio, $anioCupo),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detalleSalud(Socio $socio, string $movimientoId): ?array
    {
        $resumen = $this->pagoM09->pagoParaSocio($socio, $movimientoId);
        if ($resumen === null) {
            return null;
        }

        $pago = Pago::query()->where('cartola_movimiento_id', $movimientoId)->firstOrFail();
        $cupo = $this->cupoM04->cupoMovimientoPorPago((int) $pago->id);
        $saldo = $this->cupoM04->saldoHistorico($cupo);

        return array_merge($resumen, [
            'saldo_resultante_clp' => $saldo['saldo_resultante_clp'],
            'saldo_historico_etiqueta' => $saldo['saldo_historico_etiqueta'],
            'cupo_movimiento_id' => $cupo?->id,
            'disponible_actual_clp' => $this->cupoM04->resumenCupo($socio, (int) $resumen['anio_cupo'])['disponible_clp'],
        ]);
    }

    public function pagoPropio(Socio $socio, string $movimientoId): ?Pago
    {
        return Pago::query()
            ->where('cartola_movimiento_id', $movimientoId)
            ->whereHas('solicitud', fn ($q) => $q->where('socio_id', $socio->id))
            ->first();
    }

    public function revisionCartolaSalud(Socio $socio, int $anio): string
    {
        return $this->revisionCartola($socio, $anio);
    }

    /**
     * Movimientos salud del año (opcional mes) para exportación M13.
     *
     * @return list<array<string, mixed>>
     */
    public function movimientosSaludParaExport(Socio $socio, int $anio, ?int $mes = null): array
    {
        $query = Pago::query()
            ->whereHas('solicitud', function ($q) use ($socio, $anio, $mes) {
                $q->where('socio_id', $socio->id)
                    ->whereYear('fecha_prestacion', $anio);
                if ($mes !== null && $mes >= 1 && $mes <= 12) {
                    $q->whereMonth('fecha_prestacion', $mes);
                }
            })
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id');

        return $query->get()
            ->map(function (Pago $p) use ($socio) {
                $fila = $this->pagoM09->mapearPagoSalud($p);
                $cupo = $this->cupoM04->cupoMovimientoPorPago((int) $p->id);
                $saldo = $this->cupoM04->saldoHistorico($cupo);
                $fila['saldo_resultante_clp'] = $saldo['saldo_resultante_clp'];
                $fila['saldo_historico_etiqueta'] = $saldo['saldo_historico_etiqueta'];
                $fila['recepcion_etiqueta'] = $this->pagoM09->recepcion($p)['estado_etiqueta'];

                return $fila;
            })
            ->values()
            ->all();
    }

    private function revisionCartola(Socio $socio, int $anio): string
    {
        $ultimo = DB::table('pagos')
            ->join('solicitudes', 'solicitudes.id', '=', 'pagos.solicitud_id')
            ->where('solicitudes.socio_id', $socio->id)
            ->whereYear('solicitudes.fecha_prestacion', $anio)
            ->max('pagos.updated_at');

        return hash('sha256', 'cartola|'.$socio->id.'|'.$anio.'|'.($ultimo ?? 'vacio'));
    }
}