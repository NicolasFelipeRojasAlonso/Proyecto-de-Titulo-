<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Storage;

final class BaseAporteRespaldoFactory
{
    /**
     * @param list<array<string, mixed>> $registros
     */
    public static function guardar(int $documentoId, array $registros, array $meta = []): void
    {
        Storage::disk('local')->put(
            'private/aportes/bases/'.$documentoId.'.json',
            json_encode(array_merge([
                'criterio_corte' => '2025-11-30',
                'regla_version' => 'PV-M07-01-SYNTH-1',
                'certificado_por_ref' => 'DEMO-RRHH',
                'certificado_at' => '2025-11-28T12:00:00+00:00',
            ], $meta, ['registros' => $registros]), JSON_THROW_ON_ERROR),
        );
    }
}