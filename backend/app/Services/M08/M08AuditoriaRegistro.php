<?php

namespace App\Services\M08;

use App\Services\M12\M12BitacoraEscritor;

final class M08AuditoriaRegistro
{
    public function __construct(
        private readonly M12BitacoraEscritor $m12,
    ) {}

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function padronGenerado(int $actorId, int $padronId, array $cambio, string $operacionId): void
    {
        $this->m12->agregarDesdeM08(
            'PADRON_GENERADO',
            $actorId,
            $cambio,
            'padron_aporte',
            (string) $padronId,
            $operacionId,
        );
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function padronConfirmado(int $actorId, int $padronId, array $cambio, string $operacionId): void
    {
        $this->m12->agregarDesdeM08(
            'PADRON_CONFIRMADO',
            $actorId,
            $cambio,
            'padron_aporte',
            (string) $padronId,
            $operacionId,
        );
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function aporteCalculado(int $actorId, int $calculoId, array $cambio, string $operacionId): void
    {
        $this->m12->agregarDesdeM08(
            'APORTE_CALCULADO',
            $actorId,
            $cambio,
            'aporte_municipal_calculo',
            (string) $calculoId,
            $operacionId,
        );
    }

    /** @param  array<string, mixed>  $cambio */
    public function aporteGuardado(int $actorId, int $aporteId, array $cambio, string $operacionId): void
    {
        $this->m12->agregarDesdeM08('APORTE_GUARDADO', $actorId, $cambio, 'aporte_municipal', (string) $aporteId, $operacionId);
    }

    /** @param  array<string, mixed>  $cambio */
    public function aporteConfirmado(int $actorId, int $aporteId, array $cambio, string $operacionId): void
    {
        $this->m12->agregarDesdeM08('APORTE_CONFIRMADO', $actorId, $cambio, 'aporte_municipal', (string) $aporteId, $operacionId);
    }

    /** @param  array<string, mixed>  $cambio */
    public function transferenciaRegistrada(int $actorId, int $transferenciaId, array $cambio, string $operacionId): void
    {
        $this->m12->agregarDesdeM08(
            'TRANSFERENCIA_REGISTRADA',
            $actorId,
            $cambio,
            'aporte_municipal_transferencia',
            (string) $transferenciaId,
            $operacionId,
        );
    }
}