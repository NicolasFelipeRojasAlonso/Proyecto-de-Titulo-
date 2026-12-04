<?php

namespace Tests\Feature;

use App\Enums\EstadoReservaCupoSalud;
use App\Models\CupoMovimiento;
use App\Models\M04SaludCupoReserva;
use App\Models\M12BitacoraEvento;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\M04\M04SaludCupoReservaService;
use App\Services\M12\M12BitacoraEscritor;
use App\Services\Reembolso\ReglasReembolso;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class M04SaludCupoReservaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
    }

    #[Test]
    public function rn07_recorte_reserva_y_flujo_hasta_pago(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        $socio = $socioUser->socio;
        $anio = (int) now()->year;

        CupoMovimiento::query()->create([
            'socio_id' => $socio->id,
            'anio' => $anio,
            'concepto' => 'Consumo previo prueba',
            'monto' => 120_000,
            'saldo_resultante' => 30_000,
        ]);

        Sanctum::actingAs($socioUser);
        $preview = $this->postJson('/api/socio/solicitudes/reembolso/previsualizar', [
            'fecha_prestacion' => now()->subDays(5)->toDateString(),
            'monto_solicitado' => 35_000,
        ])->assertOk()->json('data');

        $this->assertSame(35_000, $preview['gasto_admisible_clp']);
        $this->assertSame(30_000, $preview['disponible_clp']);
        $this->assertSame(30_000, $preview['monto_reservable_clp']);
        $this->assertTrue($preview['requiere_confirmacion_recorte']);

        $payload = $this->payloadReembolso(35_000);
        $payload['confirmar_recorte'] = true;
        $payload['disponible_esperado_clp'] = 30_000;

        $create = $this->postJson('/api/socio/solicitudes/reembolso', $payload)->assertCreated();
        $folio = $create->json('data.id');
        $solicitud = Solicitud::query()->where('folio', $folio)->firstOrFail();

        $reserva = M04SaludCupoReserva::query()->where('solicitud_id', $solicitud->id)->firstOrFail();
        $this->assertSame(EstadoReservaCupoSalud::Activa, $reserva->estado);
        $this->assertSame(30_000, (int) $reserva->monto_reservado_clp);

        /** @var M04SaludCupoReservaService $reservas */
        $reservas = app(M04SaludCupoReservaService::class);
        $this->assertSame(30_000, $reservas->reservadoActivoEnAnio($socio, $anio));
        $this->assertSame(0, app(\App\Services\Reembolso\CupoSaludService::class)->saldoDisponible($socio, $anio));

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/aprobar", [
            'monto_aprobado' => 23_000,
        ])->assertOk();

        $reserva->refresh();
        $this->assertSame(23_000, (int) $reserva->monto_reservado_clp);
        $this->assertSame(23_000, $reservas->reservadoActivoEnAnio($socio, $anio));

        $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
            'medio' => 'transferencia',
            'referencia' => 'TR-RN07',
            'fecha_pago' => now()->toDateString(),
            'monto' => 23_000,
        ])->assertOk();

        $reserva->refresh();
        $this->assertSame(EstadoReservaCupoSalud::Consumida, $reserva->estado);
        $this->assertSame(0, $reservas->reservadoActivoEnAnio($socio, $anio));
        $this->assertSame(143_000, (int) CupoMovimiento::query()->where('socio_id', $socio->id)->where('anio', $anio)->sum('monto'));
        $this->assertSame(7_000, app(\App\Services\Reembolso\CupoSaludService::class)->saldoDisponible($socio, $anio));
        $this->assertSame(1, CupoMovimiento::query()->where('solicitud_id', $solicitud->id)->count());

        Sanctum::actingAs($socioUser);
        $resumen = $this->getJson('/api/socio/cartola/resumen?anio='.$anio)->assertOk()->json('data.salud');
        $this->assertSame(0, $resumen['reservado_clp']);
        $this->assertSame(143_000, $resumen['consumo_neto_clp']);
        $this->assertSame(7_000, $resumen['disponible_clp']);
    }

    #[Test]
    public function observar_libera_reserva(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        $socio = $socioUser->socio;
        $anio = (int) now()->year;

        Sanctum::actingAs($socioUser);
        $folio = $this->postJson('/api/socio/solicitudes/reembolso', $this->payloadReembolso(20_000))
            ->assertCreated()->json('data.id');

        $reservas = app(M04SaludCupoReservaService::class);
        $this->assertSame(20_000, $reservas->reservadoActivoEnAnio($socio, $anio));

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/observar", [
            'observacion' => 'Falta detalle en boleta.',
        ])->assertOk();

        $this->assertSame(0, $reservas->reservadoActivoEnAnio($socio, $anio));
        $this->assertSame(150_000, app(\App\Services\Reembolso\CupoSaludService::class)->saldoDisponible($socio, $anio));
    }

    #[Test]
    public function segundo_envio_con_mismo_disponible_esperado_devuelve_409(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $socio = $socioUser->socio;
        $anio = (int) now()->year;

        CupoMovimiento::query()->create([
            'socio_id' => $socio->id,
            'anio' => $anio,
            'concepto' => 'Consumo previo',
            'monto' => 120_000,
            'saldo_resultante' => 30_000,
        ]);

        Sanctum::actingAs($socioUser);
        $p1 = $this->payloadReembolso(25_000);
        $p1['disponible_esperado_clp'] = 30_000;
        $this->postJson('/api/socio/solicitudes/reembolso', $p1)->assertCreated();

        $p2 = $this->payloadReembolso(20_000);
        $p2['disponible_esperado_clp'] = 30_000;
        $this->postJson('/api/socio/solicitudes/reembolso', $p2)
            ->assertStatus(409)
            ->assertJsonPath('code', 'SALDO_CUPO_CAMBIADO')
            ->assertJsonPath('cupo.disponible_clp', 5_000);

        $reservas = app(M04SaludCupoReservaService::class);
        $this->assertSame(25_000, $reservas->reservadoActivoEnAnio($socio, $anio));
    }

    #[Test]
    public function fallo_auditoria_m12_en_envio_revierte_reserva(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $socio = $socioUser->socio;

        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        Sanctum::actingAs($socioUser);

        try {
            $this->postJson('/api/socio/solicitudes/reembolso', $this->payloadReembolso(15_000))->assertStatus(500);
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }

        $this->assertSame(0, Solicitud::query()->where('socio_id', $socio->id)->count());
        $this->assertSame(0, M04SaludCupoReserva::query()->where('socio_id', $socio->id)->count());
        $this->assertSame(0, M12BitacoraEvento::query()->where('productor', 'M04')->where('accion', 'CUPO_RESERVADO')->count());
    }

    #[Test]
    public function recorte_sin_confirmacion_rechaza_envio(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        CupoMovimiento::query()->create([
            'socio_id' => $socioUser->socio->id,
            'anio' => (int) now()->year,
            'concepto' => 'Consumo',
            'monto' => 120_000,
            'saldo_resultante' => 30_000,
        ]);

        Sanctum::actingAs($socioUser);
        $this->postJson('/api/socio/solicitudes/reembolso', $this->payloadReembolso(35_000))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'El gasto supera el cupo disponible. Confirme el recorte RN-07 para continuar.']);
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
}