<?php

namespace Tests\Feature;

use App\Models\M11EventoAuditoria;
use App\Models\User;
use App\Models\M12BitacoraEvento;
use App\Services\M12\M12BitacoraEscritor;
use App\Services\M11\Cupos\M11EventoAuditoriaRegistro;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class M12M11BitacoraIntegracionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    #[Test]
    public function registro_m11_duplica_evento_en_m12(): void
    {
        $actor = User::factory()->create();
        $registro = app(M11EventoAuditoriaRegistro::class);
        DB::transaction(function () use ($registro, $actor) {
            $registro->registrar('PRUEBA_M12', $actor->id, 2, 10, 1, ['motivo' => 'sync'], 'op-sync-1');
        });

        $this->assertSame(1, M11EventoAuditoria::query()->count());
        $this->assertSame(1, M12BitacoraEvento::query()->count());
        $m12 = M12BitacoraEvento::query()->first();
        $this->assertSame('M11', $m12->modulo);
        $this->assertSame('op-sync-1', $m12->operacion_id);
    }

    #[Test]
    public function reintento_misma_operacion_no_duplica_m12(): void
    {
        $escritor = app(M12BitacoraEscritor::class);
        $operacion = 'op-idem-'.Str::uuid();
        $actor = User::factory()->create();
        DB::transaction(function () use ($escritor, $operacion, $actor) {
            $escritor->agregarDesdeM11('CUPO_ASIGNADO', $actor->id, ['demo' => true], operacionId: $operacion);
            $escritor->agregarDesdeM11('CUPO_ASIGNADO', $actor->id, ['demo' => true], operacionId: $operacion);
        });
        $this->assertSame(1, M12BitacoraEvento::query()->where('operacion_id', $operacion)->count());
    }

    #[Test]
    public function fallo_m12_en_transaccion_revierte_m11(): void
    {
        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        try {
            $actor = User::factory()->create();
            $registro = app(M11EventoAuditoriaRegistro::class);
            try {
                DB::transaction(fn () => $registro->registrar('FALLA_M12', $actor->id, 1, null, 0, [], 'op-fail'));
                $this->fail('Debía fallar escritura M12');
            } catch (\RuntimeException) {
                // esperado
            }
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }
        $this->assertSame(0, M11EventoAuditoria::query()->count());
        $this->assertSame(0, M12BitacoraEvento::query()->count());
    }
}