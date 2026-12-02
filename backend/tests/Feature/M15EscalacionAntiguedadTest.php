<?php

namespace Tests\Feature;

use App\Enums\EstadoOcupacionDirectiva;
use App\Enums\EstadoSolicitud;
use App\Models\M12BitacoraEvento;
use App\Models\M15EscalacionEmitida;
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
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M15EscalacionAntiguedadTest extends TestCase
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
    public function cp16_tarea_atrasada_solo_nivel_vigente_mas_alto(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-01 12:00:00', 'America/Santiago'));
        $socio = Socio::query()->firstOrFail();
        $s = $this->crearSaludPendiente($socio, Carbon::parse('2026-06-01 12:00:00', 'America/Santiago'));
        Artisan::call('m15:evaluar-escalaciones-antiguedad');
        $this->assertSame(1, M15EscalacionEmitida::query()->where('entidad_id', $s->id)->where('estado', 'EMITIDA')->count());
        $em = M15EscalacionEmitida::query()->where('entidad_id', $s->id)->firstOrFail();
        $this->assertSame('REZAGO', $em->nivel);
        Artisan::call('m15:evaluar-escalaciones-antiguedad');
        $this->assertSame(1, M15EscalacionEmitida::query()->where('entidad_id', $s->id)->where('estado', 'EMITIDA')->count());
    }

    #[Test]
    public function emite_aviso_directorio_y_registra_m12(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-20 12:00:00', 'America/Santiago'));
        $socio = Socio::query()->firstOrFail();
        $s = $this->crearSaludPendiente($socio, Carbon::parse('2026-06-01 12:00:00', 'America/Santiago'));
        Artisan::call('m15:evaluar-escalaciones-antiguedad');
        Sanctum::actingAs($this->admin);
        $avisos = $this->getJson('/api/directorio/notificaciones')->assertOk()->json('data');
        $this->assertCount(1, $avisos);
        $this->assertStringContainsString($s->folio, $avisos[0]['titulo']);
        $this->assertTrue(M12BitacoraEvento::query()->where('accion', 'ESCALACION_ANTIGUEDAD_EMITIDA')->exists());
        $this->assertSame(1, M15Notificacion::query()->where('contexto', 'directorio')->count());
    }

    #[Test]
    public function cancela_aviso_si_expediente_se_resuelve(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-20 12:00:00', 'America/Santiago'));
        $socio = Socio::query()->firstOrFail();
        $s = $this->crearSaludPendiente($socio, Carbon::parse('2026-06-01 12:00:00', 'America/Santiago'));
        Artisan::call('m15:evaluar-escalaciones-antiguedad');
        $s->estado = EstadoSolicitud::Aprobada;
        $s->save();
        app(\App\Services\M15\M15EscalacionAntiguedadService::class)->revalidarYCancelar();
        Sanctum::actingAs($this->admin);
        $this->assertEmpty($this->getJson('/api/directorio/notificaciones')->json('data'));
        $this->assertTrue(M12BitacoraEvento::query()->where('accion', 'ESCALACION_ANTIGUEDAD_CANCELADA')->exists());
    }

    #[Test]
    public function nueva_version_m14_mismo_nivel_no_duplica(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-21 12:00:00', 'America/Santiago'));
        $socio = Socio::query()->firstOrFail();
        $s = $this->crearSaludPendiente($socio, Carbon::parse('2026-06-01 12:00:00', 'America/Santiago'));
        $reglaId = DB::table('reglas_configuracion')->insertGetId([
            'codigo' => 'ALERTAS_ANTIGUEDAD_RF20_SYNTH',
            'clase' => 'POLITICA',
            'esquema_codigo' => 'ALERTAS_RF20',
            'revision_agenda' => 0,
            'creado_at' => now(),
        ]);
        $v1 = DB::table('configuracion_versiones')->insertGetId([
            'regla_id' => $reglaId,
            'numero' => 1,
            'estado' => 'PUBLICADA',
            'revision' => 1,
            'datos' => json_encode(['umbrales' => config('bienestar.m15.umbrales_sinteticos')]),
            'created_at' => now(),
            'updated_at' => now(),
            'publicado_at' => now(),
        ]);
        Config::set('bienestar.m15.usar_m14_si_publicada', true);
        Artisan::call('m15:evaluar-escalaciones-antiguedad');
        DB::table('configuracion_versiones')->insert([
            'regla_id' => $reglaId,
            'numero' => 2,
            'estado' => 'PUBLICADA',
            'revision' => 1,
            'datos' => json_encode(['umbrales' => config('bienestar.m15.umbrales_sinteticos'), 'nota' => 'v2']),
            'created_at' => now(),
            'updated_at' => now(),
            'publicado_at' => now(),
        ]);
        DB::table('configuracion_versiones')->where('id', $v1)->update(['estado' => 'OBSOLETA']);
        Artisan::call('m15:evaluar-escalaciones-antiguedad');
        $this->assertSame(1, M15EscalacionEmitida::query()->where('entidad_id', $s->id)->where('nivel', 'ATENCION')->count());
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