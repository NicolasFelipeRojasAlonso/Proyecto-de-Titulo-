<?php

namespace App\Enums\Finanzas;

enum CategoriaMovimientoFinanciero: string
{
    case AportePlanilla = 'APORTE_PLANILLA';
    case RegularizacionSocio = 'REGULARIZACION_SOCIO';
    case ReembolsoSalud = 'REEMBOLSO_SALUD';
    case BeneficioSocio = 'BENEFICIO_SOCIO';
    case AporteMunicipal = 'APORTE_MUNICIPAL';
}