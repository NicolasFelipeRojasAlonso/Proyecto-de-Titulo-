<?php

namespace Tests\Feature;

use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\User;
use App\Services\M03\ConsultaVigenciaCargaFamiliarService;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M03RectificacionRunDirectorioTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Socio $socioA;

    private Socio $socioB;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('bienestar.m03.pv06_rectificacion_run_sintetica', true);
        Config::set('bienestar.m03.pv02_run_cruce_sintetico', true);
        Config::set('bienestar.m03.pv01_vigencia_sintetica', true);
        Config::set('bienestar.m03.pv02_politica_run_validada', false);
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        $this->socioA = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->firstOrFail();
        $this->socioB = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'nuevo.socio@ejemplo.cl'))->firstOrFail();
    }

    private function body(int $rev, string $runNuevo): array
    {
        return [
            'revision_carga_esperada' => $rev,
            'run_nuevo' => $runNuevo,
            'confirmacion_misma_persona' => true,
            'causal' => 'Corrección administrativa con respaldo documental.',
            'evidencia_privada' => ['referencia' => 'EV-PRIV-VIG06'],
        ];
    }

    #[Test]
    public function vig06_rectifica_run_conserva_carga_id_e_historial(): void
    {
        Sanctum::actingAs($this->admin);
        $carga = CargaFamiliar::query()->create([
            'socio_id' => $this->socioA->id,
            'nombre' => 'Rectificar Target',
            'run' => '18.765.432-7',
            'run_normalizado' => '187654327',
            'estado' => 'vigente',
            'revision_identidad' => 1,
            'es_canonica' => true,
        ]);
        DB::table('carga_familiar_vigencias')->insert([
            'carga_id' => $carga->id,
            'desde' => '2024-01-01',
            'hasta_exclusivo' => null,
            'fuente' => 'M03_SYNTH',
            'estado_evidencia' => 'certificado',
            'resolucion_ref' => 'PRE',
            'identidad_version_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $beneficioId = DB::table('beneficios_solicitudes')->insertGetId([
            'folio' => 'BEN-VIG06',
            'socio_id' => $this->socioA->id,
            'carga_id' => $carga->id,
            'beneficio_codigo' => 'FALLECIMIENTO_FAMILIAR',
            'estado' => 'BORRADOR',
            'revision' => 1,
            'fecha_evento' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $res = $this->postJson(
            "/api/directorio/socios/{$this->socioA->id}/cargas/{$carga->id}/rectificar-run",
            $this->body(1, '16.012.345-1'),
            ['Idempotency-Key' => 'vig06-rect-1'],
        )->assertOk()->json('data');

        $this->assertSame((int) $carga->id, $res['carga_id']);
        $this->assertSame(2, $res['revision_identidad']);
        $this->assertSame('160123451', $res['run_normalizado']);
        $this->assertSame(1, DB::table('beneficios_solicitudes')->where('id', $beneficioId)->value('carga_id'));
        $this->assertSame(1, DB::table('carga_identidades')->where('carga_id', $carga->id)->where('version', 1)->count());
        $hist = $this->getJson("/api/directorio/socios/{$this->socioA->id}/cargas/{$carga->id}/historial-vigencia")->json('data');
        $this->assertSame('187654327', $hist['identidades'][0]['run_normalizado']);
        $vig = app(ConsultaVigenciaCargaFamiliarService::class)->vigenciaEnFecha($carga->fresh(), '2025-06-01');
        $this->assertTrue($vig['acreditada']);
        $this->assertSame(1, $vig['identidad_version_id']);
    }

    #[Test]
    public function vig06_revision_obsoleta_409(): void
    {
        Sanctum::actingAs($this->admin);
        $carga = CargaFamiliar::query()->create([
            'socio_id' => $this->socioA->id,
            'nombre' => 'Obsoleta',
            'run' => '18.765.432-7',
            'estado' => 'vigente',
            'revision_identidad' => 3,
        ]);
        $this->postJson(
            "/api/directorio/socios/{$this->socioA->id}/cargas/{$carga->id}/rectificar-run",
            $this->body(1, '16.012.345-1'),
            ['Idempotency-Key' => 'vig06-obs'],
        )->assertStatus(409)->assertJsonPath('code', 'VERSION_OBSOLETA');
    }

    #[Test]
    public function vig06_sin_evidencia_422(): void
    {
        Sanctum::actingAs($this->admin);
        $carga = CargaFamiliar::query()->create([
            'socio_id' => $this->socioA->id,
            'nombre' => 'Sin evidencia',
            'run' => '16.012.345-1',
            'estado' => 'vigente',
            'revision_identidad' => 1,
        ]);
        $payload = $this->body(1, '16.012.345-0');
        $payload['evidencia_privada'] = ['referencia' => ''];
        $this->postJson(
            "/api/directorio/socios/{$this->socioA->id}/cargas/{$carga->id}/rectificar-run",
            $payload,
            ['Idempotency-Key' => 'vig06-ev'],
        )->assertStatus(422);
    }

    #[Test]
    public function vig06_colision_mismo_socio_deja_revision_sin_borrar_registros(): void
    {
        Sanctum::actingAs($this->admin);
        CargaFamiliar::query()->create([
            'socio_id' => $this->socioB->id,
            'nombre' => 'Ocupante RUN',
            'run' => '15.876.540-3',
            'run_normalizado' => '158765403',
            'estado' => 'vigente',
            'revision_identidad' => 1,
            'es_canonica' => true,
        ]);
        $objetivo = CargaFamiliar::query()->create([
            'socio_id' => $this->socioB->id,
            'nombre' => 'Intento rect',
            'run' => '18.765.432-7',
            'run_normalizado' => '187654327',
            'estado' => 'vigente',
            'revision_identidad' => 1,
            'es_canonica' => true,
        ]);
        $this->postJson(
            "/api/directorio/socios/{$this->socioB->id}/cargas/{$objetivo->id}/rectificar-run",
            $this->body(1, '15.876.540-3'),
            ['Idempotency-Key' => 'vig06-col-socio'],
        )->assertStatus(409)->assertJsonPath('code', 'RUN_COLISION_SOCIO_REVISION');
        $this->assertSame('18.765.432-7', CargaFamiliar::query()->findOrFail($objetivo->id)->run);
        $this->assertSame(1, DB::table('m03_carga_duplicado_revision')->where('carga_id', $objetivo->id)->count());
    }

    #[Test]
    public function vig06_cruce_otro_socio_sin_revelar_ficha(): void
    {
        Sanctum::actingAs($this->admin);
        CargaFamiliar::query()->create([
            'socio_id' => $this->socioB->id,
            'nombre' => 'Cruce remoto',
            'run' => '16.012.345-1',
            'run_normalizado' => '160123451',
            'estado' => 'vigente',
            'revision_identidad' => 1,
            'es_canonica' => true,
        ]);
        $carga = CargaFamiliar::query()->create([
            'socio_id' => $this->socioA->id,
            'nombre' => 'Solicitante',
            'run' => '12.345.678-5',
            'estado' => 'vigente',
            'revision_identidad' => 1,
            'es_canonica' => true,
        ]);
        $res = $this->postJson(
            "/api/directorio/socios/{$this->socioA->id}/cargas/{$carga->id}/rectificar-run",
            $this->body(1, '16.012.345-1'),
            ['Idempotency-Key' => 'vig06-cruce'],
        )->assertStatus(202)->json('data');
        $this->assertSame('REVISION_AUTORIZADA', $res['codigo']);
        $this->assertStringNotContainsString('Cruce remoto', json_encode($res));
    }
}