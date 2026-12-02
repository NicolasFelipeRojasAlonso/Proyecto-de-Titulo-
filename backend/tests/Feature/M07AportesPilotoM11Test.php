<?php

namespace Tests\Feature;

use App\Models\PeriodoAporte;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M07AportesPilotoM11Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Config::set('bienestar.aportes.habilitado', true);
        Config::set('bienestar.aportes.piloto_permisos_m11', true);

        PeriodoAporte::query()->firstOrCreate(
            ['periodo' => Carbon::create(2025, 9, 1)],
            ['estado_conciliacion' => 'REGULARIZADA', 'version' => 1],
        );
    }

    #[Test]
    public function solo_lectura_ve_periodo_no_descarga(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 4, 'FUNCIONAL_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'aportes.periodo.consultar', 'COMITE');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'aportes.historial.consultar', 'COMITE');
        ['user' => $lector] = M11EscenarioSynth::ocuparCupo(4, 'lector.aportes@synth', 'FUNCIONAL_REF');

        Sanctum::actingAs($lector);
        $this->getJson('/api/directorio/aportes/periodos/2025-09')->assertOk();
        $this->getJson('/api/directorio/aportes/periodos/2025-09/conciliaciones')->assertOk();
        $this->getJson('/api/directorio/documentos/1/descarga?tipo=NOMINA_XLSX')->assertStatus(404);
    }

    #[Test]
    public function sin_piloto_directorio_legacy_sigue_consultando(): void
    {
        Config::set('bienestar.aportes.piloto_permisos_m11', false);
        $user = \App\Models\User::factory()->create(['email' => 'legacy.dir@synth']);
        $user->forceFill(['rol' => \App\Enums\RolUsuario::Directorio])->save();
        Sanctum::actingAs($user);
        $this->getJson('/api/directorio/aportes/periodos')->assertOk();
    }

    #[Test]
    public function piloto_sin_permiso_deniega_aunque_rol_directorio(): void
    {
        $user = \App\Models\User::factory()->create(['email' => 'dir.sin.m11@synth']);
        $user->forceFill(['rol' => \App\Enums\RolUsuario::Directorio])->save();
        Sanctum::actingAs($user);
        $this->getJson('/api/directorio/aportes/periodos')->assertForbidden();
    }
}