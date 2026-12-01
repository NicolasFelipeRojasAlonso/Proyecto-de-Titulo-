<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BaseAporteRespaldoFactory;
use Tests\Support\NominaXlsxFactory;
use Tests\TestCase;

/**
 * Período 2026-10: nómina confirmada, sin base (CU-04 E2E desde UI).
 */
final class E2eBasePeriodoApplicationSeeder extends TestCase
{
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

    public function __construct(string $name = 'e2e_base_periodo')
    {
        parent::__construct($name);
    }

    public function bootstrapForE2e(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        $this->asegurarSocioConRun('12.345.678-5', 'elena.vargas@ejemplo.cl');
    }

    private function asegurarSocioConRun(string $run, string $email): void
    {
        $user = \App\Models\User::query()->where('email', $email)->firstOrFail();
        \App\Models\Socio::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'run' => $run,
                'fecha_ingreso' => now()->subYear()->toDateString(),
                'unidad' => 'Administración Municipal',
                'prevision' => 'fonasa',
            ],
        );
    }

    /**
     * @return array{periodo: string, version_inicial: int, documento_incompleto: int, documento_verificable: int}
     */
    public function sembrarSinBase202610(): array
    {
        Sanctum::actingAs(
            \App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail(),
        );
        $periodo = '2026-10';

        $ruta = sys_get_temp_dir().'/'.uniqid('nomina_', true).'.xlsx';
        NominaXlsxFactory::crear($ruta, [
            NominaXlsxFactory::filaValida('12.345.678-5', 15_000),
        ]);
        $archivo = new UploadedFile(
            $ruta,
            'nomina.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => $periodo,
            'perfil_codigo' => 'PERALILLO_RRHH_SYNTH',
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();
        $v = (int) $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'e2e-base-conf-nom'])->json('data.periodo_version_vigente');

        BaseAporteRespaldoFactory::guardar(9100, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO'],
        ], ['criterio_corte' => '2026-10-31']);
        BaseAporteRespaldoFactory::guardar(9200, [
            [
                'run' => '12.345.678-5',
                'condicion' => 'OBLIGADO',
                'sueldo_base_clp' => 375_000,
                'vigencia_ref' => 'VIG-E2E',
                'autorizacion_ref' => 'AUT-E2E',
            ],
        ], ['criterio_corte' => '2026-10-31']);

        return [
            'periodo' => $periodo,
            'version_inicial' => $v,
            'documento_incompleto' => 9100,
            'documento_verificable' => 9200,
        ];
    }
}