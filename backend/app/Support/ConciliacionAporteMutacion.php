<?php

namespace App\Support;

use App\Enums\EstadoConciliacionAporte;
use App\Models\ConciliacionAporte;

final class ConciliacionAporteMutacion
{
    public static function admiteRegistroFinanciero(ConciliacionAporte $conciliacion): bool
    {
        return in_array($conciliacion->estado, [
            EstadoConciliacionAporte::Pendiente,
            EstadoConciliacionAporte::ConDiferencias,
        ], true);
    }

    public static function admiteReversoFinanciero(ConciliacionAporte $conciliacion): bool
    {
        return in_array($conciliacion->estado, [
            EstadoConciliacionAporte::Pendiente,
            EstadoConciliacionAporte::ConDiferencias,
            EstadoConciliacionAporte::Conciliada,
            EstadoConciliacionAporte::Regularizada,
        ], true);
    }
}