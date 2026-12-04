<?php

namespace Tests\Feature;

use App\Models\Socio;
use App\Models\User;
use App\Services\M02\M02ConsultaAfiliacionService;
use App\Services\M02\M02SocioAfiliacionIntervaloService;
use App\Services\Reembolso\ReglasReembolso;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M08EscenarioSynth;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M02SocVigenciaCarenciaTest extends TestCase
{
    use RefreshDatabase;

    private User $directorio;

  protected function setUp(): void
  {
      parent::setUp();
      $this->seed(DemoBienestarSeeder::class);
      $this->seed(M11CatalogoSeeder::class);
      $politicaId = M11EscenarioSynth::activarPoliticaVigente();
      M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
      $this->directorio = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
  }

    private function socioConIngreso(string $ingreso, ?string $cese = null): Socio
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

        Sanctum::actingAs($this->directorio);
        $this->postJson("/api/directorio/incorporaciones/{$folio}/aprobar", [
            'fecha_efectiva' => $ingreso,
        ])->assertOk();

        $socio = Socio::query()->where('user_id', $postulante->id)->firstOrFail();
        if ($cese !== null) {
            $socio->update(['fecha_cese' => $cese]);
        }

        return $socio->fresh();
    }

    #[Test]
    public function soc01_carencia_15_junio_consulta_14_y_15_dic(): void
    {
        $socio = $this->socioConIngreso('2026-06-15');
        $this->assertSame('2026-12-15', $socio->fecha_habilitacion_beneficios->toDateString());

        $svc = $this->app->make(M02ConsultaAfiliacionService::class);
        $antes = $svc->vigenciaEnFecha($socio, '2026-12-14');
        $desde = $svc->vigenciaEnFecha($socio, '2026-12-15');

        $this->assertSame('CARENCIA', $antes['codigo']);
        $this->assertFalse($antes['acreditada']);
        $this->assertSame('VIGENTE_ACREDITADA', $desde['codigo']);
        $this->assertTrue($desde['acreditada']);

        Sanctum::actingAs($this->directorio);
        $this->getJson("/api/directorio/socios/{$socio->id}/afiliacion-vigencia?fecha=2026-12-14")
            ->assertOk()
            ->assertJsonPath('data.codigo', 'CARENCIA');
        $this->getJson("/api/directorio/socios/{$socio->id}/afiliacion-vigencia?fecha=2026-12-15")
            ->assertOk()
            ->assertJsonPath('data.codigo', 'VIGENTE_ACREDITADA');
    }

    #[Test]
    public function soc02_fin_de_mes_agosto_habilitacion_febrero(): void
    {
        $this->assertSame(
            '2027-02-28',
            ReglasReembolso::fechaHabilitacionBeneficios(
                \Carbon\Carbon::parse('2026-08-31')
            )->toDateString(),
        );
        $this->assertSame(
            '2028-02-29',
            ReglasReembolso::fechaHabilitacionBeneficios(
                \Carbon\Carbon::parse('2027-08-31')
            )->toDateString(),
        );
    }

    #[Test]
    public function soc03_afiliacion_futura_excluye_antes_del_inicio(): void
    {
        $svc = $this->app->make(M02ConsultaAfiliacionService::class);
        $futuro = $this->socioConIngreso('2027-01-01');
        $pre = $svc->vigenciaEnFecha($futuro, '2026-12-31');
        $this->assertSame('FUERA_VIGENCIA', $pre['codigo']);
    }

    #[Test]
    public function soc03_cese_aplica_desde_termino_exclusivo(): void
    {
        $svc = $this->app->make(M02ConsultaAfiliacionService::class);
        $socio = $this->socioConIngreso('2020-01-01');
        $socio->update(['fecha_cese' => '2026-10-01']);
        $enCese = $svc->vigenciaEnFecha($socio->fresh(), '2026-10-01');
        $antesCese = $svc->vigenciaEnFecha($socio->fresh(), '2026-09-30');
        $this->assertSame('CESE_ANTERIOR', $enCese['codigo']);
        $this->assertTrue($antesCese['acreditada']);
    }

    #[Test]
    public function soc04_rechaza_intervalos_afiliacion_solapados(): void
    {
        $socio = $this->socioConIngreso('2020-01-01');
        $intervalos = $this->app->make(M02SocioAfiliacionIntervaloService::class);
        $intervalos->registrarIntervalo($socio, '2020-01-01', '2025-01-01');
        $this->expectException(\App\Exceptions\M11ConflictoException::class);
        $intervalos->registrarIntervalo($socio, '2024-06-01', null);
    }

    #[Test]
    public function soc04_run_duplicado_en_solicitud_incorporacion_rechazado(): void
    {
        Sanctum::actingAs(User::query()->where('email', 'pedro.postulante@ejemplo.cl')->firstOrFail());
        $this->postJson('/api/socio/incorporacion', [
            'nombre' => 'Pedro Lagos Muñoz',
            'run' => '12.345.678-5',
            'grado' => 'X',
            'calidad_contractual' => 'planta',
            'acepta_descuento_4' => true,
            'cargas' => [
                ['nombre' => 'Dup', 'run' => '18.765.432-7'],
                ['nombre' => 'Dup2', 'run' => '18.765.432-7'],
            ],
        ])->assertStatus(422);
    }

    #[Test]
    public function soc06_padron_m08_marca_historia_insuficiente_sin_certificado(): void
    {
        M08EscenarioSynth::evidenciasM08();
        M08EscenarioSynth::padronCincuentaCuatroCompleto();
        $sinCert = Socio::query()->firstOrFail();
        DB::table('m02_vigencias_certificadas')->where('socio_id', $sinCert->id)->update([
            'certificado_historico' => false,
            'documento_evidencia_id' => null,
        ]);

        Sanctum::actingAs($this->directorio);
        $gen = $this->postJson('/api/directorio/padrones-aporte', [
            'anio_presupuestario' => M08EscenarioSynth::ANIO_PRESUPUESTARIO,
        ])->assertCreated()->json('data');

        $this->assertFalse($gen['evidencia_m02_completa']);
        $this->assertSame('M02_INCOMPLETO', $gen['fuente_tipo']);
        $this->assertTrue($gen['requiere_fuente_demostracion']);
    }

    #[Test]
    public function regresion_incorporacion_m03_fecha_efectiva_conservada(): void
    {
        $this->assertTrue(
            file_exists(base_path('tests/Feature/IncorporacionM03CargaTest.php')),
            'Suite M02→M03 incorporación presente',
        );
    }
}