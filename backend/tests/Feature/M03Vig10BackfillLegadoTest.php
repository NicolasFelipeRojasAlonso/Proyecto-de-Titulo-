<?php

namespace Tests\Feature;

use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\User;
use App\Services\M03\ConsultaVigenciaCargaFamiliarService;
use App\Services\M03\M03BackfillCargasLegadoService;
use App\Services\M03\M03InventarioLegadoCargasService;
use Carbon\Carbon;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M03LegadoSynth;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M03Vig10BackfillLegadoTest extends TestCase
{
    use RefreshDatabase;

  private Socio $socio;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('bienestar.m03.pv10_backfill_sintetico', true);
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        M11EscenarioSynth::activarPoliticaVigente();
        $this->socio = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->firstOrFail();
    }

    #[Test]
    public function inventario_solo_lectura_cuenta_categorias(): void
    {
        M03LegadoSynth::sembrarDuplicadosLegado($this->socio);
        $inv = app(M03InventarioLegadoCargasService::class)->inventariar();
        $this->assertGreaterThanOrEqual(6, $inv['total_cargas']);
        $this->assertGreaterThanOrEqual(2, $inv['grupos_run_equivalente']);
        $this->assertGreaterThanOrEqual(1, $inv['con_evidencia_legado']);
        $this->assertGreaterThanOrEqual(1, $inv['solo_estado_legado']);
        $this->assertGreaterThanOrEqual(1, $inv['ambiguos_previstos']);
    }

    #[Test]
    public function vig10_dos_pasadas_preservan_ids_y_estado(): void
    {
        $ids = M03LegadoSynth::sembrarDuplicadosLegado($this->socio);
        DB::table('beneficios_solicitudes')->insert([
            'folio' => 'BEN-LEG-REF',
            'socio_id' => $this->socio->id,
            'carga_id' => $ids['carga_con_beneficio_id'],
            'beneficio_codigo' => 'FALLECIMIENTO_FAMILIAR',
            'estado' => 'BORRADOR',
            'revision' => 1,
            'fecha_evento' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $backfill = app(M03BackfillCargasLegadoService::class);
        $r1 = $backfill->ejecutar(1);
        $h1 = $backfill->huellaEstado();
        $r2 = $backfill->ejecutar(2);
        $h2 = $backfill->huellaEstado();

        $this->assertSame($h1['cargas'], $h2['cargas']);
        $this->assertSame($h1['vigencias'], $h2['vigencias']);
        $this->assertSame($h1['revision'], $h2['revision']);
        $this->assertSame($h1['beneficios_carga_id'], $h2['beneficios_carga_id']);

        $canonDup = collect($h2['cargas'])->firstWhere('run_normalizado', '160123451');
        $this->assertNotNull($canonDup);
        $this->assertTrue((bool) $canonDup['es_canonica']);
        $sombras = collect($h2['cargas'])->where('carga_canonica_id', $canonDup['id']);
        $this->assertGreaterThanOrEqual(1, $sombras->count());

        $revision = collect($h2['revision'])->where('estado', 'REVISION_PENDIENTE');
        $this->assertGreaterThanOrEqual(2, $revision->count());

        $consulta = app(ConsultaVigenciaCargaFamiliarService::class);
        $cargaCert = CargaFamiliar::query()->findOrFail($ids['carga_certificada_id']);
        $vig = $consulta->vigenciaEnFecha($cargaCert, '2025-06-01');
        $this->assertTrue($vig['acreditada']);
        $this->assertSame('M03_BACKFILL_LEGADO', $vig['fuente']);

        $cargaIncompleta = CargaFamiliar::query()->findOrFail($ids['carga_solo_estado_id']);
        $this->assertSame('incompleta', $cargaIncompleta->fresh()->cobertura_historica);
        $this->assertFalse($consulta->vigenciaEnFecha($cargaIncompleta, '2025-01-01')['acreditada']);

        $this->assertGreaterThan(0, $r1['conteos']['intervalos_certificados']);
    }

    #[Test]
    public function m02_nueva_carga_no_duplica_canonica(): void
    {
        M03LegadoSynth::sembrarDuplicadosLegado($this->socio);
        app(M03BackfillCargasLegadoService::class)->ejecutar(1);

        $antes = CargaFamiliar::query()->where('socio_id', $this->socio->id)->where('es_canonica', true)->count();
        CargaFamiliar::query()->create([
            'socio_id' => $this->socio->id,
            'nombre' => 'Alta M02 posterior',
            'run' => '20.000.001-3',
            'estado' => 'vigente',
            'revision_identidad' => 1,
            'es_canonica' => true,
            'run_normalizado' => '200000013',
            'cobertura_historica' => 'completa',
        ]);
        $despues = CargaFamiliar::query()->where('socio_id', $this->socio->id)->where('es_canonica', true)->count();
        $this->assertSame($antes + 1, $despues);
        $this->assertSame(1, CargaFamiliar::query()->where('socio_id', $this->socio->id)->where('run_normalizado', '200000013')->count());
    }

    #[Test]
    public function m05_ben06_consulta_vigencia_post_backfill(): void
    {
        Carbon::setTestNow('2026-06-15');
        $ids = M03LegadoSynth::sembrarDuplicadosLegado($this->socio);
        app(M03BackfillCargasLegadoService::class)->ejecutar(1);
        DB::table('carga_familiar_vigencias')->insert([
            'carga_id' => $ids['carga_con_beneficio_id'],
            'desde' => '2020-01-01',
            'hasta_exclusivo' => null,
            'fuente' => 'M03_SYNTH',
            'estado_evidencia' => 'certificado',
            'resolucion_ref' => 'BEN06',
            'identidad_version_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $carga = CargaFamiliar::query()->findOrFail($ids['carga_con_beneficio_id']);
        $vig = app(ConsultaVigenciaCargaFamiliarService::class)->vigenciaEnFecha($carga, '2026-05-01');
        $this->assertTrue($vig['acreditada']);
        Carbon::setTestNow();
    }
}