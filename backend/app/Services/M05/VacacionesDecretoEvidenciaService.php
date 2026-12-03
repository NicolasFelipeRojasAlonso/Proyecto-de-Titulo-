<?php

namespace App\Services\M05;

use App\Services\Finanzas\ComprobantePrivadoService;
use Illuminate\Support\Facades\Storage;

final class VacacionesDecretoEvidenciaService
{
    public function __construct(
        private readonly ComprobantePrivadoService $comprobantes,
    ) {}

    /**
     * @return array{
     *   tipo: string,
     *   socio_id: int,
     *   periodo_clave: string,
     *   decreto_ref: string,
     *   unidad_acreditada: string,
     *   dias_habiles_continuos: int
     * }
     */
    public function socioIdRespaldo(int $respaldoDocumentoId): int
    {
        $this->comprobantes->validarPresente($respaldoDocumentoId);
        $ruta = Storage::disk('local')->path('private/finanzas/comprobantes/'.$respaldoDocumentoId.'.json');
        if (! is_readable($ruta)) {
            throw new \DomainException('No fue posible leer la evidencia del decreto.');
        }
        $datos = json_decode((string) file_get_contents($ruta), true, 512, JSON_THROW_ON_ERROR);
        if (($datos['tipo'] ?? '') !== 'DECRETO_VACACIONES_SYNTH') {
            throw new \DomainException('La evidencia no corresponde a un decreto de vacaciones autorizado.');
        }

        return (int) $datos['socio_id'];
    }

    public function leer(int $respaldoDocumentoId): array
    {
        $this->comprobantes->validarPresente($respaldoDocumentoId);
        $ruta = Storage::disk('local')->path('private/finanzas/comprobantes/'.$respaldoDocumentoId.'.json');
        if (! is_readable($ruta)) {
            throw new \DomainException('No fue posible leer la evidencia del decreto.');
        }
        $datos = json_decode((string) file_get_contents($ruta), true, 512, JSON_THROW_ON_ERROR);
        if (($datos['tipo'] ?? '') !== 'DECRETO_VACACIONES_SYNTH') {
            throw new \DomainException('La evidencia no corresponde a un decreto de vacaciones autorizado.');
        }

        return [
            'tipo' => (string) $datos['tipo'],
            'socio_id' => (int) $datos['socio_id'],
            'periodo_clave' => trim((string) $datos['periodo_clave']),
            'decreto_ref' => trim((string) $datos['decreto_ref']),
            'unidad_acreditada' => trim((string) $datos['unidad_acreditada']),
            'dias_habiles_continuos' => (int) $datos['dias_habiles_continuos'],
        ];
    }

    /**
     * @return list<string>
     */
    public function validarContraFila(int $socioId, string $periodoClave, string $decretoRef, int $respaldoId): array
    {
        try {
            $ev = $this->leer($respaldoId);
        } catch (\DomainException $e) {
            return [$e->getMessage()];
        }
        $errores = [];
        if ($ev['socio_id'] !== $socioId) {
            $errores[] = 'El decreto no está autorizado para este socio.';
        }
        if ($ev['periodo_clave'] !== trim($periodoClave)) {
            $errores[] = 'El decreto no corresponde al período de la liquidación.';
        }
        if (strcasecmp($ev['decreto_ref'], trim($decretoRef)) !== 0) {
            $errores[] = 'La referencia de decreto no coincide con la evidencia.';
        }

        return $errores;
    }
}