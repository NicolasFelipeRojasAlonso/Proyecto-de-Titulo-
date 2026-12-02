<?php

namespace Tests\Feature;

use App\Enums\RolUsuario;
use App\Models\M12BitacoraEvento;
use App\Models\User;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M08EscenarioSynth;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M08PadronAporteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $socio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(M11CatalogoSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        M08EscenarioSynth::evidenciasM08();
        M08EscenarioSynth::padronCincuentaCuatroCompleto();
        $this->socio = User::query()->create([
            'email' => 'socio.solo.m08@ejemplo.cl',
            'name' => 'Socio M08',
            'password' => bcrypt('x'),
            'rol' => RolUsuario::Socio,
        ]);
        Sanctum::actingAs($this->admin);
    }

    #[Test]
    public function cp05_excluye_ingreso_posterior_al_corte(): void
    {
        M08EscenarioSynth::socioIngresoPostCorte();
        $gen = $this->postJson('/api/directorio/padrones-aporte', [
            'anio_presupuestario' => M08EscenarioSynth::ANIO_PRESUPUESTARIO,
        ])->assertCreated()->json('data');
        $this->assertSame(M08EscenarioSynth::CANTIDAD_PADRON_DEMO, $gen['cantidad_socios']);
        $postId = (int) DB::table('socios')
            ->join('users', 'users.id', '=', 'socios.user_id')
            ->where('users.email', 'm08.post_corte@ejemplo.cl')
            ->value('socios.id');
        $ids = collect($gen['miembros'])->pluck('socio_id');
        $this->assertFalse($ids->contains($postId));
    }

    #[Test]
    public function cp06_incluye_retirado_despues_del_corte(): void
    {
        M08EscenarioSynth::socioRetiradoDespuesCorte();
        $gen = $this->postJson('/api/directorio/padrones-aporte', [
            'anio_presupuestario' => M08EscenarioSynth::ANIO_PRESUPUESTARIO,
        ])->assertCreated()->json('data');
        $this->assertSame(M08EscenarioSynth::CANTIDAD_PADRON_DEMO + 1, $gen['cantidad_socios']);
        $retId = (int) DB::table('socios')
            ->join('users', 'users.id', '=', 'socios.user_id')
            ->where('users.email', 'm08.retirado_post@ejemplo.cl')
            ->value('socios.id');
        $ids = collect($gen['miembros'])->pluck('socio_id');
        $this->assertTrue($ids->contains($retId));
    }

    #[Test]
    public function cp07_miembros_unicos_en_padron(): void
    {
        $this->postJson('/api/directorio/padrones-aporte', [
            'anio_presupuestario' => M08EscenarioSynth::ANIO_PRESUPUESTARIO,
        ])->assertCreated();
        $padronId = (int) DB::table('padrones_aporte')->value('id');
        $this->assertSame(
            (int) DB::table('padron_aporte_socios')->where('padron_id', $padronId)->count(),
            (int) DB::table('padron_aporte_socios')->where('padron_id', $padronId)->distinct('socio_id')->count('socio_id'),
        );
    }

    #[Test]
    public function cp08_no_regenera_padron_congelado(): void
    {
        $padron = $this->postJson('/api/directorio/padrones-aporte', [
            'anio_presupuestario' => M08EscenarioSynth::ANIO_PRESUPUESTARIO,
        ])->assertCreated()->json('data');
        $this->postJson("/api/directorio/padrones-aporte/{$padron['id']}/confirmar", [
            'evidencia_acta_id' => M08EscenarioSynth::EVIDENCIA_PADRON,
        ], ['Idempotency-Key' => 'padron-m08-1'])->assertOk();

        $this->postJson('/api/directorio/padrones-aporte', [
            'anio_presupuestario' => M08EscenarioSynth::ANIO_PRESUPUESTARIO,
        ])->assertStatus(409)->assertJsonPath('code', 'PADRON_CONGELADO');
    }

    #[Test]
    public function cp09_requiere_autenticacion(): void
    {
        \Illuminate\Support\Facades\Auth::guard('sanctum')->forgetUser();
        $this->getJson('/api/directorio/padrones-aporte/2027')->assertUnauthorized();
    }

    #[Test]
    public function cp10_socio_no_puede_confirmar_padron(): void
    {
        $padron = $this->postJson('/api/directorio/padrones-aporte', [
            'anio_presupuestario' => M08EscenarioSynth::ANIO_PRESUPUESTARIO,
        ])->assertCreated()->json('data');
        Sanctum::actingAs($this->socio);
        $this->postJson("/api/directorio/padrones-aporte/{$padron['id']}/confirmar", [
            'evidencia_acta_id' => M08EscenarioSynth::EVIDENCIA_PADRON,
        ], ['Idempotency-Key' => 'x'])->assertForbidden();
    }

    #[Test]
    public function confirmar_exige_fuente_demostracion_si_m02_incompleto(): void
    {
        M08EscenarioSynth::socioSinEvidenciaM02();
        $gen = $this->postJson('/api/directorio/padrones-aporte', [
            'anio_presupuestario' => M08EscenarioSynth::ANIO_PRESUPUESTARIO,
        ])->assertCreated()->json('data');
        $this->assertTrue($gen['requiere_fuente_demostracion']);
        $this->postJson("/api/directorio/padrones-aporte/{$gen['id']}/confirmar", [
            'evidencia_acta_id' => M08EscenarioSynth::EVIDENCIA_PADRON,
        ], ['Idempotency-Key' => 'sin-fuente'])->assertStatus(422);

        $this->postJson("/api/directorio/padrones-aporte/{$gen['id']}/confirmar", [
            'evidencia_acta_id' => M08EscenarioSynth::EVIDENCIA_PADRON,
            'fuente_certificada_demostracion_id' => M08EscenarioSynth::EVIDENCIA_FUENTE_DEMOSTRACION,
        ], ['Idempotency-Key' => 'con-fuente'])->assertOk()
            ->assertJsonPath('data.estado', 'CONGELADO');
        $this->assertTrue(M12BitacoraEvento::query()->where('accion', 'PADRON_CONFIRMADO')->exists());
    }

    #[Test]
    public function get_por_anio_expone_corte_y_conteo(): void
    {
        $this->postJson('/api/directorio/padrones-aporte', [
            'anio_presupuestario' => M08EscenarioSynth::ANIO_PRESUPUESTARIO,
        ])->assertCreated();
        $this->getJson('/api/directorio/padrones-aporte/'.M08EscenarioSynth::ANIO_PRESUPUESTARIO)
            ->assertOk()
            ->assertJsonPath('data.fecha_corte', M08EscenarioSynth::FECHA_CORTE)
            ->assertJsonPath('data.cantidad_socios', M08EscenarioSynth::CANTIDAD_PADRON_DEMO);
    }
}