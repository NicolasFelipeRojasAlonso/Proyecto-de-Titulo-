<?php

namespace Tests\Feature;

use App\Enums\EstadoSolicitud;
use App\Models\CupoMovimiento;
use App\Models\Solicitud;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReembolsoSeguridadYWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
    }

    /** @return array<string, mixed> */
    private function payloadMedicamentos(int $monto = 25_000, ?string $fecha = null): array
    {
        return [
            'tipo_prestacion' => 'medicamentos',
            'fecha_prestacion' => $fecha ?? now()->subDays(5)->toDateString(),
            'monto_solicitado' => $monto,
            'prevision' => 'fonasa',
            'documento_'.md5('Receta médica') => UploadedFile::fake()->create('receta.pdf', 100, 'application/pdf'),
            'documento_'.md5('Boleta') => UploadedFile::fake()->create('boleta.pdf', 100, 'application/pdf'),
        ];
    }

    private function crearSolicitudPendiente(): string
    {
        $socio = User::query()->where('email', 'elena.vargas@ejemplo.cl')->first();
        Sanctum::actingAs($socio);
        $res = $this->postJson('/api/socio/solicitudes/reembolso', $this->payloadMedicamentos())->assertCreated();

        return (string) $res->json('data.id');
    }

    #[Test]
    public function usuario_no_autenticado_recibe_401(): void
    {
        $this->getJson('/api/socio/cartola')->assertUnauthorized();
        $this->postJson('/api/auth/login', [])->assertStatus(422);
    }

    #[Test]
    public function directorio_accede_bandeja(): void
    {
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->first();
        Sanctum::actingAs($directorio);

        $this->getJson('/api/directorio/solicitudes')->assertOk();
    }

    #[Test]
    public function socio_no_accede_detalle_directorio(): void
    {
        $folio = $this->crearSolicitudPendiente();
        $socio = User::query()->where('email', 'elena.vargas@ejemplo.cl')->first();
        Sanctum::actingAs($socio);

        $this->getJson("/api/directorio/solicitudes/{$folio}")->assertForbidden();
    }

    #[Test]
    public function plazo_bloquea_prestacion_antigua(): void
    {
        $socio = User::query()->where('email', 'elena.vargas@ejemplo.cl')->first();
        Sanctum::actingAs($socio);

        $this->postJson('/api/socio/solicitudes/reembolso', $this->payloadMedicamentos(
            fecha: now()->subDays(45)->toDateString(),
        ))->assertStatus(422)
            ->assertJsonFragment(['message' => 'La fecha de la prestación supera el plazo de 30 días corridos.']);
    }

    #[Test]
    public function documentos_faltantes_rechaza_solicitud(): void
    {
        $socio = User::query()->where('email', 'elena.vargas@ejemplo.cl')->first();
        Sanctum::actingAs($socio);

        $this->postJson('/api/socio/solicitudes/reembolso', [
            'tipo_prestacion' => 'medicamentos',
            'fecha_prestacion' => now()->subDays(2)->toDateString(),
            'monto_solicitado' => 5_000,
            'prevision' => 'fonasa',
            'documento_'.md5('Receta médica') => UploadedFile::fake()->create('receta.pdf', 100, 'application/pdf'),
        ])->assertStatus(422);
    }

    #[Test]
    public function monto_solicitud_mayor_al_saldo_disponible_bloquea(): void
    {
        $socio = User::query()->where('email', 'elena.vargas@ejemplo.cl')->first();
        $socioModel = $socio->socio;
        CupoMovimiento::query()->create([
            'socio_id' => $socioModel->id,
            'anio' => (int) now()->year,
            'concepto' => 'Consumo previo',
            'monto' => 140_000,
            'saldo_resultante' => 10_000,
        ]);

        Sanctum::actingAs($socio);
        $this->postJson('/api/socio/solicitudes/reembolso', $this->payloadMedicamentos(20_000))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'El gasto supera el cupo disponible. Confirme el recorte RN-07 para continuar.']);
    }

    #[Test]
    public function saldo_agotado_bloquea_nueva_solicitud(): void
    {
        $socio = User::query()->where('email', 'elena.vargas@ejemplo.cl')->first();
        CupoMovimiento::query()->create([
            'socio_id' => $socio->socio->id,
            'anio' => (int) now()->year,
            'concepto' => 'Tope agotado',
            'monto' => 150_000,
            'saldo_resultante' => 0,
        ]);

        Sanctum::actingAs($socio);
        $this->postJson('/api/socio/solicitudes/reembolso', $this->payloadMedicamentos(1_000))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'No dispone de cupo anual suficiente para esta solicitud.']);
    }

    #[Test]
    public function observar_requiere_causal_y_actualiza_estado(): void
    {
        $folio = $this->crearSolicitudPendiente();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->first();
        Sanctum::actingAs($directorio);

        $this->postJson("/api/directorio/solicitudes/{$folio}/observar", ['observacion' => 'corta'])
            ->assertStatus(422);

        $res = $this->postJson("/api/directorio/solicitudes/{$folio}/observar", [
            'observacion' => 'Falta detalle en la boleta adjunta.',
        ])->assertOk();

        $this->assertSame('observada', $res->json('data.estado'));
        $solicitud = Solicitud::query()->where('folio', $folio)->first();
        $this->assertSame(EstadoSolicitud::Observada, $solicitud->estado);
    }

    #[Test]
    public function rechazar_solicitud_registra_estado(): void
    {
        $folio = $this->crearSolicitudPendiente();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->first();
        Sanctum::actingAs($directorio);

        $this->postJson("/api/directorio/solicitudes/{$folio}/rechazar", [
            'motivo' => 'Documentación no respalda el monto indicado.',
        ])->assertOk()
            ->assertJsonPath('data.estado', 'rechazada');
    }

    #[Test]
    public function pago_en_solicitud_no_aprobada_falla(): void
    {
        $folio = $this->crearSolicitudPendiente();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->first();
        Sanctum::actingAs($directorio);

        $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
            'medio' => 'transferencia',
            'referencia' => 'TR-PRE',
            'fecha_pago' => now()->toDateString(),
            'monto' => 25_000,
        ])->assertStatus(422);
    }

    #[Test]
    public function aprobacion_deja_pago_pendiente(): void
    {
        $folio = $this->crearSolicitudPendiente();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->first();
        Sanctum::actingAs($directorio);

        $this->postJson("/api/directorio/solicitudes/{$folio}/aprobar")->assertOk()
            ->assertJsonPath('data.estado', 'pago_pendiente');
    }
}