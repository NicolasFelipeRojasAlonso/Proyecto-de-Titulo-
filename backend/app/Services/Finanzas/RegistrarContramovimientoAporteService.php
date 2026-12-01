<?php

namespace App\Services\Finanzas;

use App\Enums\Finanzas\EstadoImputacionMovimiento;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use App\Support\ReferenciaBancariaNormalizador;

final class RegistrarContramovimientoAporteService
{
    public function __construct(
        private readonly ComprobantePrivadoService $comprobantes,
    ) {
    }

    public function revertirIngreso(
        User $actor,
        MovimientoFinanciero $ingresoOriginal,
        int $documentoId,
        string $fechaEfectiva,
        string $sufijoReferencia,
    ): MovimientoFinanciero {
        $this->comprobantes->validarPresente($documentoId);

        $referencia = 'REV-'.$sufijoReferencia.'-'.$ingresoOriginal->id;
        $refNorm = ReferenciaBancariaNormalizador::normalizar(
            $referencia,
            (int) $ingresoOriginal->cuenta_id,
            (string) $ingresoOriginal->medio,
        );

        return MovimientoFinanciero::query()->create([
            'cuenta_id' => $ingresoOriginal->cuenta_id,
            'categoria' => $ingresoOriginal->categoria,
            'sentido' => SentidoMovimientoFinanciero::Egreso,
            'origen' => $ingresoOriginal->origen,
            'monto_clp' => (int) $ingresoOriginal->monto_clp,
            'fecha_efectiva' => $fechaEfectiva,
            'medio' => $ingresoOriginal->medio,
            'referencia' => $referencia,
            'referencia_normalizada' => $refNorm,
            'documento_id' => $documentoId,
            'estado' => 'ACREDITADO',
            'imputacion_estado' => EstadoImputacionMovimiento::Imputado,
            'registrado_por' => $actor->id,
            'movimiento_original_id' => $ingresoOriginal->id,
        ]);
    }
}