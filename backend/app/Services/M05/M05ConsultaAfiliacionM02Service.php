<?php

namespace App\Services\M05;

use App\Models\Socio;
use App\Services\M02\M02ConsultaAfiliacionService;

/**
 * Consulta de afiliación / carencia al corte (M02) para beneficios excepcionales.
 */
final class M05ConsultaAfiliacionM02Service
{
    public function __construct(
        private readonly M02ConsultaAfiliacionService $m02,
    ) {}

    /**
     * @return array{
     *   acreditada: bool,
     *   codigo: string,
     *   mensaje: string,
     *   fecha_referencia: string,
     *   fuente: string,
     *   hechos: array<string, mixed>
     * }
     */
    public function vigenciaAfiliadoEnFecha(Socio $socio, string $fechaReferencia): array
    {
        return $this->m02->vigenciaEnFecha($socio, $fechaReferencia);
    }
}