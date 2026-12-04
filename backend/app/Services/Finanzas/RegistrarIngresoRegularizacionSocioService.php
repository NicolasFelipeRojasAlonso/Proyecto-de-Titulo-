<?php

namespace App\Services\Finanzas;

use App\Enums\Finanzas\CategoriaMovimientoFinanciero;
use App\Enums\Finanzas\EstadoImputacionMovimiento;
use App\Enums\Finanzas\OrigenMovimientoFinanciero;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Exceptions\AporteConflictoException;
use App\Models\CuentaCaja;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use App\Support\ReferenciaBancariaNormalizador;
use Illuminate\Support\Facades\DB;

final class RegistrarIngresoRegularizacionSocioService
{
    public function __construct(
        private readonly ComprobantePrivadoService $comprobantes,
    ) {
    }

    /**
     * @return array{movimiento: MovimientoFinanciero, referencia_normalizada: string}
     */
    public function acreditarNuevo(
        User $actor,
        int $cuentaId,
        string $medio,
        string $fechaEfectiva,
        int $montoClp,
        string $referencia,
        int $documentoId,
    ): array {
        $this->comprobantes->validarPresente($documentoId);

        if ($montoClp < 1) {
            throw new \DomainException('El monto debe ser un entero positivo en CLP.');
        }

        $cuenta = CuentaCaja::query()->findOrFail($cuentaId);
        $refNorm = ReferenciaBancariaNormalizador::normalizar($referencia, $cuenta->id, $medio);

        $existe = MovimientoFinanciero::query()
            ->where('referencia_normalizada', $refNorm)
            ->exists();
        if ($existe) {
            throw new AporteConflictoException(
                'ABONO_DUPLICADO',
                'Ya existe un ingreso con la misma referencia bancaria para esta cuenta y medio.',
            );
        }

        try {
            $movimiento = MovimientoFinanciero::query()->create([
                'cuenta_id' => $cuenta->id,
                'categoria' => CategoriaMovimientoFinanciero::RegularizacionSocio,
                'sentido' => SentidoMovimientoFinanciero::Ingreso,
                'origen' => OrigenMovimientoFinanciero::RegularizacionAporte,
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
                    'ABONO_DUPLICADO',
                    'Ya existe un ingreso con la misma referencia bancaria para esta cuenta y medio.',
                );
            }
            throw $e;
        }

        return [
            'movimiento' => $movimiento,
            'referencia_normalizada' => $refNorm,
        ];
    }

    public function reservarParaImputacion(MovimientoFinanciero $movimiento): MovimientoFinanciero
    {
        return DB::transaction(function () use ($movimiento) {
            /** @var MovimientoFinanciero $bloqueado */
            $bloqueado = MovimientoFinanciero::query()
                ->whereKey($movimiento->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($bloqueado->imputacion_estado === EstadoImputacionMovimiento::Imputado) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'El movimiento financiero ya está imputado a un período.',
                );
            }

            $bloqueado->imputacion_estado = EstadoImputacionMovimiento::Imputado;
            $bloqueado->save();

            return $bloqueado->fresh();
        });
    }
}