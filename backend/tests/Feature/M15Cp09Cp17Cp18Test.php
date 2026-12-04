<?php

namespace Tests\Feature;

use App\Jobs\GenerarReporteCartolaSocioJob;
use App\Models\M15EntregaCorreo;
use App\Models\M15EventoPendiente;
use App\Models\M15Notificacion;
use App\Models\ReporteSocioSolicitud;
use App\Models\Socio;
use App\Models\User;
use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
use App\Services\M15\M15CartolaReporteListoAvisoService;
use App\Services\M15\M15ProyeccionNotificacionService;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BaseAporteRespaldoFactory;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\M11EscenarioSynth;
use Tests\Support\NominaXlsxFactory;
use Tests\TestCase;

class M15Cp09Cp17Cp18Test extends TestCase
{
    use RefreshDatabase;

    private const PERFIL = 'PERALILLO_RRHH_SYNTH';

    private User $admin;

    private User $socioUser;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Config::set('bienestar.m15.despachar_tras_commit', true);
        Config::set('bienestar.m15.correo_prueba_habilitado', true);
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        foreach ([
            'aportes.conciliacion.confirmar',
            'aportes.conciliacion.previsualizar',
            'aportes.importacion.cargar',
            'aportes.importacion.validar',
            'aportes.importacion.confirmar',
            'aportes.base.registrar',
            'aportes.abono.registrar',
            'aportes.periodo.consultar',
        ] as $codigo) {
            M11EscenarioSynth::concederRolPermiso($politicaId, 'ADMIN_COMITE', $codigo, 'COMITE');
        }
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        $this->admin->forceFill(['email_verified_at' => now('UTC')])->save();
        $this->socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->socioUser->forceFill(['email_verified_at' => now('UTC')])->save();
        Socio::query()->updateOrCreate(
            ['user_id' => $this->socioUser->id],
            [
                'run' => '12.345.678-5',
                'fecha_ingreso' => now()->subYear()->toDateString(),
                'unidad' => 'Administración Municipal',
                'prevision' => 'fonasa',
            ],
        );
    }

    private function archivoTemporal(array $filas): UploadedFile
    {
        $ruta = sys_get_temp_dir().'/'.uniqid('nomina_', true).'.xlsx';
        NominaXlsxFactory::crear($ruta, $filas);

        return new UploadedFile(
            $ruta,
            'nomina.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    #[Test]
    public function cp09_diferencia_global_solo_aviso_administrativo(): void
    {
        Sanctum::actingAs($this->admin);
        $archivo = $this->archivoTemporal([NominaXlsxFactory::filaValida('12.345.678-5', 75_000)]);
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2025-11',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();
        $v = (int) $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'm15-cp09-conf'])->json('data.periodo_version_vigente');
        BaseAporteRespaldoFactory::guardar(9205, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 1_875_000],
        ]);
        $this->postJson('/api/directorio/aportes/periodos/2025-11/bases', [
            'version_esperada' => $v,
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9205,
        ], ['Idempotency-Key' => 'm15-cp09-base'])->assertCreated();
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2025-11')->json('data.periodo_version_vigente');
        ComprobantePrivadoFactory::guardar(5205);
        $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', [
            'version_esperada' => $v,
            'documento_id' => 5205,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2025-11-28',
            'monto_clp' => 74_000,
            'referencia' => 'ABONO-74K',
        ], ['Idempotency-Key' => 'm15-cp09-abono'])->assertCreated();
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2025-11')->json('data.periodo_version_vigente');

        $prev = $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/previsualizar', [
            'version_esperada' => $v,
        ])->assertOk();
        $this->assertSame(-1_000, $prev->json('data.diferencia_global_clp'));

        $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/confirmar', [
            'version_esperada' => $v,
            'huella' => $prev->json('data.huella'),
        ], ['Idempotency-Key' => 'm15-cp09-conc'])->assertCreated();

        Artisan::call('m15:recuperar-eventos-pendientes', ['--sync' => true]);
        $eventos = M15EventoPendiente::query()->where('tipo_evento', 'CONCILIACION_DIFERENCIA_GLOBAL')->get();
        $this->assertGreaterThan(0, $eventos->count());
        foreach ($eventos as $ev) {
            $payload = $ev->payload ?? [];
            $this->assertArrayNotHasKey('socios', $payload);
            $this->assertArrayNotHasKey('brecha_clp', $payload);
            $this->assertSame('directorio', $payload['contexto'] ?? null);
        }
        $this->assertSame(0, M15Notificacion::query()->where('destinatario_id', $this->socioUser->id)->where('codigo_evento', 'CONCILIACION_DIFERENCIA_GLOBAL')->count());
        Sanctum::actingAs($this->admin);
        $avisos = $this->getJson('/api/directorio/notificaciones')->assertOk()->json('data');
        $conc = array_values(array_filter($avisos, fn ($a) => ($a['codigo_evento'] ?? '') === 'CONCILIACION_DIFERENCIA_GLOBAL'));
        $this->assertNotEmpty($conc);
        $this->assertTrue($conc[0]['destino']['disponible'] ?? false);
        $this->assertStringContainsString('/directorio/aportes/periodos/2025-11', (string) ($conc[0]['destino']['path'] ?? ''));
    }

    #[Test]
    public function cp09_sin_diferencia_global_no_emite_aviso(): void
    {
        Sanctum::actingAs($this->admin);
        $archivo = $this->archivoTemporal([NominaXlsxFactory::filaValida('12.345.678-5', 15_000)]);
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2025-12',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();
        $v = (int) $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'm15-cp09b-conf'])->json('data.periodo_version_vigente');
        BaseAporteRespaldoFactory::guardar(9206, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 375_000],
        ]);
        $this->postJson('/api/directorio/aportes/periodos/2025-12/bases', [
            'version_esperada' => $v,
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9206,
        ], ['Idempotency-Key' => 'm15-cp09b-base'])->assertCreated();
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2025-12')->json('data.periodo_version_vigente');
        ComprobantePrivadoFactory::guardar(5206);
        $this->postJson('/api/directorio/aportes/periodos/2025-12/abonos', [
            'version_esperada' => $v,
            'documento_id' => 5206,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2025-12-28',
            'monto_clp' => 15_000,
            'referencia' => 'ABONO-15K',
        ], ['Idempotency-Key' => 'm15-cp09b-abono'])->assertCreated();
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2025-12')->json('data.periodo_version_vigente');
        $prev = $this->postJson('/api/directorio/aportes/periodos/2025-12/conciliaciones/previsualizar', [
            'version_esperada' => $v,
        ])->assertOk();
        $this->assertSame(0, $prev->json('data.diferencia_global_clp'));
        $this->postJson('/api/directorio/aportes/periodos/2025-12/conciliaciones/confirmar', [
            'version_esperada' => $v,
            'huella' => $prev->json('data.huella'),
        ], ['Idempotency-Key' => 'm15-cp09b-conc'])->assertCreated();
        $this->assertSame(0, M15EventoPendiente::query()->where('tipo_evento', 'CONCILIACION_DIFERENCIA_GLOBAL')->count());
    }

    #[Test]
    public function cp17_export_listo_enlace_portal_sin_token_ni_adjunto(): void
    {
        Sanctum::actingAs($this->socioUser);
        $revSalud = $this->getJson('/api/socio/cartola/resumen?anio='.now()->year)->json('data.revision_cartola') ?? 0;
        $revAportes = $this->getJson('/api/socio/cartola/aportes?anio='.now()->year.'&page=1')->json('meta.revision_cartola') ?? 0;
        $reporteId = $this->postJson('/api/socio/reportes', [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => (int) now()->format('Y'),
            'secciones' => ['salud'],
            'revision_cartola' => $revSalud,
            'revision_cartola_aportes' => $revAportes,
        ], ['Idempotency-Key' => 'm15-cp17-xlsx'])->assertCreated()->json('data.reporte_id');

        $solicitud = ReporteSocioSolicitud::query()->where('public_id', $reporteId)->firstOrFail();
        (new GenerarReporteCartolaSocioJob($solicitud->id))->handle(
            app(\App\Services\M13\GenerarXlsxCartolaSocioService::class),
            app(\App\Services\M13\ReporteCartolaSocioRevisionService::class),
            app(\App\Services\M13\M13ReporteAuditoriaRegistro::class),
            app(M15CartolaReporteListoAvisoService::class),
        );

        $evento = M15EventoPendiente::query()->where('tipo_evento', 'REPORTE_CARTOLA_LISTO')->firstOrFail();
        $payload = json_encode($evento->payload ?? [], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('token', strtolower($payload));
        $this->assertStringNotContainsString('archivo_ruta', $payload);

        app(M15ProyeccionNotificacionService::class)->procesarEvento($evento->evento_id);
        Config::set('bienestar.m15.correo_simulacion_modo', 'aceptar');
        Artisan::call('m15:procesar-entregas-correo');

        $notif = M15Notificacion::query()
            ->where('destinatario_id', $this->socioUser->id)
            ->where('codigo_evento', 'REPORTE_CARTOLA_LISTO')
            ->firstOrFail();
        $dest = app(\App\Services\M15\M15DestinoAutorizadoResolver::class)->resolver(
            $this->socioUser,
            $notif->destino_ruta,
            $notif->destino_ref,
        );
        $this->assertTrue($dest['disponible']);
        $this->assertSame('/socio/cartola', $dest['path']);

        Sanctum::actingAs($this->socioUser);
        $lista = $this->getJson('/api/socio/notificaciones')->assertOk()->json('data');
        $this->assertNotEmpty($lista);
        $this->assertSame('/socio/cartola', $lista[0]['destino']['path'] ?? null);
        $notifId = M15Notificacion::query()->where('codigo_evento', 'REPORTE_CARTOLA_LISTO')->value('id');
        $this->assertNotNull($notifId);
        $this->assertNotNull(M15EntregaCorreo::query()->where('notificacion_id', $notifId)->first());
    }

    #[Test]
    public function cp17_recuperacion_m01_sin_registros_m15_con_tokens(): void
    {
        Config::set('bienestar.m01.recuperacion_procesar_inline', true);
        $antes = M15EventoPendiente::query()->count();
        $this->postJson('/api/auth/recuperaciones', ['email' => 'elena.vargas@ejemplo.cl'])->assertStatus(202);
        $this->assertSame($antes, M15EventoPendiente::query()->count());
        foreach (M15EventoPendiente::query()->cursor() as $ev) {
            $raw = json_encode($ev->payload ?? [], JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('recuperacion', strtolower($raw));
            $this->assertStringNotContainsString('token', strtolower($raw));
        }
    }
}