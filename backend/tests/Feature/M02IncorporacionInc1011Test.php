<?php

namespace Tests\Feature;

use App\Enums\EstadoIncorporacion;
use App\Models\CargaFamiliar;
use App\Models\M12BitacoraEvento;
use App\Models\Socio;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use App\Services\M12\M12BitacoraEscritor;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M02IncorporacionInc1011Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        $this->adminB = M11EscenarioSynth::ocuparCupo(2, 'directorio2@peralillo.demo', 'ADMIN_COMITE')['user'];
    }

    private function postulante(): User
    {
        return User::query()->where('email', 'pedro.postulante@ejemplo.cl')->firstOrFail();
    }

    private function folioPendiente(): string
    {
        Sanctum::actingAs($this->postulante());

        return $this->postJson('/api/socio/incorporacion', [
            'nombre' => 'Pedro Lagos Muñoz',
            'run' => '12.345.678-5',
            'grado' => 'Administrativo grado 12',
            'calidad_contractual' => 'planta',
            'acepta_descuento_4' => true,
            'cargas' => [['nombre' => 'Ana Demo', 'run' => '18.765.432-7']],
        ], ['Idempotency-Key' => 'inc10-11-base'])->json('data.id');
    }

    #[Test]
    public function inc10_segunda_resolucion_conflicto_y_una_sola_aprobacion(): void
    {
        $folio = $this->folioPendiente();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/incorporaciones/{$folio}/aprobar", [
            'observacion' => 'Primera resolución',
        ])->assertOk();

        Sanctum::actingAs($this->adminB);
        $this->postJson("/api/directorio/incorporaciones/{$folio}/rechazar", [
            'causal' => 'Conflicto posterior a aprobación',
        ])->assertStatus(422);

        $this->assertSame(1, Socio::query()->where('user_id', $this->postulante()->id)->count());
        $this->assertSame(
            EstadoIncorporacion::Aprobada,
            SolicitudIncorporacion::query()->where('folio', $folio)->first()->estado,
        );
        $this->assertSame(1, DB::table('incorporacion_historial')->where('accion', 'aprobada')->count());
        $this->assertSame(1, CargaFamiliar::query()->count());
        $this->assertSame(1, DB::table('carga_familiar_vigencias')->count());
    }

    #[Test]
    public function inc11_fallo_auditoria_m12_revierte_alta_y_car10_materializacion(): void
    {
        $folio = $this->folioPendiente();

        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        Sanctum::actingAs($this->admin);
        try {
            $this->postJson("/api/directorio/incorporaciones/{$folio}/aprobar")->assertStatus(500);
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }

        $this->assertNull(Socio::query()->where('user_id', $this->postulante()->id)->first());
        $this->assertSame(EstadoIncorporacion::Pendiente, SolicitudIncorporacion::query()->where('folio', $folio)->first()->estado);
        $this->assertSame(0, M12BitacoraEvento::query()->where('accion', 'INCORPORACION_APROBADA')->count());
        $this->assertSame(0, CargaFamiliar::query()->count());
        $this->assertSame(0, DB::table('carga_familiar_vigencias')->count());

        Config::set('bienestar.incorporacion.simular_fallo_materializacion_carga', true);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/incorporaciones/{$folio}/aprobar")->assertStatus(500);
        Config::set('bienestar.incorporacion.simular_fallo_materializacion_carga', false);

        $this->assertNull(Socio::query()->where('user_id', $this->postulante()->id)->first());
        $this->assertSame(EstadoIncorporacion::Pendiente, SolicitudIncorporacion::query()->where('folio', $folio)->value('estado'));
    }
}