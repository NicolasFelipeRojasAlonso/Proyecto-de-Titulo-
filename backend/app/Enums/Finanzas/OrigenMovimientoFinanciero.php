<?php

namespace App\Enums\Finanzas;

enum OrigenMovimientoFinanciero: string
{
    case AbonoAporte = 'ABONO_APORTE';
    case RegularizacionAporte = 'REGULARIZACION_APORTE';
    case FinanzasManual = 'FINANZAS_MANUAL';
    case ReembolsoSalud = 'REEMBOLSO_SALUD';
    case BeneficioSocio = 'BENEFICIO_SOCIO';
    case AporteMunicipal = 'APORTE_MUNICIPAL';
}