<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Support\M01SesionWebTestkit;
use Tests\TestCase;

class M01CambioContrasenaCpTest extends TestCase
{
    use M01SesionWebTestkit;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('bienestar.m01.sesion_web_habilitada', true);
        Config::set('bienestar.m01.validar_csrf_en_testing', true);
        $this->seed(DemoBienestarSeeder::class);
    }

    #[Test]
    public function cp08_contrasena_actual_incorrecta_conserva_sesion(): void
    {
        $this->loginWeb($this, 'elena.vargas@ejemplo.cl', 'socio123', false)->assertOk();
        $this->withCredentials()->withHeaders($this->headersStatefulWeb());
        $csrf = $this->obtenerCsrf($this);

        $this->withHeader('X-CSRF-TOKEN', $csrf)
            ->postJson('/api/auth/password', [
                'password_actual' => 'mal',
                'password_nueva' => 'nuevaClave9',
                'password_nueva_confirmation' => 'nuevaClave9',
            ])
            ->assertStatus(422);

        $this->getJson('/api/auth/me')->assertOk()
            ->assertJsonPath('email', 'elena.vargas@ejemplo.cl');
        $this->assertTrue(Hash::check('socio123', User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail()->password));
    }

    #[Test]
    public function cp08_cambio_valido_revoca_bearer_y_sesion_previa(): void
    {
        $user = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $versionAntes = (int) $user->m01_auth_version;

        $tokenPrevio = $this->postJson('/api/auth/login', [
            'email' => 'elena.vargas@ejemplo.cl',
            'password' => 'socio123',
            'sesion_web' => false,
            'emitir_bearer' => true,
        ])->assertOk()->json('token');
        $this->assertIsString($tokenPrevio);

        $this->loginWeb($this, 'elena.vargas@ejemplo.cl', 'socio123', false)->assertOk();
        $this->withCredentials()->withHeaders($this->headersStatefulWeb());
        $csrf = $this->obtenerCsrf($this);

        $this->withHeader('X-CSRF-TOKEN', $csrf)
            ->postJson('/api/auth/password', [
                'password_actual' => 'socio123',
                'password_nueva' => 'nuevaClave9',
                'password_nueva_confirmation' => 'nuevaClave9',
            ])
            ->assertNoContent();

        $this->withCredentials()->withHeaders($this->headersStatefulWeb());
        $this->getJson('/api/auth/me')->assertUnauthorized();

        $user->refresh();
        $this->assertSame(0, $user->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->call('GET', '/api/auth/me', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokenPrevio,
            'HTTP_ACCEPT' => 'application/json',
        ])->assertUnauthorized();
        $this->assertSame($versionAntes + 1, (int) $user->m01_auth_version);
        $this->assertTrue(Hash::check('nuevaClave9', $user->password));
        $this->assertFalse(Hash::check('socio123', $user->password));

        $this->flushHeaders();
        $this->postJson('/api/auth/login', [
            'email' => 'elena.vargas@ejemplo.cl',
            'password' => 'socio123',
            'sesion_web' => false,
        ])->assertStatus(422);

        $this->loginWeb($this, 'elena.vargas@ejemplo.cl', 'nuevaClave9', false)->assertOk();
    }
}