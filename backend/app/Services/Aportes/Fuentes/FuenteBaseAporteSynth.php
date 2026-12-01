<?php

namespace App\Services\Aportes\Fuentes;

use Illuminate\Support\Facades\Storage;

/**
 * Fuente de prueba (local/testing). La nómina oficial RR.HH. queda pendiente de validación municipal.
 */
final class FuenteBaseAporteSynth
{
    public const CODIGO = 'PERALILLO_RRHH_BASE_SYNTH';

    /**
     * @return array{
     *   criterio_corte: ?string,
     *   regla_version: ?string,
     *   certificado_por_ref: ?string,
     *   certificado_at: ?string,
     *   registros: list<array<string, mixed>>
     * }
     */
    public function leerRespaldo(int $documentoId): array
    {
        $ruta = $this->rutaDocumento($documentoId);
        if (! Storage::disk('local')->exists($ruta)) {
            throw new \DomainException('Respaldo privado de base no encontrado para el documento indicado.');
        }

        $json = json_decode(Storage::disk('local')->get($ruta), true);
        if (! is_array($json) || ! isset($json['registros']) || ! is_array($json['registros'])) {
            throw new \DomainException('El respaldo de base no tiene el formato esperado.');
        }

        return [
            'criterio_corte' => isset($json['criterio_corte']) ? (string) $json['criterio_corte'] : null,
            'regla_version' => isset($json['regla_version']) ? (string) $json['regla_version'] : null,
            'certificado_por_ref' => isset($json['certificado_por_ref']) ? (string) $json['certificado_por_ref'] : null,
            'certificado_at' => isset($json['certificado_at']) ? (string) $json['certificado_at'] : null,
            'registros' => $json['registros'],
        ];
    }

    public function rutaDocumento(int $documentoId): string
    {
        return 'private/aportes/bases/'.$documentoId.'.json';
    }
}