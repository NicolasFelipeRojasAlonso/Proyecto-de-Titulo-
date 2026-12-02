<?php

namespace Tests\Feature;

use App\Models\M15EventoPendiente;
use App\Models\M15Notificacion;
use App\Models\M09OrdenPago;
use App\Models\Socio;
use App\Models\User;
use App\Services\M12\M12BitacoraEscritor;
use App\Services\M15\M15ProyeccionNotificacionService;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\M05NacimientoEscenario;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M15NotificacionFlujoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $socioUser;

    private Socio $socio;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        M11EscenarioSynth::evidenciaActoPolitica(100);

        $this->socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->socio = Socio::query()->where('user_id', $this->socioUser->id)->firstOrFail();
        $this->socio->update(['fecha_habilitacion_beneficios' => now()->subYear()->toDateString()]);
        $this->socio->cargasFamiliares()->create([
            'nombre' => 'Hija Demo',
            'run' => '22.222.222-2',
            'estado' => 'vigente',
        ]);
    }

    private function resolverYAprobar(): array
    {
        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $this->socioUser, $this->socio);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/tomar", [
            'revision_expediente_esperada' => $ctx['revision_expediente'],
        ]);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => $ctx['revision_expediente'],
            'causal' => 'Acta sintética de prueba',
            'mensaje_socio' => 'Beneficio aprobado por Comité.',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm15-apr-'.uniqid()]);

        return $ctx;
    }

    private function acreditarPago(int $solicitudId): int
    {
        $entregaId = (int) \App\Models\M09EntregaBeneficio::query()
            ->where('beneficio_solicitud_id', $solicitudId)
            ->value('id');
        $this->postJson("/api/directorio/finanzas/entregas/{$entregaId}/recibir", [], ['Idempotency-Key' => 'm15-rec']);
        $ordenId = (int) M09OrdenPago::query()->value('id');
        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/visar", ['revision_esperada' => 1], ['Idempotency-Key' => 'm15-vis']);
        ComprobantePrivadoFactory::guardar(9101);
        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-M15-80000',
            'fecha_pago_efectiva' => '2026-06-20',
            'comprobante_documento_id' => 9101,
        ], ['Idempotency-Key' => 'm15-reg']);

        return $ordenId;
    }

    #[Test]
    public function cp10_rollback_sin_evento_ni_aviso(): void
    {
        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $this->socioUser, $this->socio);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/tomar", [
            'revision_expediente_esperada' => $ctx['revision_expediente'],
        ]);
        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        try {
            $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/resolver", [
                'decision' => 'aprobar',
                'revision_expediente_esperada' => $ctx['revision_expediente'],
                'causal' => 'Acta sintética de prueba',
                'mensaje_socio' => 'Beneficio aprobado.',
                'evidencia_id' => 100,
            ], ['Idempotency-Key' => 'm15-roll'])->assertStatus(500);
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }
        $this->assertSame(0, M15EventoPendiente::query()->count());
        $this->assertSame(0, M15Notificacion::query()->count());
    }

    #[Test]
    public function cp11_recuperacion_evento_pendiente_sin_cola(): void
    {
        Config::set('bienestar.m15.despachar_tras_commit', false);
        $ctx = $this->resolverYAprobar();
        $this->assertSame(1, M15EventoPendiente::query()->where('estado', 'PENDIENTE')->count());
        $this->assertSame(0, M15Notificacion::query()->count());

        Artisan::call('m15:recuperar-eventos-pendientes', ['--sync' => true]);

        $this->assertSame(1, M15Notificacion::query()->where('codigo_evento', 'BENEFICIO_RESUELTO')->count());
        $this->assertSame('CONSUMIDO', M15EventoPendiente::query()->value('estado'));
        Config::set('bienestar.m15.despachar_tras_commit', true);
    }

    #[Test]
    public function cp12_dedup_proyeccion_doble(): void
    {
        $ctx = $this->resolverYAprobar();
        $eventoId = hash('sha256', 'M15|BENEFICIO_RESUELTO|solicitud:'.$ctx['solicitud_id'].'|rev:'.$ctx['revision_expediente']);
        $proy = app(M15ProyeccionNotificacionService::class);
        $proy->procesarEvento($eventoId);
        $proy->procesarEvento($eventoId);
        $this->assertSame(1, M15Notificacion::query()->where('evento_id', $eventoId)->count());
    }

    #[Test]
    public function flujo_resuelto_y_pago_generan_dos_avisos(): void
    {
        $ctx = $this->resolverYAprobar();
        $this->acreditarPago((int) $ctx['solicitud_id']);

        Sanctum::actingAs($this->socioUser);
        $list = $this->getJson('/api/socio/notificaciones')->assertOk();
        $this->assertSame(2, $list->json('meta.sin_leer'));
        $titulos = collect($list->json('data'))->pluck('titulo')->all();
        $this->assertContains('Tu beneficio fue resuelto', $titulos);
        $this->assertContains('Se actualizó el estado de tu pago', $titulos);
    }

    #[Test]
    public function cp08_otro_socio_no_ve_avisos_ajenos(): void
    {
        $ctx = $this->resolverYAprobar();
        $otro = User::query()->where('email', 'nuevo.socio@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($otro);
        $list = $this->getJson('/api/socio/notificaciones')->assertOk();
        $this->assertSame(0, $list->json('meta.sin_leer'));
        $n = M15Notificacion::query()->first();
        $this->patchJson('/api/socio/notificaciones/'.$n->public_id.'/lectura')->assertNotFound();
    }

    #[Test]
    public function cp15_marcar_leido_y_lote_con_corte(): void
    {
        $ctx = $this->resolverYAprobar();
        $this->acreditarPago((int) $ctx['solicitud_id']);
        Sanctum::actingAs($this->socioUser);
        $items = $this->getJson('/api/socio/notificaciones')->json('data');
        $primero = $items[0]['id'];
        $t1 = $this->patchJson("/api/socio/notificaciones/{$primero}/lectura")->assertOk()->json('data.leida_at');
        $t2 = $this->patchJson("/api/socio/notificaciones/{$primero}/lectura")->assertOk()->json('data.leida_at');
        $this->assertSame($t1, $t2);

        $this->postJson('/api/socio/notificaciones/lecturas', [], ['Idempotency-Key' => 'm15-todas'])
            ->assertOk();
        $this->assertSame(0, $this->getJson('/api/socio/notificaciones')->json('meta.sin_leer'));
    }

    #[Test]
    public function cp14_perdida_acceso_oculta_destino(): void
    {
        $ctx = $this->resolverYAprobar();
        Sanctum::actingAs($this->socioUser);
        $n = M15Notificacion::query()->where('codigo_evento', 'BENEFICIO_RESUELTO')->firstOrFail();
        \App\Models\BeneficioSolicitud::query()->where('id', $ctx['solicitud_id'])->update(['estado' => 'BORRADOR']);
        $list = $this->getJson('/api/socio/notificaciones')->assertOk();
        $this->assertSame(0, $list->json('meta.sin_leer'));
        $this->patchJson('/api/socio/notificaciones/'.$n->public_id.'/lectura')->assertNotFound();
    }
}