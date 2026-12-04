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

class M02EntregaRrhhTest extends TestCase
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

    private function socioReingresado(): Socio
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

        $this->postJson("/api/directorio/socios/{$socio->id}/reingreso", [
            'run_cotejo' => $socio->run,
            'user_id_cotejo' => (int) $socio->user_id,
            'fecha_efectiva' => '2024-01-01',
            'resolucion_ref' => 'DIR-REING-2024-0001',
            'confirmacion_resolucion' => true,
        ], ['Idempotency-Key' => 'm02-reing-rrhh'])->assertCreated();

        return $socio->fresh();
    }

    #[Test]
    public function soc07_entrega_rrhh_idempotente_sin_movimiento_caja(): void
    {
        $socio = $this->socioReingresado();
        Sanctum::actingAs($this->directorio);

        $intervaloId = (int) DB::table('socio_afiliacion_vigencias')
            ->where('socio_id', $socio->id)
            ->where('desde', '2024-01-01')
            ->value('id');

        $movAntes = DB::table('movimientos_financieros')->count();
        $cupoAntes = DB::table('cupo_movimientos')->count();

        $e1 = $this->postJson("/api/directorio/socios/{$socio->id}/entrega-rrhh", [
            'intervalo_vigencia_id' => $intervaloId,
        ], ['Idempotency-Key' => 'rrhh-env-1'])->assertCreated();

        $clave = $e1->json('data.clave_canonica');
        $this->assertSame('M02|socio:'.$socio->id.'|desde:2024-01-01|v:2', $clave);

        $e2 = $this->postJson("/api/directorio/socios/{$socio->id}/entrega-rrhh", [
            'intervalo_vigencia_id' => $intervaloId,
        ], ['Idempotency-Key' => 'rrhh-env-1'])->assertOk();
        $this->assertSame($e1->json('data.id'), $e2->json('data.id'));
        $this->assertSame(1, DB::table('m02_entrega_rrhh')->where('socio_id', $socio->id)->count());

        $entregaId = (int) $e1->json('data.id');
        $this->postJson("/api/directorio/socios/{$socio->id}/entrega-rrhh/{$entregaId}/confirmar", [
            'acuse_ref' => 'RRHH-SYNTH-ACUSE-001',
        ], ['Idempotency-Key' => 'rrhh-acu-1'])->assertOk()
            ->assertJsonPath('data.estado', 'CONFIRMADO');

        $this->assertSame($movAntes, DB::table('movimientos_financieros')->count());
        $this->assertSame($cupoAntes, DB::table('cupo_movimientos')->count());
    }
}