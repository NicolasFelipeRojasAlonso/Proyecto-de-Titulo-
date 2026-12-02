<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class M09FinanzasMovimientoP06Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
    }

    #[Test]
    public function detalle_expone_rectificar_cuando_egreso_es_elegible(): void
    {
        $ctx = $this->escenarioPagado();
        Sanctum::actingAs(User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail());

        $det = $this->getJson("/api/directorio/finanzas/movimientos/{$ctx['movimiento_id']}")->assertOk()->json('data');

        $this->assertTrue($det['acciones']['rectificar']);
        $this->assertSame(143_000, $det['efecto_esperado']['consumo_neto_actual_clp']);
        $this->assertSame(23_000, $det['movimiento']['importe_clp']);
        $this->assertNull($det['contramovimiento']);
    }

    #[Test]
    public function socio_sin_permiso_no_accede_a_detalle_finanzas(): void
    {
        $ctx = $this->escenarioPagado();
        Sanctum::actingAs(User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail());

        $this->getJson("/api/directorio/finanzas/movimientos/{$ctx['movimiento_id']}")->assertForbidden();
    }

    /**
     * @return array{movimiento_id: int, folio: string, documento_id: int}
     */
    private function escenarioPagado(): array
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        $socio = $socioUser->socio;
        $anio = (int) now()->year;

        \App\Models\CupoMovimiento::query()->create([
            'socio_id' => $socio->id,
            'anio' => $anio,
            'concepto' => 'Consumo previo',
            'monto' => 120_000,
            'saldo_resultante' => 30_000,
        ]);

        Sanctum::actingAs($socioUser);
        $payload = [
            'tipo_prestacion' => 'medicamentos',
            'fecha_prestacion' => now()->subDays(5)->toDateString(),
            'monto_solicitado' => 35_000,
            'prevision' => 'fonasa',
            'confirmar_recorte' => true,
            'disponible_esperado_clp' => 30_000,
            'documento_'.md5('Receta médica') => UploadedFile::fake()->create('receta.pdf', 100, 'application/pdf'),
            'documento_'.md5('Boleta') => UploadedFile::fake()->create('boleta.pdf', 100, 'application/pdf'),
        ];
        $folio = $this->postJson('/api/socio/solicitudes/reembolso', $payload)->assertCreated()->json('data.id');

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/aprobar", ['monto_aprobado' => 23_000])->assertOk();
        $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
            'medio' => 'transferencia',
            'referencia' => 'TR-P06',
            'fecha_pago' => now()->toDateString(),
            'monto' => 23_000,
        ])->assertOk();

        $solicitud = \App\Models\Solicitud::query()->where('folio', $folio)->firstOrFail();
        $pago = \App\Models\Pago::query()->where('solicitud_id', $solicitud->id)->firstOrFail();
        $doc = \App\Models\SolicitudDocumento::query()->where('solicitud_id', $solicitud->id)->firstOrFail();

        return [
            'movimiento_id' => (int) $pago->movimiento_financiero_id,
            'folio' => $folio,
            'documento_id' => (int) $doc->id,
        ];
    }
}