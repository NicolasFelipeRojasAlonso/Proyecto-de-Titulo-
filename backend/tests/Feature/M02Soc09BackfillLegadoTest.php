<?php

namespace Tests\Feature;

use App\Models\Socio;
use App\Services\M02\M02BackfillSociosLegadoService;
use App\Services\M02\M02InventarioSociosLegadoService;
use App\Services\M08\M02VigenciaHistoricaService;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M02LegadoSynth;
use Tests\TestCase;

class M02Soc09BackfillLegadoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('bienestar.m02.pv09_backfill_socios_sintetico', true);
        $this->seed(M11CatalogoSeeder::class);
        M02LegadoSynth::sembrarLoteCompleto();
    }

    #[Test]
    public function soc09_inventario_cuenta_colisiones_run(): void
    {
        $inv = app(M02InventarioSociosLegadoService::class)->inventariar(M02LegadoSynth::LOTE);
        $this->assertSame(2, $inv['total_staging']);
        $this->assertSame(1, $inv['grupos_run_colision']);
    }

    #[Test]
    public function soc09_dos_pasadas_preservan_ids_fechas_y_habilitacion(): void
    {
        $backfill = app(M02BackfillSociosLegadoService::class);
        $backfill->ejecutar(1, M02LegadoSynth::LOTE);
        $h1 = $backfill->huellaEstado();
        $backfill->ejecutar(2, M02LegadoSynth::LOTE);
        $h2 = $backfill->huellaEstado();

        $this->assertSame($h1['socios'], $h2['socios']);
        $this->assertSame($h1['cargas'], $h2['cargas']);
        $this->assertSame($h1['intervalos'], $h2['intervalos']);

        $legado = collect($h2['socios'])->firstWhere('id', 91001);
        $this->assertNotNull($legado);
        $this->assertSame('INC-LEG-01', $legado['folio_incorporacion_ref']);
        $this->assertSame('2018-09-01', $legado['fecha_habilitacion_beneficios']);
        $this->assertSame('certificada', $legado['cobertura_historica']);

        $this->assertGreaterThanOrEqual(1, DB::table('m02_run_colision_socio_revision')->count());
        $this->assertNull(Socio::query()->find(91002));

        DB::table('socios')->insert([
            'id' => 91003,
            'user_id' => DB::table('users')->insertGetId([
                'email' => 'incompleto.legado@ejemplo.cl',
                'name' => 'Incompleto',
                'password' => bcrypt('x'),
                'rol' => 'socio',
                'created_at' => now(),
                'updated_at' => now(),
            ]),
            'run' => '17.333.444-5',
            'grado' => 'G',
            'calidad_contractual' => 'planta',
            'fecha_ingreso' => '2017-01-01',
            'fecha_habilitacion_beneficios' => '2017-07-01',
            'cobertura_historica' => 'incompleta',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('m02_vigencias_certificadas')->insert([
            'socio_id' => 91003,
            'certificado_historico' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $m08 = app(M02VigenciaHistoricaService::class);
        $incluidos = $m08->sociosIncluidosAlCorte(\Illuminate\Support\Carbon::parse('2026-12-31'));
        $this->assertFalse($m08->evidenciaM02Completa($incluidos));
    }
}