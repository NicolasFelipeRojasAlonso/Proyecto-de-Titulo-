<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\Feature\Support\M01SesionWebTestkit;
use Tests\TestCase;

class M01TransicionCookiesCpTest extends TestCase
{
    use M01SesionWebTestkit;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('bienestar.m01.sesion_web_habilitada', true);
        Config::set('bienestar.m01.emitir_bearer_en_transicion', true);
        Config::set('bienestar.m01.cliente_legado_habilitado', true);
        $this->seed(DemoBienestarSeeder::class);
        $this->seed(M11CatalogoSeeder::class);
        $politica = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politica);
        M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE');
        User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail()
            ->forceFill(['email_verified_at' => now('UTC')])->save();
    }

    #[Test]
    public function cp19_inventario_sin_exponer_valores_token(): void
    {
        $legacy = $this->postJson('/api/auth/login', [
            'email' => 'elena.vargas@ejemplo.cl',
            'password' => 'socio123',
            'sesion_web' => false,
        ], ['X-M01-Cliente' => 'legacy'])->assertOk()->json('token');
        $this->assertNotEmpty($legacy);

        $inv = $this->getJson('/api/auth/transicion/inventario-sintetico')->assertOk()->json();
        $this->assertFalse($inv['expone_valores_token']);
        $this->assertArrayHasKey('legacy', $inv['tokens_por_tipo']);
        $this->assertGreaterThanOrEqual(1, $inv['tokens_por_tipo']['legacy']);
        $encoded = json_encode($inv);
        $this->assertStringNotContainsString($legacy, $encoded);
    }

    #[Test]
    public function cp19_web_cookie_csrf_y_cliente_legado_bearer(): void
    {
        $this->loginWeb($this, 'elena.vargas@ejemplo.cl', 'socio123', false)->assertOk();
        $csrf = $this->obtenerCsrf($this);
        $this->withHeader('X-CSRF-TOKEN', $csrf)
            ->withCredentials()
            ->withHeaders($this->headersStatefulWeb())
            ->getJson('/api/auth/me')
            ->assertOk();

        $legacy = $this->postJson('/api/auth/login', [
            'email' => 'directorio@peralillo.demo',
            'password' => 'directorio123',
            'sesion_web' => false,
            'emitir_bearer' => true,
        ], ['X-M01-Cliente' => 'legacy'])->assertOk();

        $token = (string) $legacy->json('token');
        $this->getJsonSoloBearer($this, '/api/auth/me', $token)->assertOk();
        $this->assertSame('legacy', DB::table('personal_access_tokens')->orderByDesc('id')->value('name'));
    }

    #[Test]
    public function cp19_revocacion_y_retorno_compatible(): void
    {
        $user = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $authAntes = (int) $user->m01_auth_version;
        $capAntes = $this->postJson('/api/auth/login', [
            'email' => 'elena.vargas@ejemplo.cl',
            'password' => 'socio123',
            'sesion_web' => false,
        ])->assertOk()->json('user');

        $tokenViejo = $this->postJson('/api/auth/login', [
            'email' => 'elena.vargas@ejemplo.cl',
            'password' => 'socio123',
            'sesion_web' => false,
        ], ['X-M01-Cliente' => 'legacy'])->assertOk()->json('token');

        DB::table('personal_access_tokens')->delete();
        $this->getJsonSoloBearer($this, '/api/auth/me', $tokenViejo)->assertUnauthorized();

        Config::set('bienestar.m01.sesion_web_habilitada', false);
        $nuevo = $this->postJson('/api/auth/login', [
            'email' => 'elena.vargas@ejemplo.cl',
            'password' => 'socio123',
            'sesion_web' => false,
            'emitir_bearer' => true,
        ], ['X-M01-Cliente' => 'legacy'])->assertOk()->json('token');
        $this->getJsonSoloBearer($this, '/api/auth/me', $nuevo)->assertOk();

        $user->refresh();
        $this->assertSame($authAntes, (int) $user->m01_auth_version);
        $me = $this->getJsonSoloBearer($this, '/api/auth/me', $nuevo)->json();
        $this->assertSame($capAntes['rol'], $me['rol']);
        $this->assertArrayHasKey('capacidades_m11', $me);
    }
}