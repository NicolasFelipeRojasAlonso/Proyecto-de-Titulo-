<?php

namespace Tests\Feature;

use App\Models\CargaFamiliar;
use App\Models\M12BitacoraEvento;
use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M03VigenciaDirectorioTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Socio $socio;

    private int $cargaId;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('bienestar.m03.pv01_vigencia_sintetica', true);
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];

        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->socio = Socio::query()->where('user_id', $socioUser->id)->firstOrFail();
        $this->cargaId = (int) CargaFamiliar::query()->create([
            'socio_id' => $this->socio->id,
            'nombre' => 'Vigencia E2E',
            'run' => '18.888.888-8',
            'estado' => 'vigente',
            'revision_identidad' => 1,
        ])->id;
        DB::table('carga_familiar_vigencias')->insert([
            'carga_id' => $this->cargaId,
            'desde' => '2020-01-01',
            'hasta_exclusivo' => null,
            'fuente' => 'M03_SYNTH',
            'resolucion_ref' => 'SETUP',
            'identidad_version_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function consultar(string $fecha): array
    {
        Sanctum::actingAs($this->admin);

        return $this->getJson("/api/directorio/socios/{$this->socio->id}/cargas/{$this->cargaId}/vigencia?fecha={$fecha}")
            ->assertOk()
            ->json('data');
    }

    #[Test]
    public function baja_y_reactivacion_intervalos_vig_02_vig_03(): void
    {
        Sanctum::actingAs($this->admin);
        $this->assertTrue($this->consultar('2026-09-30')['acreditada']);

        $this->postJson("/api/directorio/socios/{$this->socio->id}/cargas/{$this->cargaId}/baja", [
            'revision_carga_esperada' => 1,
            'fecha_efectiva' => '2026-10-01',
            'causal' => 'Baja administrativa sintética VIG-02',
            'evidencia_privada' => ['referencia' => 'DOC-PRIV-001'],
        ], ['Idempotency-Key' => 'm03-baja-1'])->assertOk();

        $this->assertFalse($this->consultar('2026-10-01')['acreditada']);
        $this->assertFalse($this->consultar('2026-11-09')['acreditada']);

        $carga = CargaFamiliar::query()->findOrFail($this->cargaId);
        $this->assertSame(2, (int) $carga->revision_identidad);
        $this->assertSame('baja', $carga->estado);

        $this->postJson("/api/directorio/socios/{$this->socio->id}/cargas/{$this->cargaId}/reactivacion", [
            'revision_carga_esperada' => 2,
            'fecha_efectiva' => '2026-11-10',
            'causal' => 'Reactivación administrativa VIG-03',
            'evidencia_privada' => ['referencia' => 'DOC-PRIV-002'],
        ], ['Idempotency-Key' => 'm03-reac-1'])->assertOk();

        $this->assertTrue($this->consultar('2026-11-10')['acreditada']);
        $this->assertSame(2, DB::table('carga_familiar_vigencias')->where('carga_id', $this->cargaId)->count());
        $this->assertTrue(M12BitacoraEvento::query()->where('accion', 'CARGA_BAJA_CONFIRMADA')->exists());
    }

    #[Test]
    public function rechazo_cambio_conserva_vigencia_vig_07(): void
    {
        Sanctum::actingAs($this->admin);
        $pendienteId = DB::table('carga_familiar_resoluciones')->insertGetId([
            'carga_id' => $this->cargaId,
            'socio_id' => $this->socio->id,
            'tipo' => 'CAMBIO_PROPUESTO',
            'estado' => 'PENDIENTE',
            'fecha_efectiva' => '2026-12-20',
            'causal' => 'Cambio propuesto sin confirmar',
            'evidencia_privada' => null,
            'revision_carga' => 1,
            'resolucion_ref' => hash('sha256', 'M03|PENDIENTE|TEST'),
            'actor_id' => $this->admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->postJson("/api/directorio/socios/{$this->socio->id}/cargas/{$this->cargaId}/rechazar-cambio", [
            'revision_carga_esperada' => 1,
            'causal' => 'Propuesta rechazada sin aplicar cambio',
            'resolucion_pendiente_id' => $pendienteId,
        ])->assertOk();
        $this->assertSame('RECHAZADA', DB::table('carga_familiar_resoluciones')->where('id', $pendienteId)->value('estado'));

        $this->assertSame(1, (int) CargaFamiliar::query()->find($this->cargaId)->revision_identidad);
        $this->assertTrue($this->consultar('2026-09-30')['acreditada']);

        $this->postJson("/api/directorio/socios/{$this->socio->id}/cargas/{$this->cargaId}/baja", [
            'revision_carga_esperada' => 1,
            'fecha_efectiva' => '2019-01-01',
            'causal' => 'Fecha inválida de prueba',
            'evidencia_privada' => ['referencia' => 'DOC-X'],
        ], ['Idempotency-Key' => 'm03-baja-bad'])->assertStatus(422);
        $this->assertTrue($this->consultar('2026-09-30')['acreditada']);
    }

    #[Test]
    public function historial_autorizado_sin_evidencia_privada(): void
    {
        Sanctum::actingAs($this->admin);
        $res = $this->getJson("/api/directorio/socios/{$this->socio->id}/cargas/{$this->cargaId}/historial-vigencia")
            ->assertOk()
            ->json('data');
        $this->assertSame($this->cargaId, $res['carga_id']);
        $this->assertNotEmpty($res['intervalos']);
        foreach ($res['resoluciones'] ?? [] as $row) {
            $this->assertArrayNotHasKey('evidencia_privada', $row);
        }
    }

    #[Test]
    public function consulta_carga_en_ficha_ajena_404(): void
    {
        Sanctum::actingAs($this->admin);
        $otro = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'nuevo.socio@ejemplo.cl'))->firstOrFail();
        $this->getJson("/api/directorio/socios/{$otro->id}/cargas/{$this->cargaId}/vigencia?fecha=2026-09-30")
            ->assertNotFound();
    }
}