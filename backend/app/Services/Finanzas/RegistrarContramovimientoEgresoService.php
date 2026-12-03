<?php

namespace App\Services\Finanzas;

use App\Enums\Finanzas\EstadoImputacionMovimiento;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use App\Support\ReferenciaBancariaNormalizador;

final class RegistrarContramovimientoEgresoService
{
    public function revertirEgresoBeneficioSocio(
        User $actor,
        MovimientoFinanciero $egresoOriginal,
        int $documentoId,
        string $fechaEfectiva,
        string $sufijoReferencia,
    ): MovimientoFinanciero {
        return $this->crearContramovimientoIngreso($actor, $egresoOriginal, $documentoId, $fechaEfectiva, 'BEN', $sufijoReferencia);
    }

    public function revertirEgresoReembolsoSalud(
        User $actor,
        MovimientoFinanciero $egresoOriginal,
        int $documentoId,
        string $fechaEfectiva,
        string $sufijoReferencia,
    ): MovimientoFinanciero {
        return $this->crearContramovimientoIngreso($actor, $egresoOriginal, $documentoId, $fechaEfectiva, 'SAL', $sufijoReferencia);
    }

    private function crearContramovimientoIngreso(
        User $actor,
        MovimientoFinanciero $egresoOriginal,
        int $documentoId,
        string $fechaEfectiva,
        string $prefijo,
        string $sufijoReferencia,
    ): MovimientoFinanciero {
        $referencia = 'RECT-'.$prefijo.'-'.$sufijoReferencia.'-'.$egresoOriginal->id;
        $refNorm = ReferenciaBancariaNormalizador::normalizar(
            $referencia,
            (int) $egresoOriginal->cuenta_id,
            (string) $egresoOriginal->medio,
        );

        return MovimientoFinanciero::query()->create([
            'cuenta_id' => $egresoOriginal->cuenta_id,
            'categoria' => $egresoOriginal->categoria,
            'sentido' => SentidoMovimientoFinanciero::Ingreso,
            'origen' => $egresoOriginal->origen,
            'monto_clp' => (int) $egresoOriginal->monto_clp,
            'fecha_efectiva' => $fechaEfectiva,
            'medio' => $egresoOriginal->medio,
            'referencia' => $referencia,
            'referencia_normalizada' => $refNorm,
            'documento_id' => $documentoId,
            'estado' => 'ACREDITADO',
            'imputacion_estado' => EstadoImputacionMovimiento::Imputado,
            'registrado_por' => $actor->id,
            'movimiento_original_id' => $egresoOriginal->id,
        ]);
    }
}