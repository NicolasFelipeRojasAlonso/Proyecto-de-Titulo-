<?php

namespace Tests\Feature;

use App\Models\Socio;
use App\Models\User;
use App\Services\M02\M02ConsultaAfiliacionService;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M02ReingresoRrhhTest extends TestCase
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

    private function socioCesadoParaReingreso(): Socio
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
            'fecha_efectiva' => '2020-01-01',
        ])->assertOk();

        $socio = Socio::query()->where('user_id', $postulante->id)->firstOrFail();
        $socio->update(['fecha_cese' => '2023-06-01']);

        return $socio->fresh();
    }

    private function payloadReingreso(Socio $socio, string $fechaEfectiva = '2024-01-01'): array
    {
        return [
            'run_cotejo' => $socio->run,
            'user_id_cotejo' => (int) $socio->user_id,
            'fecha_efectiva' => $fechaEfectiva,
            'resolucion_ref' => 'DIR-REING-2024-0001',
            'confirmacion_resolucion' => true,
        ];
    }

    #[Test]
    public function soc05_reingreso_nuevo_intervalo_carencia_e_historia(): void
    {
        $socio = $this->socioCesadoParaReingreso();
        Sanctum::actingAs($this->directorio);

        $r = $this->postJson("/api/directorio/socios/{$socio->id}/reingreso", $this->payloadReingreso($socio), [
            'Idempotency-Key' => 'm02-reing-001',
        ])->assertCreated();

        $intervaloId = (int) $r->json('data.intervalo_id');
        $this->assertSame(2, (int) $r->json('data.vigencia_version'));
        $this->assertSame('2024-07-01', $r->json('data.fecha_habilitacion_beneficios'));

        $intervalos = DB::table('socio_afiliacion_vigencias')
            ->where('socio_id', $socio->id)
            ->orderBy('desde')
            ->get();
        $this->assertCount(2, $intervalos);
        $this->assertSame('2020-01-01', $intervalos[0]->desde);
        $this->assertSame('2023-06-01', $intervalos[0]->hasta_exclusivo);
        $this->assertSame('2024-01-01', $intervalos[1]->desde);
        $this->assertNull($intervalos[1]->hasta_exclusivo);
        $this->assertSame('DIR-REING-2024-0001', $intervalos[1]->resolucion_ref);

        $svc = $this->app->make(M02ConsultaAfiliacionService::class);
        $socioFresh = $socio->fresh();
        $this->assertSame('VIGENTE_ACREDITADA', $svc->vigenciaEnFecha($socioFresh, '2023-05-15')['codigo']);
        $this->assertSame('CESE_ANTERIOR', $svc->vigenciaEnFecha($socioFresh, '2023-12-31')['codigo']);
        $this->assertSame('CARENCIA', $svc->vigenciaEnFecha($socioFresh, '2024-06-30')['codigo']);
        $this->assertSame('VIGENTE_ACREDITADA', $svc->vigenciaEnFecha($socioFresh, '2024-07-01')['codigo']);

        unset($intervaloId);
    }

    #[Test]
    public function soc05_reingreso_idempotente_y_conflicto_identidad(): void
    {
        $socio = $this->socioCesadoParaReingreso();
        Sanctum::actingAs($this->directorio);

        $headers = ['Idempotency-Key' => 'm02-reing-idem'];
        $p = $this->payloadReingreso($socio);
        $a = $this->postJson("/api/directorio/socios/{$socio->id}/reingreso", $p, $headers)->assertCreated();
        $b = $this->postJson("/api/directorio/socios/{$socio->id}/reingreso", $p, $headers)->assertOk();
        $this->assertSame($a->json('data.intervalo_id'), $b->json('data.intervalo_id'));
        $this->assertTrue($b->json('meta.idempotente'));

        $pMal = $p;
        $pMal['run_cotejo'] = '16.012.345-1';
        $this->postJson("/api/directorio/socios/{$socio->id}/reingreso", $pMal, [
            'Idempotency-Key' => 'm02-reing-otro',
        ])->assertStatus(409)->assertJsonPath('codigo', 'IDENTIDAD_NO_COINCIDE');
    }

    #[Test]
    public function soc05_continuidad_sin_antecedentes_revision_requerida(): void
    {
        Config::set('bienestar.m02.reingreso_carencia_modo', 'continuidad_acreditada');
        Config::set('bienestar.m02.reingreso_exige_historia_certificada', true);

        $socio = $this->socioCesadoParaReingreso();
        DB::table('m02_vigencias_certificadas')->where('socio_id', $socio->id)->update([
            'certificado_historico' => false,
        ]);

        Sanctum::actingAs($this->directorio);
        $this->postJson("/api/directorio/socios/{$socio->id}/reingreso", $this->payloadReingreso($socio), [
            'Idempotency-Key' => 'rev-req',
        ])->assertStatus(409)->assertJsonPath('codigo', 'REVISION_REQUERIDA');
    }

}