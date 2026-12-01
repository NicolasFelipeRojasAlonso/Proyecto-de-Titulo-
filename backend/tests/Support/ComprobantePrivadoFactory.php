<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Storage;

final class ComprobantePrivadoFactory
{
    public static function guardar(int $documentoId, array $meta = []): void
    {
        Storage::disk('local')->put(
            'private/finanzas/comprobantes/'.$documentoId.'.json',
            json_encode(array_merge([
                'tipo' => 'COMPROBANTE_ABONO_DEMO',
                'cuenta_codigo' => 'BANCO_ESTADO_OP',
            ], $meta), JSON_THROW_ON_ERROR),
        );
    }
}