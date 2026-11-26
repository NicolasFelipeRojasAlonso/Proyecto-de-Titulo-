<?php

namespace Tests\Unit;

use App\Enums\EstadoSolicitud;
use App\Enums\RolUsuario;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\Reembolso\SolicitudWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SolicitudWorkflowServiceTest extends TestCase
{
    use RefreshDatabase;

    private function solicitudPendiente(): Solicitud
    {
        $user = User::factory()->create(['rol' => RolUsuario::Socio]);
        $socio = Socio::query()->create([
            'user_id' => $user->id,
            'run' => '12.345.678-9',
            'fecha_ingreso' => now()->subMonths(8),
        ]);

        return Solicitud::query()->create([
            'socio_id' => $socio->id,
            'folio' => '000099',
            'tipo_prestacion' => 'medicamentos',
            'fecha_prestacion' => now()->subDays(3),
            'monto_solicitado' => 10_000,
            'prevision' => 'fonasa',
            'estado' => EstadoSolicitud::Pendiente,
        ]);
    }

    #[Test]
    public function observacion_corta_lanza_excepcion(): void
    {
        $solicitud = $this->solicitudPendiente();
        $actor = User::factory()->create(['rol' => RolUsuario::Directorio]);
        $service = app(SolicitudWorkflowService::class);

        $this->expectException(\DomainException::class);
        $service->observar($solicitud, $actor, 'corta');
    }

    #[Test]
    public function no_permite_pagar_solicitud_pendiente(): void
    {
        $solicitud = $this->solicitudPendiente();
        $actor = User::factory()->create(['rol' => RolUsuario::Directorio]);
        $service = app(SolicitudWorkflowService::class);

        $this->expectException(\DomainException::class);
        $service->registrarPago($solicitud, $actor, 'transferencia', 'TR-1', now()->toDateString(), 10_000);
    }
}