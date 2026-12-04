<?php

namespace Tests\Feature;

use App\Enums\EstadoOcupacionDirectiva;
use App\Enums\EstadoSolicitud;
use App\Models\BeneficioSolicitud;
use App\Models\BeneficioSolicitudHistorial;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Models\SolicitudHistorial;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M05NacimientoEscenario;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M15AntiguedadBandejaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $politicaId;

    protected function setUp(): void
    {
        Carbon::setTestNow();
        parent::setUp();
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $this->politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($this->politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(
            1,
            'directorio@peralillo.demo',
            'ADMIN_COMITE',
            EstadoOcupacionDirectiva::Habilitado,
            '2020-01-01 00:00:00',
        )['user'];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function cp01_nivel_en_limite_dia_9_y_dia_10(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-20 12:00:00', 'America/Santiago'));
        $socio = Socio::query()->firstOrFail();
        $s9 = $this->crearSaludPendiente($socio, Carbon::parse('2026-06-11 10:00:00', 'America/Santiago'));
        $s10 = $this->crearSaludPendiente($socio, Carbon::parse('2026-06-10 10:00:00', 'America/Santiago'));
        Sanctum::actingAs($this->admin);
        $res = $this->getJson('/api/directorio/alertas/antiguedad')->assertOk();
        $map = collect($res->json('data'))->keyBy('folio');
        $this->assertNull($map[$s9->folio]['nivel']);
        $this->assertSame('SEGUIMIENTO', $map[$s10->folio]['nivel']);
        Carbon::setTestNow();
    }

    #[Test]
    public function cp02_umbrales_19_20_30_y_31(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-01 12:00:00', 'America/Santiago'));
        $socio = Socio::query()->firstOrFail();
        $s19 = $this->crearSaludPendiente($socio, Carbon::parse('2026-06-12 12:00:00', 'America/Santiago'));
        $s20 = $this->crearSaludPendiente($socio, Carbon::parse('2026-06-11 12:00:00', 'America/Santiago'));
        $s30 = $this->crearSaludPendiente($socio, Carbon::parse('2026-06-02 12:00:00', 'America/Santiago'));
        $s31 = $this->crearSaludPendiente($socio, Carbon::parse('2026-05-31 12:00:00', 'America/Santiago'));
        Sanctum::actingAs($this->admin);
        $map = collect($this->getJson('/api/directorio/alertas/antiguedad')->json('data'))->keyBy('folio');
        $this->assertSame('SEGUIMIENTO', $map[$s19->folio]['nivel']);
        $this->assertSame('ATENCION', $map[$s20->folio]['nivel']);
        $this->assertSame('ATENCION', $map[$s30->folio]['nivel']);
        $this->assertSame('REZAGO', $map[$s31->folio]['nivel']);
        Carbon::setTestNow();
    }

    #[Test]
    public function cp03_medianoche_santiago_un_dia_civil(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-11 00:30:00', 'America/Santiago'));
        $socio = Socio::query()->firstOrFail();
        $s = $this->crearSaludPendiente($socio, Carbon::parse('2026-06-10 23:50:00', 'UTC'));
        Sanctum::actingAs($this->admin);
        $dias = collect($this->getJson('/api/directorio/alertas/antiguedad')->json('data'))
            ->firstWhere('folio', $s->folio)['dias_pendientes'];
        $this->assertSame(1, $dias);
        Carbon::setTestNow();
    }

    #[Test]
    public function cp04_observada_excluida_y_reenvio_nuevo_ciclo(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-20', 'America/Santiago'));
        $socio = Socio::query()->firstOrFail();
        $s = $this->crearSaludPendiente($socio, Carbon::parse('2026-01-01', 'America/Santiago'));
        $s->estado = EstadoSolicitud::Observada;
        $s->save();
        Sanctum::actingAs($this->admin);
        $this->assertEmpty($this->getJson('/api/directorio/alertas/antiguedad')->json('data'));

        SolicitudHistorial::query()->create([
            'solicitud_id' => $s->id,
            'user_id' => $socio->user_id,
            'accion' => 'reenviada',
            'detalle' => 'Corrección',
            'created_at' => Carbon::parse('2026-06-15 12:00:00', 'America/Santiago'),
        ]);
        $s->estado = EstadoSolicitud::Pendiente;
        $s->save();
        $nivel = collect($this->getJson('/api/directorio/alertas/antiguedad')->json('data'))
            ->firstWhere('folio', $s->folio);
        $this->assertSame(5, $nivel['dias_pendientes']);
        Carbon::setTestNow();
    }

    #[Test]
    public function cp05_rezago_no_altera_estado_origen(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-01', 'America/Santiago'));
        $socio = Socio::query()->firstOrFail();
        $s = $this->crearSaludPendiente($socio, Carbon::parse('2026-05-01', 'America/Santiago'));
        Sanctum::actingAs($this->admin);
        $fila = collect($this->getJson('/api/directorio/alertas/antiguedad')->json('data'))->firstWhere('folio', $s->folio);
        $this->assertSame('REZAGO', $fila['nivel']);
        $s->refresh();
        $this->assertSame(EstadoSolicitud::Pendiente, $s->estado);
        Carbon::setTestNow();
    }

    #[Test]
    public function cp06_sin_politica_solo_dias(): void
    {
        Config::set('bienestar.m15.umbrales_sinteticos_habilitados', false);
        Config::set('bienestar.m15.usar_m14_si_publicada', false);
        Carbon::setTestNow(Carbon::parse('2026-06-20', 'America/Santiago'));
        $socio = Socio::query()->firstOrFail();
        $s = $this->crearSaludPendiente($socio, Carbon::parse('2026-06-01 12:00:00', 'America/Santiago'));
        Sanctum::actingAs($this->admin);
        $fila = collect($this->getJson('/api/directorio/alertas/antiguedad')->json('data'))->firstWhere('folio', $s->folio);
        $this->assertSame(19, $fila['dias_pendientes']);
        $this->assertNull($fila['nivel']);
        $this->assertFalse($this->getJson('/api/directorio/alertas/antiguedad')->json('meta.politica_antiguedad_vigente'));
        Carbon::setTestNow();
    }

    #[Test]
    public function beneficios_en_revision_conservan_antiguedad(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $socio = Socio::query()->where('user_id', $socioUser->id)->firstOrFail();
        $socio->update(['fecha_habilitacion_beneficios' => now()->subYear()->toDateString()]);
        $socio->cargasFamiliares()->create(['nombre' => 'H', 'run' => '11.111.111-1', 'estado' => 'vigente']);
        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $socioUser, $socio);
        Carbon::setTestNow(Carbon::parse('2026-06-21', 'America/Santiago'));
        $ben = BeneficioSolicitud::query()->findOrFail($ctx['solicitud_id']);
        $envio = BeneficioSolicitudHistorial::query()->where('solicitud_id', $ben->id)->where('accion', 'enviada')->first();
        if ($envio === null) {
            $envio = BeneficioSolicitudHistorial::query()->create([
                'solicitud_id' => $ben->id,
                'actor_id' => $socioUser->id,
                'accion' => 'enviada',
                'detalle_interno' => 'demo',
                'mensaje_socio' => null,
                'revision_expediente' => 1,
                'created_at' => Carbon::parse('2026-06-01 12:00:00', 'America/Santiago'),
            ]);
        } else {
            $envio->created_at = Carbon::parse('2026-06-01 12:00:00', 'America/Santiago');
            $envio->save();
        }
        $ben->estado = 'EN_REVISION';
        $ben->en_revision_at = Carbon::parse('2026-06-20', 'America/Santiago');
        $ben->save();
        Sanctum::actingAs($this->admin);
        $fila = collect($this->getJson('/api/directorio/alertas/antiguedad?tipo=BENEFICIO')->json('data'))->first();
        $this->assertSame(20, $fila['dias_pendientes']);
        $this->assertSame('ATENCION', $fila['nivel']);
        Carbon::setTestNow();
    }

    #[Test]
    public function sin_permiso_403_y_revisor_sin_alcance(): void
    {
        M11EscenarioSynth::vincularRolCupo($this->politicaId, 2, 'FUNCIONAL_REF');
        $revisor = M11EscenarioSynth::ocuparCupo(
            2,
            'revisor.sin.alerta@ejemplo.cl',
            'FUNCIONAL_REF',
            EstadoOcupacionDirectiva::Habilitado,
            '2020-01-01 00:00:00',
        )['user'];
        Sanctum::actingAs($revisor);
        $this->getJson('/api/directorio/alertas/antiguedad')->assertForbidden();

        M11EscenarioSynth::concederRolPermiso($this->politicaId, 'FUNCIONAL_REF', 'notificaciones.alerta.consultar', 'COMITE');
        Sanctum::actingAs($revisor);
        $this->getJson('/api/directorio/alertas/antiguedad')->assertOk()->assertJsonPath('meta.total_expedientes', 0);
    }

    private function crearSaludPendiente(Socio $socio, Carbon $inicioCiclo): Solicitud
    {
        $folio = 'SAL-'.uniqid();
        $s = Solicitud::query()->create([
            'socio_id' => $socio->id,
            'folio' => $folio,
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
            'created_at' => $inicioCiclo,
        ]);

        return $s;
    }
}