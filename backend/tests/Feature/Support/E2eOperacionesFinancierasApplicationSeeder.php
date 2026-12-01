<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BaseAporteRespaldoFactory;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\NominaXlsxFactory;
use Tests\TestCase;

/**
 * Período 2026-09: nómina confirmada y base registrada, sin abono (CU-05+ E2E).
 */
final class E2eOperacionesFinancierasApplicationSeeder extends TestCase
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

    public function __construct(string $name = 'e2e_operaciones_financieras')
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
     * @return array{periodo: string, soc_s02: int, soc_s03: int, version_inicial: int}
     */
    public function sembrarPreAbono202609(): array
    {
        Sanctum::actingAs($this->directorioCon09());
        $periodo = '2026-09';

        $ruta = sys_get_temp_dir().'/'.uniqid('nomina_', true).'.xlsx';
        NominaXlsxFactory::crear($ruta, [
            NominaXlsxFactory::filaValida('12.345.678-5', 40_000),
            NominaXlsxFactory::filaValida('15.678.901-1', 35_000),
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
        ], ['Idempotency-Key' => 'e2e-ops-conf'])->json('data.periodo_version_vigente');

        BaseAporteRespaldoFactory::guardar(9400, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 1_000_000],
            ['run' => '15.678.901-1', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 900_000],
            ['run' => '18.765.432-7', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 800_000],
        ], ['criterio_corte' => '2026-09-30']);
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/bases", [
            'version_esperada' => $v,
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9400,
        ], ['Idempotency-Key' => 'e2e-ops-base'])->assertCreated();

        foreach ([5400, 5410, 5420, 5600] as $docId) {
            ComprobantePrivadoFactory::guardar($docId);
        }

        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');

        return [
            'periodo' => $periodo,
            'soc_s02' => $this->sociosPorRun['15.678.901-1'],
            'soc_s03' => $this->sociosPorRun['18.765.432-7'],
            'version_inicial' => $v,
        ];
    }
}