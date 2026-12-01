<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use Database\Seeders\DemoBienestarSeeder;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\TestCase;

/**
 * Siembra CON-09 en SQLite persistente (sin RefreshDatabase) para E2E local.
 */
final class E2eHistorialCon09ApplicationSeeder extends TestCase
{
    use EscenarioCon09Trait;

    private static ?\Illuminate\Foundation\Application $sharedApplication = null;

    public static function useApplication(\Illuminate\Foundation\Application $app): void
    {
        self::$sharedApplication = $app;
    }

    public function createApplication(): \Illuminate\Foundation\Application
    {
        if (self::$sharedApplication !== null) {
            return self::$sharedApplication;
        }

        return parent::createApplication();
    }

    public function __construct(string $name = 'e2e_historial_con09')
    {
        parent::__construct($name);
    }

    public function bootstrapForE2e(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        $this->crearTrioSociosDemo();
    }

    /**
     * @return array{
     *   periodo: string,
     *   version_regularizada: int,
     *   v_reverso: int,
     *   soc_s02: int,
     *   soc_s03: int,
     *   reg_s02_id: int
     * }
     */
    public function sembrarCon09ConReverso(): array
    {
        $ctx = $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorioCon09());

        ComprobantePrivadoFactory::guardar(5600);
        $this->postJson("/api/directorio/aportes/regularizaciones/{$ctx['reg_s02_id']}/revertir", [
            'version_esperada' => $ctx['version_regularizada'],
            'motivo' => 'CON-09 reverso E2E',
            'documento_id' => 5600,
            'fecha_efectiva' => '2026-10-11',
        ], ['Idempotency-Key' => 'e2e-hist-rev'])->assertCreated();

        $vReverso = (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')
            ->json('data.periodo_version_vigente');

        return [
            'periodo' => $ctx['periodo'],
            'version_regularizada' => $ctx['version_regularizada'],
            'v_reverso' => $vReverso,
            'soc_s02' => $ctx['soc_s02'],
            'soc_s03' => $ctx['soc_s03'],
            'reg_s02_id' => $ctx['reg_s02_id'],
        ];
    }
}