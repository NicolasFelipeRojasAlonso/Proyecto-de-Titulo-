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
    public function sembrarPeriodo202608Conciliada(): void
    {
        Sanctum::actingAs($this->directorioCon09());
        $ruta = sys_get_temp_dir().'/'.uniqid('nomina_', true).'.xlsx';
        NominaXlsxFactory::crear($ruta, [NominaXlsxFactory::filaValida('12.345.678-5', 72_000)]);
        $archivo = new UploadedFile(
            $ruta,
            'nomina.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2026-08',
            'perfil_codigo' => 'PERALILLO_RRHH_SYNTH',
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();
        $v = (int) $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'e2e-cu01-08'])->json('data.periodo_version_vigente');

        BaseAporteRespaldoFactory::guardar(9380, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 900_000],
        ], ['criterio_corte' => '2026-08-31']);
        $this->postJson('/api/directorio/aportes/periodos/2026-08/bases', [
            'version_esperada' => $v,
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9380,
        ], ['Idempotency-Key' => 'e2e-base-08'])->assertCreated();
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2026-08')->json('data.periodo_version_vigente');

        ComprobantePrivadoFactory::guardar(5380);
        $this->postJson('/api/directorio/aportes/periodos/2026-08/abonos', [
            'version_esperada' => $v,
            'documento_id' => 5380,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2026-09-01',
            'monto_clp' => 72_000,
            'referencia' => 'ABONO-E2E-08',
        ], ['Idempotency-Key' => 'e2e-abono-08'])->assertCreated();
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2026-08')->json('data.periodo_version_vigente');

        $prev = $this->postJson('/api/directorio/aportes/periodos/2026-08/conciliaciones/previsualizar', [
            'version_esperada' => $v,
        ])->assertOk();
        $this->postJson('/api/directorio/aportes/periodos/2026-08/conciliaciones/confirmar', [
            'version_esperada' => $v,
            'huella' => $prev->json('data.huella'),
        ], ['Idempotency-Key' => 'e2e-conc-08'])->assertCreated();
    }

    /**
     * CON-09 publicado (sin reverso) para cartola M10 E2E.
     *
     * @return array<string, mixed>
     */
    public function sembrarCon09PublicadoParaCartola(): array
    {
        $ctx = $this->periodoCon06Regularizada();

        return array_merge($ctx, [
            'anio' => 2026,
            's02_email' => 'maria.rechazo@ejemplo.cl',
            's02_password' => 'socio123',
            's01_email' => 'elena.vargas@ejemplo.cl',
            's01_password' => 'socio123',
            'monto_s02_clp' => 35_000,
            'monto_s01_clp' => 40_000,
        ]);
    }

    /**
     * CON-09 con reverso (S-02 en revisión) + salud propia para exportación M13 E2E.
     *
     * @return array<string, mixed>
     */
    public function sembrarM13ExportCartolaCon09(): array
    {
        $ctx = $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorioCon09());

        ComprobantePrivadoFactory::guardar(5600);
        $this->postJson("/api/directorio/aportes/regularizaciones/{$ctx['reg_s02_id']}/revertir", [
            'version_esperada' => $ctx['version_regularizada'],
            'motivo' => 'CON-09 export M13 E2E',
            'documento_id' => 5600,
            'fecha_efectiva' => '2026-10-11',
        ], ['Idempotency-Key' => 'e2e-m13-rev'])->assertCreated();

        $maria = \App\Models\User::query()->where('email', 'maria.rechazo@ejemplo.cl')->firstOrFail();
        $directorio = $this->directorioCon09();
        $crear = $this->app->make(\App\Services\Reembolso\CrearSolicitudReembolsoService::class);
        $workflow = $this->app->make(\App\Services\Reembolso\SolicitudWorkflowService::class);
        $solicitud = $crear->ejecutar(
            $maria,
            'medicamentos',
            now()->subDays(5)->toDateString(),
            12_500,
            'fonasa',
            [
                ['tipo_requisito' => 'Receta médica', 'archivo' => UploadedFile::fake()->create('receta.pdf', 40)],
                ['tipo_requisito' => 'Boleta', 'archivo' => UploadedFile::fake()->create('boleta.pdf', 40)],
            ],
        );
        $workflow->aprobar($solicitud, $directorio);
        $workflow->registrarPago(
            $solicitud->fresh(['socio']),
            $directorio,
            'transferencia',
            'M13-E2E',
            now()->subDays(3)->toDateString(),
            12_500,
        );

        return array_merge($ctx, [
            'anio' => 2026,
            'periodo' => $ctx['periodo'],
            's02_email' => 'maria.rechazo@ejemplo.cl',
            's02_password' => 'socio123',
            's01_email' => 'elena.vargas@ejemplo.cl',
            'monto_s02_ultimo_publicado_clp' => 35_000,
            'monto_s01_clp' => 40_000,
            'salud_monto_clp' => 12_500,
        ]);
    }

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