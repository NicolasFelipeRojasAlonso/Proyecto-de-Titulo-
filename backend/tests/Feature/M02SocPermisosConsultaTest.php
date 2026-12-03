<?php

namespace Tests\Feature;

use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M02SocPermisosConsultaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        $this->seed(M11CatalogoSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
    }

    private function socioAprobado(): array
    {
        $postulante = User::query()->where('email', 'pedro.postulante@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($postulante);
        $folio = $this->postJson('/api/socio/incorporacion', [
            'nombre' => 'Pedro Lagos Muñoz',
            'run' => '12.345.678-5',
            'grado' => 'Administrativo grado 12',
            'calidad_contractual' => 'planta',
            'acepta_descuento_4' => true,
            'cargas' => [['nombre' => 'Ana E2E', 'run' => '18.765.432-7']],
        ])->json('data.id');

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/incorporaciones/{$folio}/aprobar", [
            'fecha_efectiva' => '2024-01-01',
        ])->assertOk();

        $socio = Socio::query()->where('user_id', $postulante->id)->firstOrFail();

        return [$postulante, $socio, $folio];
    }

    #[Test]
    public function soc08_ficha_y_comprobante_propios_y_404_ajeno(): void
    {
        [$postulante, $socio, $folio] = $this->socioAprobado();
        Sanctum::actingAs($postulante);

        $this->getJson('/api/socio/ficha')->assertOk()
            ->assertJsonPath('data.socio_id', $socio->id);
        $this->getJson("/api/socio/comprobantes/incorporacion/{$folio}")->assertOk()
            ->assertJsonPath('data.folio', $folio);

        $this->getJson('/api/socio/comprobantes/incorporacion/INC-FAJO')->assertNotFound();

        $elena = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->firstOrFail();
        $benAjeno = DB::table('beneficios_solicitudes')->where('socio_id', $elena->id)->value('id');
        if ($benAjeno === null) {
            $benAjeno = DB::table('beneficios_solicitudes')->insertGetId([
                'folio' => 'BEN-SOC08-AJENO',
                'socio_id' => $elena->id,
                'beneficio_codigo' => 'NACIMIENTO',
                'estado' => 'BORRADOR',
                'revision' => 1,
                'fecha_evento' => '2026-01-01',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Sanctum::actingAs($postulante->fresh());
        $this->getJson("/api/socio/beneficios/solicitudes/{$benAjeno}")->assertNotFound();
    }

    #[Test]
    public function soc10_rrhh_campos_limitados_y_revisor_sin_expediente(): void
    {
        [$postulante, $socio, $folio] = $this->socioAprobado();
        Sanctum::actingAs($this->admin);

        DB::table('socio_afiliacion_vigencias')->insert([
            'socio_id' => $socio->id,
            'desde' => '2024-01-01',
            'hasta_exclusivo' => null,
            'fuente' => 'M02_SYNTH',
            'version' => 1,
            'resolucion_ref' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $envio = $this->postJson("/api/directorio/socios/{$socio->id}/entrega-rrhh", [], [
            'Idempotency-Key' => 'soc10-ent',
        ])->assertCreated();
        $entregaId = (int) $envio->json('data.id');

        $politicaId = (int) DB::table('acceso_control')->where('id', 1)->value('politica_vigente_id');
        M11EscenarioSynth::vincularRolCupo($politicaId, 5, 'DIRECTIVO_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'socios.entrega_rrhh.consultar', 'COMITE');
        $rrhh = M11EscenarioSynth::ocuparCupo(5, 'rrhh.synth@peralillo.demo', 'DIRECTIVO_REF', rolLegacy: \App\Enums\RolUsuario::Directorio)['user'];

        Sanctum::actingAs($rrhh);
        $vista = $this->getJson("/api/directorio/socios/{$socio->id}/entrega-rrhh/{$entregaId}")
            ->assertOk()
            ->json('data');
        $this->assertArrayHasKey('run', $vista);
        $this->assertArrayNotHasKey('email', $vista);
        $this->assertArrayNotHasKey('acuse_ref', $vista);
        $this->assertSame('M02_ENTREGA_RRHH_LIMITADA', $vista['vista']);
        $this->getJson("/api/directorio/incorporaciones/{$folio}")->assertNotFound();
        $this->getJson("/api/directorio/socios/{$socio->id}")->assertNotFound();

        M11EscenarioSynth::vincularRolCupo($politicaId, 6, 'FUNCIONAL_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'incorporaciones.solicitud.consultar', 'COMITE');
        $revisor = M11EscenarioSynth::ocuparCupo(6, 'revisor.synth@peralillo.demo', 'FUNCIONAL_REF', rolLegacy: \App\Enums\RolUsuario::Directorio)['user'];
        Sanctum::actingAs($revisor);
        $this->getJson('/api/directorio/incorporaciones')->assertOk();
        $this->getJson("/api/directorio/incorporaciones/{$folio}")->assertNotFound();

        Sanctum::actingAs($this->admin);
        $this->getJson("/api/directorio/socios/{$socio->id}/entrega-rrhh/{$entregaId}")->assertOk();
        $this->getJson("/api/directorio/incorporaciones/{$folio}")->assertOk();
    }

    #[Test]
    public function regresion_soc07_enviar_con_admin_siguen_ok(): void
    {
        [, $socio] = $this->socioAprobado();
        DB::table('socio_afiliacion_vigencias')->insert([
            'socio_id' => $socio->id,
            'desde' => '2024-01-01',
            'hasta_exclusivo' => null,
            'fuente' => 'M02_SYNTH',
            'version' => 1,
            'resolucion_ref' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/socios/{$socio->id}/entrega-rrhh", [], [
            'Idempotency-Key' => 'soc10-reg-soc07',
        ])->assertCreated();
    }
}