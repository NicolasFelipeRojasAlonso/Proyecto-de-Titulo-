<?php

namespace Tests\Feature;

use App\Models\M06LiquidacionPartida;
use App\Models\M12BitacoraEvento;
use App\Models\Socio;
use App\Models\User;
use App\Services\M12\M12BitacoraEscritor;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\M06InviernoEscenario;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M06BonosInviernoFlujoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        M11EscenarioSynth::evidenciaActoPolitica(100);
        M06InviernoEscenario::sembrarReglasInvierno($this, $this->admin);

        Sanctum::actingAs($this->admin);
        Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->update([
            'fecha_ingreso' => '2025-01-01',
        ]);
        Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'nuevo.socio@ejemplo.cl'))->update([
            'fecha_ingreso' => '2026-05-01',
        ]);
    }

    /**
     * @return array{liquidacion_id: int, revision_id: int, huella: string, version: int}
     */
    private function flujoHastaValidada(): array
    {
        ComprobantePrivadoFactory::guardar(6001);
        $liq = $this->postJson('/api/directorio/bonos-masivos/liquidaciones', [
            'beneficio_codigo' => 'INVIERNO',
            'periodo_clave' => '2026-07',
            'fecha_corte' => '2026-07-28',
            'fecha_referencia_regla' => '2026-07-01',
            'respaldo_documento_id' => 6001,
        ])->assertCreated()->json('data');

        $padron = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/fuentes")->assertOk()->json('data');
        $this->assertGreaterThanOrEqual(1, $padron['incluidos']);
        $this->assertGreaterThanOrEqual(1, $padron['excluidos']);

        $calc = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/calcular")->assertCreated()->json('data');
        $this->assertSame(50_126, $calc['total_clp']);

        $val = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/validar", [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 1,
        ])->assertOk()->json('data');

        return [
            'liquidacion_id' => (int) $liq['liquidacion_id'],
            'revision_id' => (int) $calc['revision_id'],
            'huella' => $val['huella'],
            'version' => 2,
        ];
    }

    #[Test]
    public function flujo_completo_invierno_y_sin_caja(): void
    {
        $movs = DB::table('movimientos_financieros')->count();
        $ctx = $this->flujoHastaValidada();

        $conf = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/confirmar", [
            'revision_id' => $ctx['revision_id'],
            'version_esperada' => $ctx['version'],
            'huella' => $ctx['huella'],
            'evidencia_acuerdo_id' => 100,
        ], ['Idempotency-Key' => 'm06-conf-1'])->assertOk()->json('data');

        $this->assertSame('CONFIRMADA', $conf['estado']);
        $this->assertSame($movs, DB::table('movimientos_financieros')->count());
        $this->assertSame(1, DB::table('beneficio_otorgamientos')->count());
        $this->assertTrue(M12BitacoraEvento::query()->where('accion', 'LIQUIDACION_CONFIRMADA')->exists());

        $partidas = $this->getJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/partidas?revision_id={$ctx['revision_id']}")->json('data');
        $incluida = collect($partidas)->firstWhere('decision', 'INCLUIDO');
        $excluida = collect($partidas)->firstWhere('decision', 'EXCLUIDO');
        $this->assertSame(50_126, $incluida['importe_clp']);
        $this->assertSame(0, $excluida['importe_clp']);
        $this->assertStringContainsString('Carencia', (string) $excluida['motivo']);
    }

    #[Test]
    public function confirmar_idempotente_y_version_obsoleta(): void
    {
        $ctx = $this->flujoHastaValidada();
        $payload = [
            'revision_id' => $ctx['revision_id'],
            'version_esperada' => $ctx['version'],
            'huella' => $ctx['huella'],
            'evidencia_acuerdo_id' => 100,
        ];
        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/confirmar", $payload, ['Idempotency-Key' => 'm06-idem'])
            ->assertOk();
        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/confirmar", $payload, ['Idempotency-Key' => 'm06-idem'])
            ->assertOk();

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/confirmar", [
            ...$payload,
            'version_esperada' => 1,
        ], ['Idempotency-Key' => 'm06-obs'])->assertStatus(409)->assertJsonPath('code', 'VERSION_OBSOLETA');
    }

    #[Test]
    public function configuracion_cambiada_antes_de_confirmar_devuelve_409(): void
    {
        $ctx = $this->flujoHastaValidada();
        M06InviernoEscenario::publicarNuevaBaseInvierno($this, $this->admin, 400_000);

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/confirmar", [
            'revision_id' => $ctx['revision_id'],
            'version_esperada' => $ctx['version'],
            'huella' => $ctx['huella'],
            'evidencia_acuerdo_id' => 100,
        ], ['Idempotency-Key' => 'm06-rev-camb'])->assertStatus(409)->assertJsonPath('code', 'REVISION_CAMBIADA');

        $this->assertSame('EN_REVISION', DB::table('m06_liquidaciones')->where('id', $ctx['liquidacion_id'])->value('estado'));
    }

    #[Test]
    public function otorgamiento_duplicado_bloquea_confirmacion(): void
    {
        $ctx = $this->flujoHastaValidada();
        $partida = M06LiquidacionPartida::query()->where('revision_id', $ctx['revision_id'])->where('decision', 'INCLUIDO')->firstOrFail();
        DB::table('beneficio_otorgamientos')->insert([
            'clave_canonica' => $partida->clave_otorgamiento,
            'beneficio_codigo' => 'INVIERNO',
            'socio_id' => $partida->socio_id,
            'periodo_clave' => '2026-07',
            'liquidacion_partida_id' => null,
            'estado' => 'CONFIRMADO',
            'confirmado_at' => now(),
        ]);

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/confirmar", [
            'revision_id' => $ctx['revision_id'],
            'version_esperada' => $ctx['version'],
            'huella' => $ctx['huella'],
            'evidencia_acuerdo_id' => 100,
        ], ['Idempotency-Key' => 'm06-dup'])->assertStatus(409)->assertJsonPath('code', 'OTORGAMIENTO_DUPLICADO');
    }

    #[Test]
    public function montos_historicos_congelados_si_m14_cambia(): void
    {
        $ctx = $this->flujoHastaValidada();
        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/confirmar", [
            'revision_id' => $ctx['revision_id'],
            'version_esperada' => $ctx['version'],
            'huella' => $ctx['huella'],
            'evidencia_acuerdo_id' => 100,
        ], ['Idempotency-Key' => 'm06-hist'])->assertOk();

        $congelado = (int) M06LiquidacionPartida::query()->where('decision', 'INCLUIDO')->value('importe_clp');
        M06InviernoEscenario::publicarNuevaBaseInvierno($this, $this->admin, 500_000);

        ComprobantePrivadoFactory::guardar(6003);
        $liq2 = $this->postJson('/api/directorio/bonos-masivos/liquidaciones', [
            'beneficio_codigo' => 'INVIERNO',
            'periodo_clave' => '2026-08',
            'fecha_corte' => '2026-08-01',
            'fecha_referencia_regla' => '2026-07-20',
            'respaldo_documento_id' => 6003,
        ])->assertCreated()->json('data');
        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq2['liquidacion_id']}/fuentes");
        $calc2 = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq2['liquidacion_id']}/calcular")->json('data');
        $this->assertGreaterThan($congelado, $calc2['total_clp']);
        $this->assertSame($congelado, (int) M06LiquidacionPartida::query()->where('revision_id', $ctx['revision_id'])->where('decision', 'INCLUIDO')->value('importe_clp'));
    }

    #[Test]
    public function fallo_m12_en_confirmar_revierte_operacion(): void
    {
        $ctx = $this->flujoHastaValidada();
        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        try {
            $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/confirmar", [
                'revision_id' => $ctx['revision_id'],
                'version_esperada' => $ctx['version'],
                'huella' => $ctx['huella'],
                'evidencia_acuerdo_id' => 100,
            ], ['Idempotency-Key' => 'm06-roll'])->assertStatus(500);

            $this->assertSame('EN_REVISION', DB::table('m06_liquidaciones')->where('id', $ctx['liquidacion_id'])->value('estado'));
            $this->assertSame(0, DB::table('beneficio_otorgamientos')->count());
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }
    }
}