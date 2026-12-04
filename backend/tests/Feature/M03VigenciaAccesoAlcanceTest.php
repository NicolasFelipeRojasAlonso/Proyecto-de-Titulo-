<?php

namespace Tests\Feature;

use App\Models\CargaFamiliar;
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

/** VIG-09 · alcance socio/carga y exportaciones directorio. */
class M03VigenciaAccesoAlcanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $politicaId;

    private Socio $elena;

    private Socio $otro;

    private int $cargaElena;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('bienestar.m03.pv01_vigencia_sintetica', true);
        Config::set('bienestar.m03.pv06_rectificacion_run_sintetica', true);
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $this->politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($this->politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        $elenaUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->elena = Socio::query()->where('user_id', $elenaUser->id)->firstOrFail();
        $this->otro = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'nuevo.socio@ejemplo.cl'))->firstOrFail();
        $this->cargaElena = (int) CargaFamiliar::query()->create([
            'socio_id' => $this->elena->id,
            'nombre' => 'VIG-09 Alcance',
            'run' => '17.777.777-7',
            'estado' => 'vigente',
            'revision_identidad' => 1,
        ])->id;
        DB::table('carga_familiar_vigencias')->insert([
            'carga_id' => $this->cargaElena,
            'desde' => '2020-01-01',
            'hasta_exclusivo' => null,
            'fuente' => 'M03_SYNTH',
            'resolucion_ref' => 'VIG09',
            'identidad_version_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    #[Test]
    public function vig09_carga_ajena_en_ficha_inaccesible_en_rutas_directorio(): void
    {
        Sanctum::actingAs($this->admin);
        $fecha = now()->toDateString();

        $this->getJson("/api/directorio/socios/{$this->otro->id}/cargas/{$this->cargaElena}/vigencia?fecha={$fecha}")
            ->assertNotFound();
        $this->getJson("/api/directorio/socios/{$this->otro->id}/cargas/{$this->cargaElena}/historial-vigencia")
            ->assertNotFound();
        $this->postJson("/api/directorio/socios/{$this->otro->id}/cargas/{$this->cargaElena}/baja", [
            'revision_carga_esperada' => 1,
            'fecha_efectiva' => $fecha,
            'causal' => 'Intento ajeno VIG-09',
            'evidencia_privada' => ['referencia' => 'DOC-X-09'],
        ], ['Idempotency-Key' => 'vig09-baja-ajena'])->assertNotFound();
        $this->postJson("/api/directorio/socios/{$this->otro->id}/cargas/{$this->cargaElena}/rectificar-run", [
            'revision_carga_esperada' => 1,
            'run_nuevo' => '15.876.540-3',
            'confirmacion_misma_persona' => true,
            'causal' => 'Intento rectificación en ficha ajena',
            'evidencia_privada' => ['referencia' => 'DOC-Y-09'],
        ], ['Idempotency-Key' => 'vig09-run-ajeno'])->assertNotFound();
    }

    #[Test]
    public function vig09_export_cartola_respeta_alcance_socio(): void
    {
        M11EscenarioSynth::vincularRolCupo($this->politicaId, 7, 'FUNCIONAL_REF');
        foreach (['cartola.cartola.consultar', 'reportes.reporte.exportar'] as $codigo) {
            M11EscenarioSynth::concederRolPermiso($this->politicaId, 'FUNCIONAL_REF', $codigo, 'ASIGNADO');
        }
        $referente = M11EscenarioSynth::ocuparCupo(7, 'vig09.export@peralillo.demo', 'FUNCIONAL_REF')['user'];
        DB::table('m10_cartola_asignaciones')->insert([
            'directivo_user_id' => $referente->id,
            'socio_id' => $this->elena->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($referente);
        $revision = $this->getJson("/api/directorio/socios/{$this->elena->id}/cartola/resumen?anio=".now()->year)
            ->assertOk()
            ->json('data.revision_cartola');

        $this->postJson("/api/directorio/socios/{$this->otro->id}/reportes/cartola", [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => now()->year,
            'secciones' => ['salud'],
            'revision_cartola' => $revision,
        ], ['Idempotency-Key' => 'vig09-exp-ajeno'])->assertNotFound();
    }

    #[Test]
    public function vig09_consultor_sin_resolver_no_mutacion(): void
    {
        M11EscenarioSynth::vincularRolCupo($this->politicaId, 7, 'FUNCIONAL_REF');
        M11EscenarioSynth::concederRolPermiso($this->politicaId, 'FUNCIONAL_REF', 'cargas.vigencia.consultar', 'COMITE');
        $consultor = M11EscenarioSynth::ocuparCupo(7, 'm03.consulta@peralillo.demo', 'FUNCIONAL_REF')['user'];
        Sanctum::actingAs($consultor);

        $this->getJson("/api/directorio/socios/{$this->elena->id}/cargas/{$this->cargaElena}/vigencia?fecha=".now()->toDateString())
            ->assertOk();

        $this->postJson("/api/directorio/socios/{$this->elena->id}/cargas/{$this->cargaElena}/baja", [
            'revision_carga_esperada' => 1,
            'fecha_efectiva' => now()->toDateString(),
            'causal' => 'Consultor sin permiso',
            'evidencia_privada' => ['referencia' => 'DOC-Z-09'],
        ], ['Idempotency-Key' => 'vig09-consultor'])->assertForbidden();
    }
}