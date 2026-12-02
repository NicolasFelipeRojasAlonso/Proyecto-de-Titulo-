<?php

namespace Tests\Feature;

use App\Enums\AlcanceM11;
use App\Enums\EstadoOcupacionDirectiva;
use App\Enums\RolUsuario;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M11\ResolverCapacidadesEfectivas;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M11CapacidadesEfectivasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    #[Test]
    public function sin_politica_vigente_deniega_capacidades(): void
    {
        $legacy = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($legacy);

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('capacidades_m11.politica_version', null)
            ->assertJsonPath('capacidades_m11.permisos', []);

        $resolver = app(ResolverCapacidadesEfectivas::class);
        $this->assertFalse($resolver->puede($legacy, 'aportes.periodo.consultar'));
    }

    #[Test]
    public function directorio_legado_sin_cupo_no_recibe_capacidades_m11(): void
    {
        M11EscenarioSynth::activarPoliticaVigente();
        $legacy = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        $this->assertTrue($legacy->esDirectorio());

        Sanctum::actingAs($legacy);
        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('capacidades_m11.ocupacion_id', null)
            ->assertJsonPath('capacidades_m11.permisos', []);
    }

    #[Test]
    public function permiso_concedido_y_denegado_con_politica_activa(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 3, 'DIRECTIVO_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'aportes.periodo.consultar', 'COMITE');

        ['user' => $habilitado] = M11EscenarioSynth::ocuparCupo(3, 'tesoreria.synth@test', 'DIRECTIVO_REF');
        Sanctum::actingAs($habilitado);

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('capacidades_m11.cupo_numero', 3)
            ->assertJsonFragment(['codigo' => 'aportes.periodo.consultar', 'alcance' => 'COMITE', 'origen' => 'directo']);

        $aut = app(AutorizacionCapacidadM11::class);
        $this->assertTrue($aut->autorizar($habilitado, 'aportes.periodo.consultar', AlcanceM11::Comite));
        $this->assertFalse($aut->autorizar($habilitado, 'aportes.conciliacion.confirmar', AlcanceM11::Comite));
    }

    #[Test]
    public function admin_comite_fuera_del_cupo_uno_no_obtiene_permisos_reservados(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 2, 'ADMIN_COMITE');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'ADMIN_COMITE', 'seguridad.usuario.consultar', 'GLOBAL');

        ['user' => $falsoAdmin] = M11EscenarioSynth::ocuparCupo(2, 'admin.falso.synth@test', 'ADMIN_COMITE');
        $resolver = app(ResolverCapacidadesEfectivas::class);
        $resumen = $resolver->resolver($falsoAdmin);

        $this->assertFalse($resumen->tieneCodigo('seguridad.usuario.consultar'));
    }

    #[Test]
    public function admin_comite_en_cupo_uno_obtiene_permiso_reservado(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 1, 'ADMIN_COMITE');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'ADMIN_COMITE', 'seguridad.usuario.consultar', 'GLOBAL');

        ['user' => $admin] = M11EscenarioSynth::ocuparCupo(1, 'presidencia.synth@test', 'ADMIN_COMITE');
        $resolver = app(ResolverCapacidadesEfectivas::class);

        $this->assertTrue($resolver->resolver($admin)->tieneCodigo('seguridad.usuario.consultar'));
    }

    #[Test]
    public function expiracion_excluye_en_instante_hasta(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 4, 'DIRECTIVO_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'socios.ficha.consultar', 'COMITE');

        $limite = now('UTC')->setMicrosecond(0);
        ['user' => $user] = M11EscenarioSynth::ocuparCupo(
            4,
            'vigencia.synth@test',
            'DIRECTIVO_REF',
            EstadoOcupacionDirectiva::Habilitado,
            $limite->copy()->subDay()->toDateTimeString(),
            $limite->toDateTimeString(),
        );

        $resolver = app(ResolverCapacidadesEfectivas::class);
        $this->travelTo($limite->copy()->subSecond());
        $this->assertTrue($resolver->resolver($user)->tieneCodigo('socios.ficha.consultar'));

        $this->travelTo($limite);
        $this->assertFalse($resolver->resolver($user)->tieneCodigo('socios.ficha.consultar'));
    }

    #[Test]
    public function revocacion_de_rol_se_reevalua_en_siguiente_peticion(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 5, 'FUNCIONAL_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'aportes.historial.consultar', 'COMITE');

        ['user' => $user, 'ocupacion_id' => $ocupacionId] = M11EscenarioSynth::ocuparCupo(5, 'funcional.synth@test', 'FUNCIONAL_REF');
        Sanctum::actingAs($user);

        $this->getJson('/api/auth/me')->assertJsonFragment(['codigo' => 'aportes.historial.consultar']);

        M11EscenarioSynth::revocarRolesOcupacion($ocupacionId);

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('capacidades_m11.permisos', []);
    }

    #[Test]
    public function suspender_ocupacion_directiva_mantiene_cartola_propia(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 6, 'DIRECTIVO_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'socios.ficha.consultar', 'COMITE');

        ['user' => $user] = M11EscenarioSynth::ocuparCupo(
            6,
            'dual.synth@test',
            'DIRECTIVO_REF',
            EstadoOcupacionDirectiva::Suspendido,
            rolLegacy: RolUsuario::Directorio,
        );
        M11EscenarioSynth::asegurarSocio($user);

        Sanctum::actingAs($user);
        $this->getJson('/api/auth/me')->assertJsonPath('capacidades_m11.permisos', []);
        $this->getJson('/api/socio/cartola')->assertOk();
    }

    #[Test]
    public function delegacion_valida_solo_con_directo_suficiente_del_otorgante(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 1, 'ADMIN_COMITE');
        M11EscenarioSynth::vincularRolCupo($politicaId, 7, 'FUNCIONAL_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'ADMIN_COMITE', 'reembolsos.solicitud.revisar', 'COMITE');
        ['ocupacion_id' => $ocupAdmin] = M11EscenarioSynth::ocuparCupo(1, 'otorgante.synth@test', 'ADMIN_COMITE');
        ['user' => $destino, 'ocupacion_id' => $ocupDestino] = M11EscenarioSynth::ocuparCupo(7, 'destino.synth@test', 'FUNCIONAL_REF');

        M11EscenarioSynth::delegar($politicaId, $ocupAdmin, $ocupDestino, 'reembolsos.solicitud.revisar', 'ASIGNADO');

        $resolver = app(ResolverCapacidadesEfectivas::class);
        $resumen = $resolver->resolver($destino);
        $delegada = collect($resumen->permisos)->first(
            fn ($p) => $p->codigo === 'reembolsos.solicitud.revisar' && $p->origen === 'delegacion',
        );
        $this->assertNotNull($delegada);
        $this->assertSame('ASIGNADO', $delegada->alcance->value);

        $aut = app(AutorizacionCapacidadM11::class);
        $this->assertFalse($aut->autorizar(
            $destino,
            'reembolsos.solicitud.revisar',
            AlcanceM11::Asignado,
            ['titular_user_id' => $destino->id + 99],
        ));
        $this->assertTrue($aut->autorizar(
            $destino,
            'reembolsos.solicitud.revisar',
            AlcanceM11::Asignado,
            ['titular_user_id' => $destino->id],
        ));
    }

    #[Test]
    public function delegacion_se_rechaza_si_otorgante_no_tiene_directo_suficiente(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 1, 'ADMIN_COMITE');
        M11EscenarioSynth::vincularRolCupo($politicaId, 7, 'FUNCIONAL_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'ADMIN_COMITE', 'reembolsos.solicitud.revisar', 'PROPIO');

        ['ocupacion_id' => $ocupAdmin] = M11EscenarioSynth::ocuparCupo(1, 'otorgante2.synth@test', 'ADMIN_COMITE');
        ['user' => $destino, 'ocupacion_id' => $ocupDestino] = M11EscenarioSynth::ocuparCupo(7, 'destino2.synth@test', 'FUNCIONAL_REF');

        M11EscenarioSynth::delegar($politicaId, $ocupAdmin, $ocupDestino, 'reembolsos.solicitud.revisar', 'COMITE');

        $this->assertFalse(app(ResolverCapacidadesEfectivas::class)->resolver($destino)->tieneCodigo('reembolsos.solicitud.revisar'));
    }
}