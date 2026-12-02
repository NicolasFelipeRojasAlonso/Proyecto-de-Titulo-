<?php

namespace Tests\Feature;

use App\Models\M11EventoAuditoria;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M11UsuarioFichaHistorialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    /**
     * @return array{admin: User, destino: User}
     */
    private function escenario(): array
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        M11EscenarioSynth::vincularRolCupo($politicaId, 6, 'FUNCIONAL_REF');
        ['user' => $admin] = M11EscenarioSynth::ocuparCupo(1, 'admin.ficha@synth', 'ADMIN_COMITE');
        ['user' => $destino] = M11EscenarioSynth::ocuparCupo(6, 'destino.ficha@synth', 'FUNCIONAL_REF');

        return compact('admin', 'destino');
    }

    #[Test]
    public function ficha_y_historial_con_permisos(): void
    {
        ['admin' => $admin, 'destino' => $destino] = $this->escenario();
        Sanctum::actingAs($admin);

        M11EventoAuditoria::query()->create([
            'codigo' => 'CUPO_RESERVADO',
            'actor_id' => $admin->id,
            'cupo_numero' => 6,
            'ocupacion_id' => null,
            'version_control' => M11EscenarioSynth::versionControl(),
            'detalle' => ['usuario_id' => $destino->id],
            'created_at' => now('UTC'),
        ]);

        $this->getJson("/api/directorio/seguridad/usuarios/{$destino->id}")
            ->assertOk()
            ->assertJsonPath('data.usuario.email', 'destino.ficha@synth')
            ->assertJsonPath('data.ocupacion.cupo', 6);

        $this->getJson("/api/directorio/seguridad/usuarios/{$destino->id}/historial")
            ->assertOk()
            ->assertJsonFragment(['codigo' => 'CUPO_RESERVADO']);
    }

    #[Test]
    public function sin_permiso_historial_devuelve_403(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 1, 'ADMIN_COMITE');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'ADMIN_COMITE', 'seguridad.usuario.consultar', 'GLOBAL');
        ['user' => $admin] = M11EscenarioSynth::ocuparCupo(1, 'solo.ficha@synth', 'ADMIN_COMITE');
        ['user' => $destino] = M11EscenarioSynth::ocuparCupo(6, 'destino2@synth', 'FUNCIONAL_REF');
        M11EscenarioSynth::vincularRolCupo($politicaId, 6, 'FUNCIONAL_REF');

        Sanctum::actingAs($admin);
        $this->getJson("/api/directorio/seguridad/usuarios/{$destino->id}/historial")->assertForbidden();
    }
}