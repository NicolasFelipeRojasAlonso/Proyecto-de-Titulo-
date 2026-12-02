<?php

namespace App\Services\M08;

use App\Enums\Finanzas\CategoriaMovimientoFinanciero;
use App\Enums\Finanzas\EstadoImputacionMovimiento;
use App\Enums\Finanzas\OrigenMovimientoFinanciero;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Exceptions\AporteConflictoException;
use App\Models\CuentaCaja;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use App\Services\Finanzas\ComprobantePrivadoService;
use App\Support\ReferenciaBancariaNormalizador;

final class M08IngresoMunicipalFinanzasService
{
    public function __construct(
        private readonly ComprobantePrivadoService $comprobantes,
    ) {}

    /**
     * @return array{movimiento: MovimientoFinanciero, referencia_normalizada: string}
     */
    public function acreditar(
        User $actor,
        int $cuentaId,
        string $medio,
        string $fechaEfectiva,
        int $montoClp,
        string $referencia,
        int $documentoId,
    ): array {
        $this->comprobantes->validarPresente($documentoId);

        $cuenta = CuentaCaja::query()->findOrFail($cuentaId);
        $refNorm = ReferenciaBancariaNormalizador::normalizar($referencia, $cuenta->id, $medio);

        if (MovimientoFinanciero::query()->where('referencia_normalizada', $refNorm)->exists()) {
            throw new AporteConflictoException(
                'TRANSFERENCIA_DUPLICADA',
                'Ya existe un ingreso con la misma identidad bancaria.',
            );
        }

        try {
            $movimiento = MovimientoFinanciero::query()->create([
                'cuenta_id' => $cuenta->id,
                'categoria' => CategoriaMovimientoFinanciero::AporteMunicipal,
                'sentido' => SentidoMovimientoFinanciero::Ingreso,
                'origen' => OrigenMovimientoFinanciero::AporteMunicipal,
                'monto_clp' => $montoClp,
                'fecha_efectiva' => $fechaEfectiva,
                'medio' => $medio,
                'referencia' => $referencia,
                'referencia_normalizada' => $refNorm,
                'documento_id' => $documentoId,
                'estado' => 'ACREDITADO',
                'imputacion_estado' => EstadoImputacionMovimiento::Disponible,
                'registrado_por' => $actor->id,
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_contains($e->getMessage(), 'referencia_normalizada')) {
                throw new AporteConflictoException(
                    'TRANSFERENCIA_DUPLICADA',
                    'Ya existe un ingreso con la misma identidad bancaria.',
                );
            }
            throw $e;
        }

        return ['movimiento' => $movimiento, 'referencia_normalizada' => $refNorm];
    }
}