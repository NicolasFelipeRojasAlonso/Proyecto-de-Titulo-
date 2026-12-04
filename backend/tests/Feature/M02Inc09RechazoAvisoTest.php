<?php

namespace Tests\Feature;

use App\Enums\EstadoIncorporacion;
use App\Models\CargaFamiliar;
use App\Models\IncorporacionHistorial;
use App\Models\M15EntregaCorreo;
use App\Models\M15EventoPendiente;
use App\Models\M15Notificacion;
use App\Models\Socio;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M02Inc09RechazoAvisoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('bienestar.m15.correo_prueba_habilitado', true);
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        $this->admin->forceFill(['email_verified_at' => now('UTC')])->save();
    }

    private function postulante(): User
    {
        $u = User::query()->where('email', 'maria.rechazo@ejemplo.cl')->firstOrFail();
        $u->forceFill(['email_verified_at' => now('UTC')])->save();

        return $u->fresh();
    }

    private function enviarIncorporacion(User $postulante): string
    {
        Sanctum::actingAs($postulante);

        return $this->postJson('/api/socio/incorporacion', [
            'nombre' => 'María Contreras Demo',
            'run' => '15.678.901-1',
            'grado' => 'Administrativo grado 10',
            'calidad_contractual' => 'contrata',
            'acepta_descuento_4' => true,
            'cargas' => [['nombre' => 'Ana Demo', 'run' => '18.765.432-7']],
        ])->assertCreated()->json('data.id');
    }

    #[Test]
    public function inc09_rechazo_aviso_correo_reintento_y_consulta_sin_socio(): void
    {
        $causal = 'No cumple antigüedad mínima municipal';
        $postulante = $this->postulante();
        $folio = $this->enviarIncorporacion($postulante);
        $solicitudId = (int) SolicitudIncorporacion::query()->where('folio', $folio)->value('id');

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/incorporaciones/{$folio}/rechazar", [
            'causal' => $causal,
        ])->assertOk()
            ->assertJsonPath('data.estado', 'rechazada')
            ->assertJsonPath('data.observacion_resolucion', $causal);

        $this->assertSame(EstadoIncorporacion::Rechazada, SolicitudIncorporacion::query()->where('folio', $folio)->first()->estado);
        $this->assertSame(
            1,
            IncorporacionHistorial::query()->where('solicitud_incorporacion_id', $solicitudId)->where('accion', 'rechazada')->count(),
        );
        $this->assertNull(Socio::query()->where('user_id', $postulante->id)->first());
        $this->assertSame(0, CargaFamiliar::query()->whereHas('socio', fn ($q) => $q->where('user_id', $postulante->id))->count());

        $eventoId = hash('sha256', 'M15|INCORPORACION_RECHAZADA|solicitud:'.$solicitudId);
        $this->assertSame(1, M15EventoPendiente::query()->where('evento_id', $eventoId)->count());
        $this->assertSame(1, M15Notificacion::query()->where('evento_id', $eventoId)->count());
        $this->assertSame(1, M15EntregaCorreo::query()->count());

        Config::set('bienestar.m15.correo_simulacion_modo', 'fallo_transitorio');
        Artisan::call('m15:procesar-entregas-correo');
        $entrega = M15EntregaCorreo::query()->firstOrFail();
        $this->assertSame('REINTENTO', $entrega->estado);

        Config::set('bienestar.m15.correo_simulacion_modo', 'aceptar');
        Artisan::call('m15:procesar-entregas-correo');
        $entrega->refresh();
        $this->assertSame('ACEPTADA_PROVEEDOR', $entrega->estado);
        $this->assertSame(1, M15EntregaCorreo::query()->count());
        $this->assertSame(1, M15Notificacion::query()->where('codigo_evento', 'INCORPORACION_RECHAZADA')->count());

        $this->postJson("/api/directorio/incorporaciones/{$folio}/rechazar", [
            'causal' => 'Segundo rechazo inválido',
        ])->assertStatus(422);

        Sanctum::actingAs($postulante);
        $this->getJson('/api/socio/incorporacion')->assertOk()
            ->assertJsonPath('solicitud.estado', 'rechazada')
            ->assertJsonPath('solicitud.observacion_resolucion', $causal);
        $this->getJson("/api/socio/comprobantes/incorporacion/{$folio}")->assertOk()
            ->assertJsonPath('data.estado', 'rechazada')
            ->assertJsonPath('data.causal', $causal);

        $avisos = $this->getJson('/api/socio/notificaciones')->assertOk()->json('data');
        $this->assertCount(1, $avisos);
        $this->assertSame('INCORPORACION_RECHAZADA', M15Notificacion::query()->value('codigo_evento'));
    }
}