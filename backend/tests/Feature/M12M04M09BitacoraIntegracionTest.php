<?php

namespace Tests\Feature;

use App\Models\M12BitacoraEvento;
use App\Models\User;
use App\Services\M12\M12BitacoraEscritor;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class M12M04M09BitacoraIntegracionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
    }

    #[Test]
    public function pago_reembolso_registra_pago_acreditado_y_cupo_consumido(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();

        Sanctum::actingAs($socioUser);
        $payload = [
            'tipo_prestacion' => 'medicamentos',
            'fecha_prestacion' => now()->subDays(5)->toDateString(),
            'monto_solicitado' => 25000,
            'prevision' => 'fonasa',
            'documento_'.md5('Receta médica') => UploadedFile::fake()->create('receta.pdf', 100, 'application/pdf'),
            'documento_'.md5('Boleta') => UploadedFile::fake()->create('boleta.pdf', 100, 'application/pdf'),
        ];
        $folio = $this->postJson('/api/socio/solicitudes/reembolso', $payload)->assertCreated()->json('data.id');

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/aprobar")->assertOk();
        $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
            'medio' => 'transferencia',
            'referencia' => 'TR-M12',
            'fecha_pago' => now()->toDateString(),
            'monto' => 25000,
        ])->assertOk();

        $this->assertSame(1, M12BitacoraEvento::query()->where('accion', 'PAGO_ACREDITADO')->count());
        $this->assertSame(1, M12BitacoraEvento::query()->where('accion', 'CUPO_CONSUMIDO')->count());
        $this->assertNotNull(\App\Models\Pago::query()->value('movimiento_financiero_id'));
        $pagoEv = M12BitacoraEvento::query()->where('accion', 'PAGO_ACREDITADO')->first();
        $cupoEv = M12BitacoraEvento::query()->where('accion', 'CUPO_CONSUMIDO')->first();
        $this->assertSame($pagoEv->operacion_id, $cupoEv->operacion_id);
        $this->assertArrayNotHasKey('referencia', $pagoEv->cambio ?? []);
    }

    #[Test]
    public function repeticion_misma_operacion_no_duplica_eventos_m12(): void
    {
        $escritor = app(M12BitacoraEscritor::class);
        $actor = User::factory()->create()->id;
        $operacion = 'op-m09-demo';

        $escritor->agregarDesdeM09('PAGO_ACREDITADO', $actor, ['pago_id' => 1, 'monto_clp' => 100], operacionId: $operacion);
        $escritor->agregarDesdeM09('PAGO_ACREDITADO', $actor, ['pago_id' => 1, 'monto_clp' => 100], operacionId: $operacion);

        $this->assertSame(1, M12BitacoraEvento::query()->where('operacion_id', $operacion)->where('accion', 'PAGO_ACREDITADO')->count());
    }

    #[Test]
    public function fallo_m12_en_pago_revierte_transaccion(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();

        Sanctum::actingAs($socioUser);
        $folio = $this->postJson('/api/socio/solicitudes/reembolso', [
                'tipo_prestacion' => 'medicamentos',
                'fecha_prestacion' => now()->subDays(3)->toDateString(),
                'monto_solicitado' => 10000,
                'prevision' => 'fonasa',
                'documento_'.md5('Receta médica') => UploadedFile::fake()->create('receta.pdf', 50, 'application/pdf'),
                'documento_'.md5('Boleta') => UploadedFile::fake()->create('boleta.pdf', 50, 'application/pdf'),
        ])->assertCreated()->json('data.id');

        M12BitacoraEscritor::forzarFalloEnPruebas(true);

        try {
            Sanctum::actingAs($directorio);
            $this->postJson("/api/directorio/solicitudes/{$folio}/aprobar")->assertOk();
            $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
                'medio' => 'cheque',
                'referencia' => 'CH-1',
                'fecha_pago' => now()->toDateString(),
                'monto' => 10000,
            ])->assertStatus(500);

            $this->assertSame(0, M12BitacoraEvento::query()->where('accion', 'PAGO_ACREDITADO')->count());
            $this->assertSame(0, M12BitacoraEvento::query()->where('accion', 'CUPO_CONSUMIDO')->count());
            $this->assertDatabaseMissing('pagos', ['referencia' => 'CH-1']);
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }
    }
}