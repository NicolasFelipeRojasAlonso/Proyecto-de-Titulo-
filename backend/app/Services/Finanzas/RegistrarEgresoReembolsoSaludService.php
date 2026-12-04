<?php

namespace App\Services\Finanzas;

use App\Enums\Finanzas\CategoriaMovimientoFinanciero;
use App\Enums\Finanzas\OrigenMovimientoFinanciero;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Models\CuentaCaja;
use App\Models\MovimientoFinanciero;
use App\Models\Pago;
use App\Models\User;
use App\Support\ReferenciaBancariaNormalizador;
final class RegistrarEgresoReembolsoSaludService
{
    public function acreditar(Pago $pago, User $actor, int $pagoId): MovimientoFinanciero
    {
        if ($pago->movimiento_financiero_id !== null) {
            return MovimientoFinanciero::query()->findOrFail($pago->movimiento_financiero_id);
        }

        $cuenta = CuentaCaja::query()->orderBy('id')->firstOrFail();
        $refNorm = ReferenciaBancariaNormalizador::normalizar(
            $pago->referencia,
            $cuenta->id,
            $pago->medio,
        );

        $movimiento = MovimientoFinanciero::query()->create([
            'cuenta_id' => $cuenta->id,
            'categoria' => CategoriaMovimientoFinanciero::ReembolsoSalud,
            'sentido' => SentidoMovimientoFinanciero::Egreso,
            'origen' => OrigenMovimientoFinanciero::ReembolsoSalud,
            'monto_clp' => (int) $pago->monto,
            'fecha_efectiva' => $pago->fecha_pago,
            'medio' => $pago->medio,
            'referencia' => $pago->referencia,
            'referencia_normalizada' => $refNorm.'|pago:'.$pagoId,
            'documento_id' => null,
            'estado' => 'ACREDITADO',
            'imputacion_estado' => 'DISPONIBLE',
            'registrado_por' => $actor->id,
        ]);

        $pago->forceFill(['movimiento_financiero_id' => $movimiento->id])->save();

        return $movimiento;
    }
}