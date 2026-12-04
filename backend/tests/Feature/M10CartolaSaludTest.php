<?php

namespace Tests\Feature;

use App\Enums\EstadoRecepcionPago;
use App\Models\M12BitacoraEvento;
use App\Models\Pago;
use App\Models\Solicitud;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class M10CartolaSaludTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
    }

    #[Test]
    public function resumen_salud_m10_y_cartola_compat(): void
    {
        $this->flujoPagoElena();

        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($socioUser);

        $resumen = $this->getJson('/api/socio/cartola/resumen?anio='.now()->year)->assertOk()->json('data');
        $this->assertSame('DISPONIBLE', $resumen['salud']['estado']);
        $this->assertSame(150_000, $resumen['salud']['tope_clp']);
        $this->assertSame(125_000, $resumen['salud']['disponible_clp']);

        $legacy = $this->getJson('/api/socio/cartola')->assertOk();
        $this->assertSame(125_000, $legacy->json('disponible'));
        $this->assertCount(1, $legacy->json('movimientos'));
    }

    #[Test]
    public function detalle_y_404_otro_socio(): void
    {
        $this->flujoPagoElena();
        $pago = Pago::query()->firstOrFail();
        $mov = $pago->cartola_movimiento_id;

        $elena = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($elena);
        $this->getJson('/api/socio/cartola/movimientos/'.$mov)->assertOk()
            ->assertJsonFragment(['movimiento_id' => $mov]);

        $otro = User::query()->where('email', 'nuevo.socio@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($otro);
        $this->getJson('/api/socio/cartola/movimientos/'.$mov)->assertNotFound();
        $this->getJson('/api/socio/cartola/movimientos/'.$mov.'/colilla')->assertNotFound();
    }

    #[Test]
    public function pago_legado_sin_saldo_ni_recepcion(): void
    {
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        $elena = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($elena);
        $folio = $this->postJson('/api/socio/solicitudes/reembolso', [
            'tipo_prestacion' => 'medicamentos',
            'fecha_prestacion' => now()->subDays(2)->toDateString(),
            'monto_solicitado' => 5000,
            'prevision' => 'fonasa',
            'documento_'.md5('Receta médica') => UploadedFile::fake()->create('r.pdf', 10),
            'documento_'.md5('Boleta') => UploadedFile::fake()->create('b.pdf', 10),
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/aprobar")->assertOk();
        $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
            'medio' => 'transferencia',
            'referencia' => 'TR-LEG',
            'fecha_pago' => now()->toDateString(),
            'monto' => 5000,
        ])->assertOk();

        $pago = Pago::query()->whereHas('solicitud', fn ($q) => $q->where('folio', $folio))->firstOrFail();
        \DB::table('cupo_movimientos')->where('pago_id', $pago->id)->update(['saldo_resultante' => null]);
        $pago->update(['estado_recepcion' => null]);

        Sanctum::actingAs($elena);
        $det = $this->getJson('/api/socio/cartola/movimientos/'.$pago->cartola_movimiento_id)->assertOk()->json('data');
        $this->assertSame('Saldo histórico no disponible', $det['saldo_historico_etiqueta']);
        $this->assertNull($det['saldo_resultante_clp']);

        $rec = $this->getJson('/api/socio/cartola/movimientos/'.$pago->cartola_movimiento_id.'/recepcion')->assertOk()->json('data');
        $this->assertSame('Sin registro disponible', $rec['estado_etiqueta']);
    }

    #[Test]
    public function colilla_confirmada_registra_m12(): void
    {
        $this->flujoPagoElena();
        $solicitud = Solicitud::query()->firstOrFail();
        $pago = $solicitud->pago;

        $ruta = 'reembolsos/colilla-demo.pdf';
        Storage::disk('local')->put($ruta, 'colilla demo');
        $docId = \DB::table('solicitud_documentos')->insertGetId([
            'solicitud_id' => $solicitud->id,
            'tipo_requisito' => 'Colilla de pago',
            'nombre_original' => 'colilla.pdf',
            'mime' => 'application/pdf',
            'tamano_bytes' => 11,
            'ruta_interna' => $ruta,
            'created_at' => now(),
        ]);
        $pago->update([
            'estado_recepcion' => EstadoRecepcionPago::Confirmada->value,
            'colilla_documento_id' => $docId,
        ]);

        $elena = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($elena);

        $this->get('/api/socio/cartola/movimientos/'.$pago->cartola_movimiento_id.'/colilla')->assertOk();
        $this->assertSame(1, M12BitacoraEvento::query()->where('accion', 'COLILLA_DESCARGADA')->count());
    }

  private function flujoPagoElena(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();

        Sanctum::actingAs($socioUser);
        $folio = $this->postJson('/api/socio/solicitudes/reembolso', [
            'tipo_prestacion' => 'medicamentos',
            'fecha_prestacion' => now()->subDays(5)->toDateString(),
            'monto_solicitado' => 25000,
            'prevision' => 'fonasa',
            'documento_'.md5('Receta médica') => UploadedFile::fake()->create('receta.pdf', 100),
            'documento_'.md5('Boleta') => UploadedFile::fake()->create('boleta.pdf', 100),
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/aprobar")->assertOk();
        $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
            'medio' => 'transferencia',
            'referencia' => 'TR-1048',
            'fecha_pago' => now()->toDateString(),
            'monto' => 25000,
        ])->assertOk();

        $pago = Pago::query()->whereHas('solicitud', fn ($q) => $q->where('folio', $folio))->firstOrFail();
        $this->assertNotNull($pago->movimiento_financiero_id);
        $this->assertNotNull($pago->cartola_movimiento_id);
    }
}