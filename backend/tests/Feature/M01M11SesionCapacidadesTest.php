<?php

namespace Tests\Feature;

use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M01M11SesionCapacidadesTest extends TestCase
{
    use RefreshDatabase;

    private const EVIDENCIA = 91001;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    private function headers(string $clave): array
    {
        return ['Idempotency-Key' => $clave];
    }

    #[Test]
    public function suspension_refleja_capacidades_en_siguiente_me_sin_relogin(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        M11EscenarioSynth::vincularRolCupo($politicaId, 3, 'FUNCIONAL_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'socios.ficha.consultar', 'COMITE');

        ['user' => $admin, 'ocupacion_id' => $ocupAdmin] = M11EscenarioSynth::ocuparCupo(1, 'admin.me@synth', 'ADMIN_COMITE');
        ['user' => $titular, 'ocupacion_id' => $ocupacionId] = M11EscenarioSynth::ocuparCupo(3, 'titular.me@synth', 'FUNCIONAL_REF');
        M11EscenarioSynth::asegurarSocio($titular, '33.333.333-3');
        M11EscenarioSynth::marcarCuentaVerificada($titular);

        Sanctum::actingAs($titular);
        $this->getJson('/api/auth/me')->assertJsonFragment(['codigo' => 'socios.ficha.consultar']);

        Sanctum::actingAs($admin);
        $vc = M11EscenarioSynth::versionControl();
        $this->postJson('/api/directorio/seguridad/cupos/3/suspender', [
            'version_control' => $vc,
            'ocupacion_id' => $ocupacionId,
            'motivo' => 'Suspensión sesión M01',
            'evidencia_id' => self::EVIDENCIA,
        ], $this->headers('m01-susp'))->assertOk();

        Sanctum::actingAs($titular);
        $this->getJson('/api/auth/me')->assertJsonPath('capacidades_m11.permisos', []);
        $this->getJson('/api/socio/cartola')->assertOk();
    }

    #[Test]
    public function login_mantiene_contrato_sin_capacidades_en_payload_inicial(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        M11EscenarioSynth::ocuparCupo(1, 'login.chk@synth', 'ADMIN_COMITE');

        $this->postJson('/api/auth/login', [
            'email' => 'login.chk@synth',
            'password' => 'synth-test',
        ])->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'nombre', 'email', 'rol', 'cargo']])
            ->assertJsonMissing(['capacidades_m11']);
    }
}