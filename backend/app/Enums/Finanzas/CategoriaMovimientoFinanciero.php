<?php

namespace App\Enums\Finanzas;

enum CategoriaMovimientoFinanciero: string
{
    case AportePlanilla = 'APORTE_PLANILLA';
    case RegularizacionSocio = 'REGULARIZACION_SOCIO';
}