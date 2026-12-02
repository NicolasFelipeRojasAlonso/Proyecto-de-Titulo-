<?php

namespace Tests\Feature\Support;

use Tests\Support\M08EscenarioSynth;

trait M08AporteConfirmadoTrait
{
    protected function crearPadronCongeladoYAporteConfirmado(): int
    {
        $padron = $this->postJson('/api/directorio/padrones-aporte', [
            'anio_presupuestario' => M08EscenarioSynth::ANIO_PRESUPUESTARIO,
        ])->assertCreated()->json('data');

        $this->postJson("/api/directorio/padrones-aporte/{$padron['id']}/confirmar", [
            'evidencia_acta_id' => M08EscenarioSynth::EVIDENCIA_PADRON,
        ], ['Idempotency-Key' => 'm08-padron-trait'])->assertOk();

        $aporte = $this->postJson('/api/directorio/aportes-municipales', [
            'padron_id' => $padron['id'],
            'mes_referencia_utm' => '2027-08',
            'valor_utm' => '70000',
        ])->assertCreated()->json('data');

        $this->postJson("/api/directorio/aportes-municipales/{$aporte['id']}/confirmar", [
            'evidencia_acta_id' => M08EscenarioSynth::EVIDENCIA_PADRON,
            'version' => $aporte['version'],
        ], ['Idempotency-Key' => 'm08-aporte-trait'])->assertOk();

        return (int) $aporte['id'];
    }
}