<?php

namespace Tests\Feature;

use App\Enums\EstadoReservaCupoSalud;
use App\Enums\EstadoSolicitud;
use App\Models\CupoMovimiento;
use App\Models\M04SaludCupoReserva;
use App\Models\M11MutacionIdempotencia;
use App\Models\M12BitacoraEvento;
use App\Models\Pago;
use App\Models\Solicitud;
use App\Models\SolicitudDocumento;
use App\Models\SolicitudHistorial;
use App\Models\User;
use App\Services\M12\M12BitacoraEscritor;
use App\Services\Reembolso\ReglasReembolso;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class M04SubsanacionReembolsoTest extends TestCase
{
    use RefreshDatabase;

    private int $evidenciaId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
        $this->evidenciaId = (int) config('bienestar.m04.pv10_evidencia_declaracion_id');
    }

    #[Test]
    public function int04_observar_liberar_reenviar_aprobar_pago_idempotente(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $otro = User::query()->where('email', 'nuevo.socio@ejemplo.cl')->firstOrFail();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        $socio = $socioUser->socio;
        $anio = (int) now()->year;

        Sanctum::actingAs($socioUser);
        $folio = $this->postJson('/api/socio/solicitudes/reembolso', $this->payloadReembolso(20_000))
            ->assertCreated()->json('data.id');
        $solicitud = Solicitud::query()->where('folio', $folio)->firstOrFail();
        $docsInicial = SolicitudDocumento::query()->where('solicitud_id', $solicitud->id)->count();
        $this->assertSame(1, (int) $solicitud->revision_expediente);

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/observar", [
            'observacion' => 'Falta detalle en la boleta adjunta.',
        ])->assertOk();

        $this->assertSame(0, M04SaludCupoReserva::query()
            ->where('solicitud_id', $solicitud->id)
            ->where('estado', EstadoReservaCupoSalud::Activa)
            ->count());

        Sanctum::actingAs($otro);
        $this->postJson("/api/socio/solicitudes/reembolso/{$folio}/reenviar", $this->payloadReenvio(25_000, 1), [
            'Idempotency-Key' => 'ajeno',
        ])->assertForbidden();

        Sanctum::actingAs($socioUser);
        $reenvio = $this->postJson("/api/socio/solicitudes/reembolso/{$folio}/reenviar", $this->payloadReenvio(25_000, 1), [
            'Idempotency-Key' => 'int04-reenvio',
        ])->assertOk()->json('data');

        $this->assertSame($folio, $reenvio['id']);
        $this->assertSame('pendiente', $reenvio['estado']);
        $this->assertSame(25_000, $reenvio['monto']);
        $this->assertSame(2, $reenvio['revision_expediente']);

        $solicitud->refresh();
        $this->assertSame(EstadoSolicitud::Pendiente, $solicitud->estado);
        $this->assertGreaterThan($docsInicial, SolicitudDocumento::query()->where('solicitud_id', $solicitud->id)->count());

        $reserva = M04SaludCupoReserva::query()
            ->where('solicitud_id', $solicitud->id)
            ->where('estado', EstadoReservaCupoSalud::Activa)
            ->firstOrFail();
        $this->assertSame(25_000, (int) $reserva->monto_reservado_clp);

        $this->postJson("/api/socio/solicitudes/reembolso/{$folio}/reenviar", $this->payloadReenvio(25_000, 1), [
            'Idempotency-Key' => 'int04-reenvio',
        ])->assertOk()->assertJsonPath('data.revision_expediente', 2);

        $this->assertSame(1, M11MutacionIdempotencia::query()->where('clave', 'int04-reenvio')->count());

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/aprobar", [
            'monto_aprobado' => 23_000,
        ])->assertOk();

        $p1 = $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
            'medio' => 'transferencia',
            'referencia' => 'TR-INT04',
            'fecha_pago' => now()->toDateString(),
            'monto' => 23_000,
        ], ['Idempotency-Key' => 'int04-pago'])->assertOk();

        $p2 = $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
            'medio' => 'transferencia',
            'referencia' => 'TR-INT04-DUP',
            'fecha_pago' => now()->toDateString(),
            'monto' => 23_000,
        ], ['Idempotency-Key' => 'int04-pago'])->assertOk();

        $this->assertSame($p1->json('data.estado'), $p2->json('data.estado'));
        $this->assertSame(1, Pago::query()->where('solicitud_id', $solicitud->id)->count());
        $this->assertSame(1, CupoMovimiento::query()->where('solicitud_id', $solicitud->id)->count());

        Sanctum::actingAs($socioUser);
        $resumen = $this->getJson('/api/socio/cartola/resumen?anio='.$anio)->assertOk()->json('data.salud');
        $this->assertSame(0, $resumen['reservado_clp']);
        $this->assertSame(23_000, $resumen['consumo_neto_clp']);

        $this->assertTrue(
            SolicitudHistorial::query()
                ->where('solicitud_id', $solicitud->id)
                ->where('accion', 'reenviada')
                ->exists(),
        );
    }

    #[Test]
    public function saldo_cambiado_y_version_obsoleta(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        $anio = (int) now()->year;

        Sanctum::actingAs($socioUser);
        $folio = $this->postJson('/api/socio/solicitudes/reembolso', $this->payloadReembolso(20_000))
            ->assertCreated()->json('data.id');

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/observar", [
            'observacion' => 'Observación de prueba de saldo.',
        ])->assertOk();

        CupoMovimiento::query()->create([
            'socio_id' => $socioUser->socio->id,
            'anio' => $anio,
            'concepto' => 'Consumo concurrente',
            'monto' => 145_000,
            'saldo_resultante' => 5_000,
        ]);

        Sanctum::actingAs($socioUser);
        $this->postJson("/api/socio/solicitudes/reembolso/{$folio}/reenviar", array_merge(
            $this->payloadReenvio(25_000, 1),
            ['disponible_esperado_clp' => 150_000],
        ), ['Idempotency-Key' => 'saldo-x'])->assertStatus(409)->assertJsonPath('code', 'SALDO_CUPO_CAMBIADO');

        $this->postJson("/api/socio/solicitudes/reembolso/{$folio}/reenviar", $this->payloadReenvio(25_000, 9), [
            'Idempotency-Key' => 'ver-x',
        ])->assertStatus(409)->assertJsonPath('code', 'VERSION_OBSOLETA');
    }

    #[Test]
    public function sin_cupo_permance_observada(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        $anio = (int) now()->year;

        Sanctum::actingAs($socioUser);
        $folio = $this->postJson('/api/socio/solicitudes/reembolso', $this->payloadReembolso(10_000))
            ->assertCreated()->json('data.id');

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/observar", [
            'observacion' => 'Documentación ilegible en escaneo.',
        ])->assertOk();

        CupoMovimiento::query()->create([
            'socio_id' => $socioUser->socio->id,
            'anio' => $anio,
            'concepto' => 'Consumo total',
            'monto' => ReglasReembolso::TOPE_ANUAL_CLP,
            'saldo_resultante' => 0,
        ]);

        Sanctum::actingAs($socioUser);
        $this->postJson("/api/socio/solicitudes/reembolso/{$folio}/reenviar", $this->payloadReenvio(5_000, 1), [
            'Idempotency-Key' => 'cupo-0',
        ])->assertStatus(422);

        $this->assertSame(EstadoSolicitud::Observada, Solicitud::query()->where('folio', $folio)->firstOrFail()->estado);
    }

    #[Test]
    public function fallo_m12_en_reenvio_no_persiste_reserva_ni_estado(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();

        Sanctum::actingAs($socioUser);
        $folio = $this->postJson('/api/socio/solicitudes/reembolso', $this->payloadReembolso(18_000))
            ->assertCreated()->json('data.id');
        $solicitud = Solicitud::query()->where('folio', $folio)->firstOrFail();

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/observar", [
            'observacion' => 'Revisar respaldo adjunto.',
        ])->assertOk();

        $bitacoraAntes = M12BitacoraEvento::query()->where('productor', 'M04')->where('accion', 'CUPO_RESERVADO')->count();

        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        Sanctum::actingAs($socioUser);

        try {
            $this->postJson("/api/socio/solicitudes/reembolso/{$folio}/reenviar", $this->payloadReenvio(18_000, 1), [
                'Idempotency-Key' => 'm12-roll',
            ])->assertStatus(500);
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }

        $solicitud->refresh();
        $this->assertSame(EstadoSolicitud::Observada, $solicitud->estado);
        $this->assertSame(1, (int) $solicitud->revision_expediente);
        $this->assertSame(0, M04SaludCupoReserva::query()
            ->where('solicitud_id', $solicitud->id)
            ->where('estado', EstadoReservaCupoSalud::Activa)
            ->count());
        $this->assertSame(
            $bitacoraAntes,
            M12BitacoraEvento::query()->where('productor', 'M04')->where('accion', 'CUPO_RESERVADO')->count(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadReembolso(int $monto): array
    {
        return [
            'tipo_prestacion' => 'medicamentos',
            'fecha_prestacion' => now()->subDays(5)->toDateString(),
            'monto_solicitado' => $monto,
            'prevision' => 'fonasa',
            'documento_'.md5('Receta médica') => UploadedFile::fake()->create('receta.pdf', 100, 'application/pdf'),
            'documento_'.md5('Boleta') => UploadedFile::fake()->create('boleta.pdf', 100, 'application/pdf'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadReenvio(int $monto, int $revision): array
    {
        return [
            'monto_solicitado' => $monto,
            'revision_expediente_esperada' => $revision,
            'evidencia_declaracion_id' => $this->evidenciaId,
            'declaracion_subsanacion' => true,
            'documento_'.md5('Boleta') => UploadedFile::fake()->create('boleta_corr.pdf', 100, 'application/pdf'),
        ];
    }
}