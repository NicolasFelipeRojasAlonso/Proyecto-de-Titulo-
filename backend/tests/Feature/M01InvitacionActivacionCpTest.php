<?php

namespace Tests\Feature;

use App\Models\M01EnlaceAcceso;
use App\Models\User;
use App\Services\M01\M01CorreoSimService;
use App\Services\M01\M01EnlaceAccesoService;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M01InvitacionActivacionCpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('bienestar.m01.correo_sim_guardar_sello', true);
        Config::set('bienestar.m01.correo_sim_purgar_sello_al_finalizar', false);
        $this->seed(DemoBienestarSeeder::class);
        $this->seed(M11CatalogoSeeder::class);
        $politica = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politica);
        M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE');
    }

    #[Test]
    public function cp09_invitar_activar_y_postulante_limitado(): void
    {
        $admin = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($admin);

        $alta = $this->postJson('/api/directorio/seguridad/cuentas', [
            'email' => 'nuevo.postulante.e2e@ejemplo.cl',
            'nombre' => 'Nuevo Postulante E2E',
            'referencia_verificacion' => 'PV-08-SYNTH',
        ])->assertCreated();

        $userId = (int) $alta->json('id');
        $user = User::query()->findOrFail($userId);
        $this->assertSame('invitada', $user->m01_estado_cuenta);

        $correo = app(M01CorreoSimService::class);
        $token = $correo->ultimoTokenParaDestinatario('nuevo.postulante.e2e@ejemplo.cl', M01EnlaceAccesoService::PROPOSITO_ACTIVACION);
        $this->assertNotEmpty($token);

        $this->postJson('/api/auth/activaciones/previsualizar', ['token' => $token])->assertOk();
        $consumedPeek = M01EnlaceAcceso::query()->where('user_id', $userId)->whereNull('consumed_at')->count();
        $this->assertSame(1, $consumedPeek);

        $this->postJson('/api/auth/activaciones/confirmar', [
            'token' => $token,
            'password' => 'ClaveActiva9',
            'password_confirmation' => 'ClaveActiva9',
        ])->assertNoContent();

        $user->refresh();
        $this->assertSame('activa', $user->m01_estado_cuenta);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame($userId, $user->id);

        Sanctum::actingAs($user);
        $this->getJson('/api/socio/cartola/resumen')->assertStatus(403);
        $this->postJson('/api/socio/incorporacion', [
            'nombre' => 'Nuevo Postulante',
            'run' => '12.345.678-5',
            'grado' => 'Profesional',
            'calidad_contractual' => 'planta',
            'acepta_descuento_4' => true,
            'cargas' => [],
        ], ['Idempotency-Key' => 'cp09-inc'])->assertCreated();
    }

    #[Test]
    public function cp10_reemision_invalida_anterior_y_previsualizar_no_consume(): void
    {
        $admin = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($admin);

        $alta = $this->postJson('/api/directorio/seguridad/cuentas', [
            'email' => 'reemitir.e2e@ejemplo.cl',
            'nombre' => 'Reemitir E2E',
            'referencia_verificacion' => 'PV-08-SYNTH',
        ])->assertCreated();
        $userId = (int) $alta->json('id');

        $correo = app(M01CorreoSimService::class);
        $tokenViejo = $correo->ultimoTokenParaDestinatario('reemitir.e2e@ejemplo.cl', M01EnlaceAccesoService::PROPOSITO_ACTIVACION);

        $this->postJson("/api/directorio/seguridad/cuentas/{$userId}/invitaciones", [
            'motivo_codigo' => 'REENVIO_CP10',
            'version_control' => 1,
        ])->assertAccepted();

        $tokenNuevo = $correo->ultimoTokenParaDestinatario('reemitir.e2e@ejemplo.cl', M01EnlaceAccesoService::PROPOSITO_ACTIVACION);
        $this->assertNotSame($tokenViejo, $tokenNuevo);

        $this->postJson('/api/auth/activaciones/previsualizar', ['token' => $tokenViejo])->assertStatus(422);
        $this->postJson('/api/auth/activaciones/previsualizar', ['token' => $tokenNuevo])->assertOk();

        $this->postJson('/api/auth/activaciones/confirmar', [
            'token' => $tokenNuevo,
            'password' => 'ClaveNueva9',
            'password_confirmation' => 'ClaveNueva9',
        ])->assertNoContent();
    }
}