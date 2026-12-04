<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Models\ImportacionDescuento;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\Support\NominaXlsxFactory;
use Tests\TestCase;

/**
 * SQLite persistente: período 2026-09 regularizado + sustitución IMP-09 para E2E descarga histórica.
 */
class E2eHistorialDescargaApplicationSeeder extends TestCase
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

    public function __construct(string $name = 'e2e_historial_descarga')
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
     *   importacion_original_id: int,
     *   importacion_vigente_id: int,
     *   sha256_original: string,
     *   sha256_vigente: string
     * }
     */
    public function sembrarSustitucionConHistorial(): array
    {
        $ctx = $this->periodoCon06Regularizada();
        $id1 = (int) $ctx['importacion_id'];
        $sha1 = (string) ImportacionDescuento::query()->findOrFail($id1)->sha256_archivo;

        Sanctum::actingAs($this->usuarioSemillaAportes());
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.periodo_version_vigente');

        $ruta = sys_get_temp_dir().'/'.uniqid('nomina_', true).'.xlsx';
        NominaXlsxFactory::crear($ruta, [
            NominaXlsxFactory::filaValida('12.345.678-5', 41_000),
            NominaXlsxFactory::filaValida('15.678.901-1', 39_000),
        ]);
        $archivo = new UploadedFile(
            $ruta,
            'nomina-sustituta.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
        $id2 = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2026-09',
            'perfil_codigo' => 'PERALILLO_RRHH_SYNTH',
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/directorio/aportes/importaciones/{$id2}/validar")->assertOk();
        $this->postJson("/api/directorio/aportes/importaciones/{$id2}/confirmar", [
            'version_esperada' => $v,
            'reemplaza_importacion_id' => $id1,
            'motivo' => 'Sustitución E2E descarga',
        ], ['Idempotency-Key' => 'e2e-desc-sust'])->assertOk();

        $sha2 = (string) ImportacionDescuento::query()->findOrFail($id2)->sha256_archivo;

        return [
            'periodo' => '2026-09',
            'version_regularizada' => $ctx['version_regularizada'],
            'importacion_original_id' => $id1,
            'importacion_vigente_id' => $id2,
            'sha256_original' => $sha1,
            'sha256_vigente' => $sha2,
        ];
    }
}