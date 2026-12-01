<?php

namespace Tests\Feature;

use App\Enums\EstadoImportacionDescuento;
use App\Models\AporteEvento;
use App\Models\CupoMovimiento;
use App\Models\DescuentoSocio;
use App\Models\ImportacionDescuento;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\NominaXlsxFactory;
use Tests\TestCase;

class AportesConfirmacionTest extends TestCase
{
    use RefreshDatabase;

    private const PERFIL = 'PERALILLO_RRHH_SYNTH';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
        $this->asegurarSocioConRun('12.345.678-5', 'elena.vargas@ejemplo.cl');
    }

    private function directorio(): User
    {
        return User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
    }

    private function otroDirectorio(): User
    {
        return User::query()->firstOrCreate(
            ['email' => 'segundo.directorio@peralillo.demo'],
            [
                'name' => 'Segundo Directorio',
                'password' => bcrypt('directorio123'),
                'rol' => \App\Enums\RolUsuario::Directorio,
            ],
        );
    }

    private function asegurarSocioConRun(string $run, string $email): void
    {
        $user = User::query()->where('email', $email)->firstOrFail();
        \App\Models\Socio::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'run' => $run,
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

    private function importacionValidada(?User $actor = null): int
    {
        Sanctum::actingAs($actor ?? $this->directorio());
        $archivo = $this->archivoTemporal([NominaXlsxFactory::filaValida()]);
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2025-11',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();

        return $id;
    }

    #[Test]
    public function confirmacion_exitosa_persiste_descuentos_y_snapshot_pendiente(): void
    {
        $id = $this->importacionValidada();
        Sanctum::actingAs($this->directorio());

        $res = $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'conf-test-1'])->assertOk();

        $this->assertSame(EstadoImportacionDescuento::Confirmada->value, $res->json('data.estado'));
        $this->assertSame(1, $res->json('data.periodo_version_vigente'));
        $this->assertSame('PENDIENTE', $res->json('data.conciliacion_estado'));

        $this->assertDatabaseCount('descuentos_socio', 1);
        $this->assertDatabaseHas('conciliaciones_aporte', [
            'importacion_descuento_id' => $id,
            'version' => 1,
            'estado' => 'PENDIENTE',
        ]);
        $this->assertDatabaseHas('aporte_eventos', ['codigo' => 'IMPORTACION_CONFIRMADA']);
        $this->assertDatabaseCount('cupo_movimientos', 0);
    }

    #[Test]
    public function no_confirma_lote_con_bloqueantes(): void
    {
        Sanctum::actingAs($this->directorio());
        $archivo = $this->archivoTemporal([
            NominaXlsxFactory::filaValida('12.345.678-5'),
            NominaXlsxFactory::filaValida('123456785'),
        ]);
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2025-11',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();

        $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'conf-bloq'])->assertStatus(409);

        $this->assertDatabaseCount('descuentos_socio', 0);
    }

    #[Test]
    public function directorio_ajeno_no_confirma(): void
    {
        $id = $this->importacionValidada();
        Sanctum::actingAs($this->otroDirectorio());

        $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'conf-403'])->assertForbidden();
    }

    #[Test]
    public function reintento_idempotente_no_duplica_descuentos(): void
    {
        $id = $this->importacionValidada();
        Sanctum::actingAs($this->directorio());

        $headers = ['Idempotency-Key' => 'conf-idem-01'];
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], $headers)->assertOk();
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], $headers)->assertOk();

        $this->assertDatabaseCount('descuentos_socio', 1);
        $this->assertSame(1, DescuentoSocio::query()->where('importacion_descuento_id', $id)->count());
    }

    #[Test]
    public function segundo_lote_mismo_periodo_rechaza_con_409(): void
    {
        $id1 = $this->importacionValidada();
        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/aportes/importaciones/{$id1}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'lot-1'])->assertOk();

        $archivo = $this->archivoTemporal([NominaXlsxFactory::filaValida('12.345.678-5', 20_000)]);
        $id2 = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2025-11',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/directorio/aportes/importaciones/{$id2}/validar")->assertOk();

        $this->postJson("/api/directorio/aportes/importaciones/{$id2}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'lot-2'])->assertStatus(409)
            ->assertJsonPath('code', 'VERSION_OBSOLETA');
    }

    #[Test]
    public function confirmacion_fallida_no_deja_descuentos_parciales(): void
    {
        $id = $this->importacionValidada();
        Sanctum::actingAs($this->directorio());

        $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 5,
        ], ['Idempotency-Key' => 'conf-ver'])->assertStatus(409);

        $this->assertDatabaseCount('descuentos_socio', 0);
        $importacion = ImportacionDescuento::query()->findOrFail($id);
        $this->assertSame(EstadoImportacionDescuento::Validada, $importacion->estado);
    }

    #[Test]
    public function confirmar_no_crea_movimientos_caja(): void
    {
        $antes = CupoMovimiento::query()->count();
        $id = $this->importacionValidada();
        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'caja-0'])->assertOk();
        $this->assertSame($antes, CupoMovimiento::query()->count());
    }
}