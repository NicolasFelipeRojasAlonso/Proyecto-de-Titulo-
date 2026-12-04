<?php

namespace Tests\Feature;

use App\Enums\RolUsuario;
use App\Models\Socio;
use App\Models\User;
use App\Services\M01\M01CredencialesService;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Support\M01SesionWebTestkit;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M01SesionWebCpTest extends TestCase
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

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function cp01_login_socio_y_directorio_con_sesion_web_y_ruta_privada(): void
    {
        $this->loginWeb($this, 'elena.vargas@ejemplo.cl', 'socio123', false)->assertOk()
            ->assertJsonPath('sesion_web', true);
        $this->withCredentials()->withHeaders($this->headersStatefulWeb());
        $this->getJson('/api/socio/ficha')->assertOk();
        $this->getJson('/api/socio/ficha')->assertOk();

        $this->sesionWebLogout();
        $this->reiniciarClienteSesionWeb($this);

        $this->seed(M11CatalogoSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE');

        $this->loginWeb($this, 'directorio@peralillo.demo', 'directorio123', false)
            ->assertOk()
            ->assertJsonPath('user.email', 'directorio@peralillo.demo');
        $this->withCredentials()->withHeaders($this->headersStatefulWeb());
        $this->getJson('/api/auth/me')->assertJsonPath('email', 'directorio@peralillo.demo');
        $this->getJson('/api/directorio/incorporaciones')->assertOk();
    }

    #[Test]
    public function cp02_respuesta_equivalente_credenciales_invalidas(): void
    {
        $a = $this->postJson('/api/auth/login', ['email' => 'nada@ejemplo.cl', 'password' => 'x']);
        $b = $this->postJson('/api/auth/login', ['email' => 'elena.vargas@ejemplo.cl', 'password' => 'mal']);

        $inv = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $inv->forceFill(['m01_estado_cuenta' => 'invitada'])->save();
        $c = $this->postJson('/api/auth/login', ['email' => 'elena.vargas@ejemplo.cl', 'password' => 'socio123']);

        $inv->forceFill(['m01_estado_cuenta' => 'suspendida'])->save();
        $d = $this->postJson('/api/auth/login', ['email' => 'elena.vargas@ejemplo.cl', 'password' => 'socio123']);

        foreach ([$a, $b, $c, $d] as $res) {
            $res->assertStatus(422)->assertJsonPath('errors.email.0', M01CredencialesService::MENSAJE_PUBLICO);
        }
    }

    #[Test]
    public function cp03_sin_sesion_401_socio_en_directorio_403_y_objeto_ajeno_404(): void
    {
        $this->getJson('/api/socio/ficha')->assertUnauthorized();

        Sanctum::actingAs(User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail());
        $this->getJson('/api/directorio/incorporaciones')->assertForbidden();

        $elena = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $socioAjeno = Socio::query()->where('id', '!=', Socio::query()->where('user_id', $elena->id)->value('id'))
            ->firstOrFail();
        Sanctum::actingAs($elena);
        $benAjeno = (int) \Illuminate\Support\Facades\DB::table('beneficios_solicitudes')
            ->where('socio_id', $socioAjeno->id)
            ->value('id');
        if ($benAjeno === 0) {
            $benAjeno = (int) \Illuminate\Support\Facades\DB::table('beneficios_solicitudes')->insertGetId([
                'folio' => 'BEN-CP03-AJENO',
                'socio_id' => $socioAjeno->id,
                'beneficio_codigo' => 'NACIMIENTO',
                'estado' => 'BORRADOR',
                'revision' => 1,
                'fecha_evento' => '2026-01-01',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $this->getJson('/api/socio/beneficios/solicitudes/'.$benAjeno)->assertNotFound();
    }

    #[Test]
    public function cp04_retiro_capacidades_m11_contexto_personal_sigue(): void
    {
        $this->seed(M11CatalogoSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        M11EscenarioSynth::vincularRolCupo($politicaId, 3, 'FUNCIONAL_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'socios.ficha.consultar', 'COMITE');

        ['user' => $admin] = M11EscenarioSynth::ocuparCupo(1, 'admin.cp04@synth', 'ADMIN_COMITE');
        ['user' => $titular, 'ocupacion_id' => $ocupacionId] = M11EscenarioSynth::ocuparCupo(3, 'tit.cp04@synth', 'FUNCIONAL_REF');
        M11EscenarioSynth::asegurarSocio($titular, '44.444.444-4');
        M11EscenarioSynth::marcarCuentaVerificada($titular);

        $this->loginWeb($this, 'tit.cp04@synth', 'synth-test', false)->assertOk();
        $this->withCredentials()->withHeaders($this->headersStatefulWeb());
        $this->getJson('/api/auth/me')->assertJsonFragment(['codigo' => 'socios.ficha.consultar']);

        $this->flushHeaders();
        $this->actingAs($admin, 'sanctum');
        $this->postJson('/api/directorio/seguridad/cupos/3/suspender', [
            'version_control' => M11EscenarioSynth::versionControl(),
            'ocupacion_id' => $ocupacionId,
            'motivo' => 'Retiro CP04',
            'evidencia_id' => 91004,
        ], ['Idempotency-Key' => 'cp04-susp'])->assertOk();
        $this->app['auth']->forgetGuards();

        $this->withCredentials()->withHeaders($this->headersStatefulWeb());
        $this->getJson('/api/auth/me')->assertJsonPath('capacidades_m11.permisos', []);
        $this->getJson('/api/socio/cartola')->assertOk();
    }

    #[Test]
    public function cp05_expiracion_inactividad_y_absoluta_sin_extender_por_polling(): void
    {
        $this->conRelojPrueba($this, '2026-06-01T10:00:00Z');
        $this->loginWeb($this, 'elena.vargas@ejemplo.cl', 'socio123', false)->assertOk();

        $this->conRelojPrueba($this, '2026-06-01T10:25:00Z');
        $this->withCredentials()->withHeaders(array_merge($this->headersStatefulWeb(), [
            'X-M01-Reloj-Prueba' => '2026-06-01T10:25:00Z',
        ]));
        $this->getJson('/api/auth/me')->assertOk();

        $this->conRelojPrueba($this, '2026-06-01T10:31:00Z');
        $this->withHeaders(array_merge($this->headersStatefulWeb(), [
            'X-M01-Reloj-Prueba' => '2026-06-01T10:31:00Z',
        ]));
        $this->getJson('/api/auth/me')->assertUnauthorized();

        $this->conRelojPrueba($this, '2026-06-01T19:31:00Z');
        $this->loginWeb($this, 'elena.vargas@ejemplo.cl', 'socio123', false)->assertOk();

        $this->conRelojPrueba($this, '2026-06-01T19:59:00Z');
        $this->withCredentials()->withHeaders(array_merge($this->headersStatefulWeb(), [
            'X-M01-Reloj-Prueba' => '2026-06-01T19:59:00Z',
        ]));
        $this->getJson('/api/socio/ficha')->assertOk();

        $this->conRelojPrueba($this, '2026-06-02T03:32:00Z');
        $this->withHeaders(array_merge($this->headersStatefulWeb(), [
            'X-M01-Reloj-Prueba' => '2026-06-02T03:32:00Z',
        ]));
        $this->getJson('/api/socio/ficha')->assertUnauthorized();
    }

    #[Test]
    public function cp06_logout_dos_veces_y_sesion_invalida_en_segunda_pestaña(): void
    {
        $this->loginWeb($this, 'elena.vargas@ejemplo.cl', 'socio123', false)->assertOk();

        $this->withCredentials()->withHeaders($this->headersStatefulWeb());
        $csrf = $this->obtenerCsrf($this);
        $this->withHeader('X-CSRF-TOKEN', $csrf)
            ->postJson('/api/auth/logout')
            ->assertNoContent();

        $this->withCredentials()
            ->withHeaders($this->headersStatefulWeb());
        $csrfRepetido = $this->obtenerCsrf($this);
        $this->withHeader('X-CSRF-TOKEN', $csrfRepetido)
            ->postJson('/api/auth/logout')
            ->assertNoContent();

        $this->app['auth']->forgetGuards();
        $this->withCredentials()
            ->withHeaders($this->headersStatefulWeb())
            ->getJson('/api/socio/ficha')
            ->assertUnauthorized();
    }

    #[Test]
    public function cp07_mutacion_web_sin_csrf_419(): void
    {
        $this->loginWeb($this, 'pedro.postulante@ejemplo.cl', 'socio123', false)->assertOk();

        $this->withCredentials()->withHeaders($this->headersStatefulWeb());
        $this->postJson('/api/socio/incorporacion', [
            'nombre' => 'Pedro Lagos',
            'run' => '12.345.678-5',
            'grado' => 'Grado 12',
            'calidad_contractual' => 'planta',
            'acepta_descuento_4' => true,
            'cargas' => [],
        ])->assertStatus(419);
    }

    #[Test]
    public function bearer_sigue_operando_sin_marcas_sesion_web(): void
    {
        Config::set('bienestar.m01.emitir_bearer_en_transicion', true);
        $token = $this->postJson('/api/auth/login', [
            'email' => 'elena.vargas@ejemplo.cl',
            'password' => 'socio123',
            'sesion_web' => false,
        ])->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/socio/ficha')->assertOk();
    }

    private function sesionWebLogout(): void
    {
        $this->withCredentials()->withHeaders($this->headersStatefulWeb());
        $csrf = $this->obtenerCsrf($this);
        $this->withHeader('X-CSRF-TOKEN', $csrf)->postJson('/api/auth/logout')->assertNoContent();
        $this->reiniciarClienteSesionWeb($this);
        $this->app['auth']->forgetGuards();
    }
}