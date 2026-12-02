<?php

namespace Tests\Feature;

use App\Enums\EstadoOcupacionDirectiva;
use App\Enums\EstadoSolicitud;
use App\Models\M15EntregaCorreo;
use App\Models\M15Notificacion;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Models\SolicitudHistorial;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M15CorreoEntregaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        Carbon::setTestNow();
        parent::setUp();
        Config::set('bienestar.m15.correo_prueba_habilitado', true);
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(
            1,
            'directorio@peralillo.demo',
            'ADMIN_COMITE',
            EstadoOcupacionDirectiva::Habilitado,
            '2020-01-01 00:00:00',
        )['user'];
        $this->admin->forceFill(['email_verified_at' => now('UTC')])->save();
    }

    #[Test]
    public function aceptacion_proveedor_y_aviso_portal_intacto(): void
    {
        Config::set('bienestar.m15.correo_simulacion_modo', 'aceptar');
        $this->crearEscalacion();
        $entrega = M15EntregaCorreo::query()->firstOrFail();
        $this->assertSame('PENDIENTE', $entrega->estado);
        Artisan::call('m15:procesar-entregas-correo');
        $entrega->refresh();
        $this->assertSame('ACEPTADA_PROVEEDOR', $entrega->estado);
        Sanctum::actingAs($this->admin);
        $this->assertNotEmpty($this->getJson('/api/directorio/notificaciones')->json('data'));
    }

    #[Test]
    public function fallo_transitorio_permite_reintento_si_proveedor_rechaza(): void
    {
        Config::set('bienestar.m15.correo_simulacion_modo', 'fallo_transitorio');
        $this->crearEscalacion();
        Artisan::call('m15:procesar-entregas-correo');
        $entrega = M15EntregaCorreo::query()->firstOrFail();
        $this->assertSame('REINTENTO', $entrega->estado);
        Config::set('bienestar.m15.correo_simulacion_modo', 'aceptar');
        Artisan::call('m15:procesar-entregas-correo');
        $entrega->refresh();
        $this->assertSame('ACEPTADA_PROVEEDOR', $entrega->estado);
    }

    #[Test]
    public function respuesta_perdida_queda_incierta_sin_reenvio_automatico(): void
    {
        Config::set('bienestar.m15.correo_simulacion_modo', 'respuesta_perdida');
        $this->crearEscalacion();
        Artisan::call('m15:procesar-entregas-correo');
        $entrega = M15EntregaCorreo::query()->firstOrFail();
        $this->assertSame('INCIERTA', $entrega->estado);
        Artisan::call('m15:procesar-entregas-correo');
        $entrega->refresh();
        $this->assertSame('INCIERTA', $entrega->estado);
        $this->assertSame(1, $entrega->intentos);
    }

    #[Test]
    public function revocacion_antes_de_enviar_cancela_entrega(): void
    {
        Config::set('bienestar.m15.correo_simulacion_modo', 'aceptar');
        $this->crearEscalacion();
        $this->admin->forceFill(['email_verified_at' => null])->save();
        Artisan::call('m15:procesar-entregas-correo');
        $this->assertSame('CANCELADA', M15EntregaCorreo::query()->value('estado'));
        $this->assertSame(1, M15Notificacion::query()->whereNull('suprimida_at')->count());
    }

    private function crearEscalacion(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-21 12:00:00', 'America/Santiago'));
        $socio = Socio::query()->firstOrFail();
        $s = Solicitud::query()->create([
            'socio_id' => $socio->id,
            'folio' => 'SAL-CORREO-'.uniqid(),
            'tipo_prestacion' => 'consulta',
            'fecha_prestacion' => '2026-05-01',
            'monto_solicitado' => 35000,
            'prevision' => 'FONASA',
            'estado' => EstadoSolicitud::Pendiente,
        ]);
        SolicitudHistorial::query()->create([
            'solicitud_id' => $s->id,
            'user_id' => $socio->user_id,
            'accion' => 'creada',
            'detalle' => 'demo',
            'created_at' => Carbon::parse('2026-06-01 12:00:00', 'America/Santiago'),
        ]);
        Artisan::call('m15:evaluar-escalaciones-antiguedad');
    }
}