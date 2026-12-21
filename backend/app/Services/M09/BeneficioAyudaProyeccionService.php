<?php

namespace App\Services\M09;

use App\Models\M09OrdenPago;
use App\Models\Socio;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class BeneficioAyudaProyeccionService
{
    /**
     * @return array{estado: string, total_acreditado_clp: int, anio: int}
     */
    public function resumenSeccion(Socio $socio, int $anio): array
    {
        $total = (int) M09OrdenPago::query()
            ->where('socio_id', $socio->id)
            ->where('estado', 'PAGADO_ACREDITADO')
            ->whereYear('fecha_pago_efectiva', $anio)
            ->sum('importe_clp');

        return [
            'estado' => 'DISPONIBLE',
            'total_acreditado_clp' => $total,
            'anio' => $anio,
            'revision_cartola' => $this->revisionCartolaAyudas($socio, $anio),
        ];
    }

    public function revisionCartolaAyudas(Socio $socio, int $anio): string
    {
        $ultimo = M09OrdenPago::query()
            ->where('socio_id', $socio->id)
            ->where('estado', 'PAGADO_ACREDITADO')
            ->whereYear('fecha_pago_efectiva', $anio)
            ->max('updated_at');

        return hash('sha256', 'cartola-ayudas|'.$socio->id.'|'.$anio.'|'.($ultimo ?? 'vacio'));
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listarAcreditados(
        Socio $socio,
        int $anio,
        int $page,
        int $perPage,
        ?int $mes = null,
        ?int $bonoOrdenId = null,
    ): array {
        $q = $this->consultaAcreditados($socio, $anio, $mes, $bonoOrdenId)->with('solicitud');
        $q->orderByDesc('fecha_pago_efectiva')
            ->orderByDesc('id');

        /** @var LengthAwarePaginator<int, M09OrdenPago> $paginator */
        $paginator = $q->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => $paginator->getCollection()->map(fn (M09OrdenPago $o) => $this->mapearAyuda($o))->values()->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'anio' => $anio,
                'revision_cartola' => $this->revisionCartolaAyudas($socio, $anio),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listarAcreditadosParaExport(Socio $socio, int $anio, ?int $mes = null, ?int $bonoOrdenId = null): array
    {
        return $this->consultaAcreditados($socio, $anio, $mes, $bonoOrdenId)
            ->with('solicitud')
            ->orderByDesc('fecha_pago_efectiva')
            ->orderByDesc('id')
            ->get()
            ->map(fn (M09OrdenPago $o) => array_merge($this->mapearAyuda($o, true), [
                'folio' => $o->folio_origen,
                'referencia' => $o->referencia_pago ?? $o->folio_origen,
                'medio' => 'transferencia',
            ]))
            ->values()
            ->all();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<M09OrdenPago>
     */
    private function consultaAcreditados(Socio $socio, int $anio, ?int $mes, ?int $bonoOrdenId)
    {
        $q = M09OrdenPago::query()
            ->where('socio_id', $socio->id)
            ->where('estado', 'PAGADO_ACREDITADO')
            ->whereYear('fecha_pago_efectiva', $anio);
        if ($mes !== null && $mes >= 1 && $mes <= 12) {
            $q->whereMonth('fecha_pago_efectiva', $mes);
        }
        if ($bonoOrdenId !== null && $bonoOrdenId > 0) {
            $q->where('id', $bonoOrdenId);
        }

        return $q;
    }

    public function ayudaPropia(Socio $socio, string $movimientoId): ?M09OrdenPago
    {
        return M09OrdenPago::query()
            ->where('cartola_movimiento_id', $movimientoId)
            ->where('socio_id', $socio->id)
            ->where('estado', 'PAGADO_ACREDITADO')
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detalleAyuda(Socio $socio, string $movimientoId): ?array
    {
        $orden = $this->ayudaPropia($socio, $movimientoId);
        if ($orden === null) {
            return null;
        }

        return $this->mapearAyuda($orden, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapearAyuda(M09OrdenPago $o, bool $detalle = false): array
    {
        $codigoBono = $o->solicitud?->beneficio_codigo;

        $base = [
            'orden_id' => (int) $o->id,
            'beneficio_codigo' => $codigoBono,
            'movimiento_id' => $o->cartola_movimiento_id,
            'concepto' => $o->concepto,
            'importe_clp' => (int) $o->importe_clp,
            'fecha_efectiva' => $o->fecha_pago_efectiva?->toDateString(),
            'estado' => $o->estado,
            'estado_etiqueta' => 'Acreditado',
            'folio_origen' => $o->folio_origen,
        ];
        if ($detalle) {
            $base['referencia'] = $o->referencia_pago;
            $base['medio'] = 'transferencia';
        }

        return $base;
    }
}