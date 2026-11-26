<?php

namespace App\Services\Reembolso;

use Carbon\Carbon;
use Carbon\CarbonInterface;

final class ReglasReembolso
{
    public const TOPE_ANUAL_CLP = 150_000;

    public const DIAS_PLAZO_MAX = 30;

    public const MESES_CARENCIA = 6;

    /** @return list<string> */
    public static function documentosRequeridos(string $tipoPrestacion): array
    {
        return match ($tipoPrestacion) {
            'medicamentos' => ['Receta médica', 'Boleta'],
            'consulta' => ['Boleta de atención', 'Comprobante de pago'],
            'examenes' => ['Orden médica', 'Boleta'],
            'programa' => ['Programa o presupuesto', 'Boleta'],
            default => ['Boleta', 'Documento de respaldo'],
        };
    }

    public static function fechaHabilitacionBeneficios(CarbonInterface $fechaIngreso): CarbonInterface
    {
        return $fechaIngreso->copy()->startOfDay()->addMonths(self::MESES_CARENCIA);
    }

    public static function cumpleCarencia(CarbonInterface $fechaIngreso, ?CarbonInterface $hoy = null): bool
    {
        $hoy ??= Carbon::today();

        return $fechaIngreso->copy()->startOfDay()->diffInMonths($hoy->copy()->startOfDay()) >= self::MESES_CARENCIA;
    }

    public static function dentroDePlazo(CarbonInterface $fechaPrestacion, ?CarbonInterface $hoy = null): bool
    {
        $hoy ??= Carbon::today();
        if ($fechaPrestacion->greaterThan($hoy)) {
            return false;
        }

        return $fechaPrestacion->diffInDays($hoy) <= self::DIAS_PLAZO_MAX;
    }

    public static function montoReembolsable(int $montoSolicitado, int $saldoDisponible): int
    {
        if ($saldoDisponible <= 0) {
            return 0;
        }

        return min($montoSolicitado, $saldoDisponible);
    }
}