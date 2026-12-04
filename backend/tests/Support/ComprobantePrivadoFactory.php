<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Storage;

final class ComprobantePrivadoFactory
{
    public static function decretoVacaciones(
        int $documentoId,
        int $socioId,
        string $periodoClave,
        string $decretoRef,
        string $unidadAcreditada,
        int $diasHabiles,
    ): void {
        self::guardar($documentoId, [
            'tipo' => 'DECRETO_VACACIONES_SYNTH',
            'socio_id' => $socioId,
            'periodo_clave' => $periodoClave,
            'decreto_ref' => $decretoRef,
            'unidad_acreditada' => $unidadAcreditada,
            'dias_habiles_continuos' => $diasHabiles,
        ]);
    }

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