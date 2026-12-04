<?php

namespace App\Services\Finanzas;

use App\Enums\TipoComprobanteFinancieroM07;
use App\Exceptions\AporteConflictoException;
use App\Models\ComprobanteFinancieroPrivado;
use App\Models\PeriodoAporte;
use App\Models\User;
use App\Policies\PeriodoAportePolicy;

final class ComprobanteFinancieroVinculoService
{
    public function validarParaOperacion(
        int $documentoId,
        TipoComprobanteFinancieroM07 $tipoEsperado,
        PeriodoAporte $periodo,
        User $actor,
    ): void {
        $registro = ComprobanteFinancieroPrivado::query()->find($documentoId);
        if ($registro === null) {
            return;
        }

        if (! (new PeriodoAportePolicy)->view($actor, $periodo)) {
            throw new AporteConflictoException('ESTADO_INVALIDO', 'Sin permiso sobre el período del comprobante.');
        }

        if ((int) $registro->periodo_aporte_id !== (int) $periodo->id) {
            throw new AporteConflictoException(
                'ESTADO_INVALIDO',
                'El comprobante no corresponde al período de la operación.',
            );
        }

        if ($registro->tipo_comprobante !== $tipoEsperado) {
            throw new AporteConflictoException(
                'ESTADO_INVALIDO',
                'El tipo de comprobante no coincide con la operación solicitada.',
            );
        }

        if (! $registro->estaDisponible()) {
            throw new AporteConflictoException(
                'ESTADO_INVALIDO',
                'El comprobante ya fue utilizado en otra operación.',
            );
        }
    }

    public function marcarConsumido(
        int $documentoId,
        string $consumidoEn,
        int $referenciaId,
    ): void {
        if (ComprobanteFinancieroPrivado::query()->whereKey($documentoId)->doesntExist()) {
            return;
        }

        ComprobanteFinancieroPrivado::query()
            ->whereKey($documentoId)
            ->whereNull('consumido_at')
            ->update([
                'consumido_at' => now(),
                'consumido_en' => $consumidoEn,
                'consumido_referencia_id' => $referenciaId,
            ]);
    }
}