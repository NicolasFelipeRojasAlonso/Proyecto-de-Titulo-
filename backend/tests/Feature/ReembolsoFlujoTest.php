<?php

namespace Tests\Feature;

use App\Enums\EstadoSolicitud;
use App\Enums\RolUsuario;
use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReembolsoFlujoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
    }

    #[Test]
    public function socio_no_accede_bandeja_directorio(): void
    {
        $socio = User::query()->where('email', 'elena.vargas@ejemplo.cl')->first();
        Sanctum::actingAs($socio);

        $this->getJson('/api/directorio/solicitudes')->assertForbidden();
    }

    #[Test]
    public function flujo_completo_hasta_cartola(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->first();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->first();

        Sanctum::actingAs($socioUser);
        $payload = [
            'tipo_prestacion' => 'medicamentos',
            'fecha_prestacion' => now()->subDays(5)->toDateString(),
            'monto_solicitado' => 25000,
            'prevision' => 'fonasa',
            'documento_'.md5('Receta médica') => UploadedFile::fake()->create('receta.pdf', 100, 'application/pdf'),
            'documento_'.md5('Boleta') => UploadedFile::fake()->create('boleta.pdf', 100, 'application/pdf'),
        ];

        $create = $this->postJson('/api/socio/solicitudes/reembolso', $payload)->assertCreated();
        $folio = $create->json('data.id');
        $this->assertNotEmpty($folio);

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/aprobar")->assertOk();

        $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
            'medio' => 'transferencia',
            'referencia' => 'TR-1048',
            'fecha_pago' => now()->toDateString(),
            'monto' => 25000,
        ])->assertOk();

        $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
            'medio' => 'transferencia',
            'referencia' => 'TR-9999',
            'fecha_pago' => now()->toDateString(),
            'monto' => 25000,
        ])->assertStatus(422);

        Sanctum::actingAs($socioUser);
        $cartola = $this->getJson('/api/socio/cartola')->assertOk();
        $this->assertSame(125_000, $cartola->json('disponible'));
        $this->assertCount(1, $cartola->json('movimientos'));

        $solicitud = \App\Models\Solicitud::query()->where('folio', $folio)->first();
        $this->assertSame(EstadoSolicitud::Pagada, $solicitud->estado);
    }

    #[Test]
    public function carencia_bloquea_solicitud(): void
    {
        $nuevo = User::query()->where('email', 'nuevo.socio@ejemplo.cl')->first();
        Sanctum::actingAs($nuevo);

        $payload = [
            'tipo_prestacion' => 'consulta',
            'fecha_prestacion' => now()->subDays(3)->toDateString(),
            'monto_solicitado' => 10000,
            'prevision' => 'fonasa',
            'documento_'.md5('Boleta de atención') => UploadedFile::fake()->create('boleta.pdf', 100, 'application/pdf'),
            'documento_'.md5('Comprobante de pago') => UploadedFile::fake()->create('comprobante.pdf', 100, 'application/pdf'),
        ];

        $this->postJson('/api/socio/solicitudes/reembolso', $payload)->assertStatus(422);
    }
}