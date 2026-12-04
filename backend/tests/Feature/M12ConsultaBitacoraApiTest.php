<?php

namespace Tests\Feature;

use App\Models\M12BitacoraEvento;
use App\Models\User;
use App\Services\M11\Cupos\M11EventoAuditoriaRegistro;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M12ConsultaBitacoraApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    #[Test]
    public function listar_y_detalle_con_permiso_global(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        ['user' => $admin] = M11EscenarioSynth::ocuparCupo(1, 'audit.global@synth', 'ADMIN_COMITE');

        DB::transaction(function () {
            app(M11EventoAuditoriaRegistro::class)->registrar(
                'CUPO_ASIGNADO',
                User::factory()->create()->id,
                3,
                10,
                1,
                ['motivo' => 'prueba m12'],
                'op-m12-test',
            );
        });

        $evento = M12BitacoraEvento::query()->first();
        $this->assertNotNull($evento);

        Sanctum::actingAs($admin);
        $this->getJson('/api/directorio/auditoria/eventos?accion=CUPO_ASIGNADO')
            ->assertOk()
            ->assertJsonFragment(['accion' => 'CUPO_ASIGNADO']);
        $this->getJson('/api/directorio/auditoria/eventos/'.$evento->event_id)
            ->assertOk()
            ->assertJsonPath('data.event_id', $evento->event_id);
    }

    #[Test]
    public function sin_permiso_devuelve_403(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 2, 'FUNCIONAL_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'seguridad.cupo.consultar', 'COMITE');
        ['user' => $u] = M11EscenarioSynth::ocuparCupo(2, 'sin.audit@synth', 'FUNCIONAL_REF');

        Sanctum::actingAs($u);
        $this->getJson('/api/directorio/auditoria/eventos')->assertForbidden();
    }

    #[Test]
    public function evento_fuera_de_ambito_comite_no_lista_ni_abre(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'auditoria.evento.consultar', 'COMITE');
        M11EscenarioSynth::vincularRolCupo($politicaId, 6, 'FUNCIONAL_REF');
        ['user' => $auditor] = M11EscenarioSynth::ocuparCupo(6, 'audit.comite@synth', 'FUNCIONAL_REF');

        $ajeno = User::factory()->create();
        $eventId = (string) Str::uuid();
        M12BitacoraEvento::query()->create([
            'event_id' => $eventId,
            'productor' => 'M09',
            'operacion_id' => 'ext-op',
            'secuencia' => 1,
            'correlacion_id' => (string) Str::uuid(),
            'modulo' => 'M09',
            'accion' => 'MOVIMIENTO_FUERA',
            'resultado' => 'CONFIRMADO',
            'actor_user_id' => $ajeno->id,
            'registrado_at' => now('UTC'),
        ]);

        Sanctum::actingAs($auditor);
        $this->getJson('/api/directorio/auditoria/eventos?accion=MOVIMIENTO_FUERA')
            ->assertOk()
            ->assertJsonPath('data', []);
        $this->getJson('/api/directorio/auditoria/eventos/'.$eventId)->assertNotFound();
    }
}