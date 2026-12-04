<?php

namespace Tests\Feature;

use App\Models\M09EntregaBeneficio;
use App\Models\M09OrdenPago;
use App\Models\M12BitacoraEvento;
use App\Models\MovimientoFinanciero;
use App\Models\Socio;
use App\Models\User;
use App\Services\M04\SaludCupoProyeccionService;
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

class M06BonosDespachoAcreditacionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

  /**
   * @return array{liquidacion_id: int, revision_id: int, version: int, huella: string}
   */
    private function liquidacionConfirmadaDosPartidas(): array
    {
        M06InviernoEscenario::padronDosIncluidosUnExcluido();
        ComprobantePrivadoFactory::guardar(6100);

        $liq = $this->postJson('/api/directorio/bonos-masivos/liquidaciones', [
            'beneficio_codigo' => 'INVIERNO',
            'periodo_clave' => '2026-08',
            'fecha_corte' => '2026-08-28',
            'fecha_referencia_regla' => '2026-08-01',
            'respaldo_documento_id' => 6100,
        ])->assertCreated()->json('data');

        $padron = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/fuentes")->assertOk()->json('data');
        $this->assertSame(2, $padron['incluidos']);
        $this->assertSame(1, $padron['excluidos']);

        $calc = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/calcular")->assertCreated()->json('data');
        $this->assertSame(100_252, $calc['total_clp']);

        $val = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/validar", [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 1,
        ])->assertOk()->json('data');

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/confirmar", [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 2,
            'huella' => $val['huella'],
            'evidencia_acuerdo_id' => 100,
        ], ['Idempotency-Key' => 'm06-liq-dos'])->assertOk();

        return [
            'liquidacion_id' => (int) $liq['liquidacion_id'],
            'revision_id' => (int) $calc['revision_id'],
            'version' => 3,
            'huella' => $val['huella'],
        ];
    }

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
    }

    #[Test]
    public function liq_06_despacho_dos_entregas_sin_caja(): void
    {
        $ctx = $this->liquidacionConfirmadaDosPartidas();
        $movs = DB::table('movimientos_financieros')->count();

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/procesar", [], [
            'Idempotency-Key' => 'm06-desp-1',
        ])->assertOk()->assertJsonPath('data.importe_total_clp', 100_252);

        $this->assertSame(2, M09EntregaBeneficio::query()->where('origen_modulo', 'M06')->count());
        $this->assertSame($movs, DB::table('movimientos_financieros')->count());
        $this->assertTrue(M12BitacoraEvento::query()->where('accion', 'LIQUIDACION_DESPACHADA')->exists());

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/procesar", [], [
            'Idempotency-Key' => 'm06-desp-1',
        ])->assertOk();
        $this->assertSame(2, M09EntregaBeneficio::query()->where('origen_modulo', 'M06')->count());
    }

    #[Test]
    public function liq_07_dos_ordenes_tras_recibir_y_visar_sin_caja(): void
    {
        $ctx = $this->liquidacionConfirmadaDosPartidas();
        $movs = DB::table('movimientos_financieros')->count();
        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/procesar", [], [
            'Idempotency-Key' => 'm06-desp-2',
        ])->assertOk();

        $entregas = M09EntregaBeneficio::query()->where('origen_modulo', 'M06')->orderBy('id')->get();
        $this->assertCount(2, $entregas);

        foreach ($entregas as $i => $entrega) {
            $this->postJson("/api/directorio/finanzas/entregas/{$entrega->id}/recibir", [], [
                'Idempotency-Key' => 'rec-m06-'.$i,
            ])->assertCreated();
        }
        $this->assertSame(2, M09OrdenPago::query()->count());
        $this->assertSame($movs, DB::table('movimientos_financieros')->count());

        $ordenes = M09OrdenPago::query()->orderBy('id')->get();
        foreach ($ordenes as $orden) {
            $this->assertNotNull($orden->liquidacion_partida_id);
            $this->assertSame(50_126, (int) $orden->importe_clp);
            $this->postJson("/api/directorio/finanzas/ordenes/{$orden->id}/visar", [
                'revision_esperada' => 1,
            ], ['Idempotency-Key' => 'vis-m06-'.$orden->id])->assertOk();
        }
        $this->assertSame($movs, DB::table('movimientos_financieros')->count());
    }

    #[Test]
    public function liq_09_avance_parcial_y_cartola_hasta_procesada(): void
    {
        $ctx = $this->liquidacionConfirmadaDosPartidas();
        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/procesar", [], [
            'Idempotency-Key' => 'm06-desp-3',
        ]);
        $entregas = M09EntregaBeneficio::query()->where('origen_modulo', 'M06')->orderBy('id')->get();
        foreach ($entregas as $i => $entrega) {
            $this->postJson("/api/directorio/finanzas/entregas/{$entrega->id}/recibir", [], ['Idempotency-Key' => 'r9-'.$i]);
        }
        $ordenes = M09OrdenPago::query()->orderBy('id')->get();
        foreach ($ordenes as $orden) {
            $this->postJson("/api/directorio/finanzas/ordenes/{$orden->id}/visar", ['revision_esperada' => 1], [
                'Idempotency-Key' => 'v9-'.$orden->id,
            ]);
        }

        $elena = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->firstOrFail();
        $cupoAntes = app(SaludCupoProyeccionService::class)->resumenCupo($elena, 2026);

        ComprobantePrivadoFactory::guardar(6101);
        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenes[0]->id}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-M06-A',
            'fecha_pago_efectiva' => '2026-08-15',
            'comprobante_documento_id' => 6101,
        ], ['Idempotency-Key' => 'reg-m06-a'])->assertOk();

        $avance = $this->getJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/avance")->assertOk()->json('data');
        $this->assertSame('CONFIRMADA', $avance['estado']);
        $this->assertSame(50_126, $avance['importe_acreditado_clp']);
        $this->assertSame(50_126, $avance['importe_pendiente_clp']);
        $this->assertSame(1, MovimientoFinanciero::query()->where('monto_clp', 50_126)->count());

        Sanctum::actingAs($elena->user);
        $ayudas = $this->getJson('/api/socio/cartola/movimientos?seccion=ayudas&anio=2026')->assertOk();
        $this->assertSame(1, $ayudas->json('meta.total'));

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenes[0]->id}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-M06-A-DUP',
            'fecha_pago_efectiva' => '2026-08-15',
            'comprobante_documento_id' => 6101,
        ], ['Idempotency-Key' => 'reg-m06-a'])->assertOk();
        $this->assertSame(50_126, (int) DB::table('m06_liquidaciones')->where('id', $ctx['liquidacion_id'])->value('importe_acreditado_clp'));

        ComprobantePrivadoFactory::guardar(6102);
        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenes[1]->id}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-M06-B',
            'fecha_pago_efectiva' => '2026-08-16',
            'comprobante_documento_id' => 6102,
        ], ['Idempotency-Key' => 'reg-m06-b'])->assertOk();

        $avance2 = $this->getJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/avance")->json('data');
        $this->assertSame('PROCESADA', $avance2['estado']);
        $this->assertSame(100_252, $avance2['importe_acreditado_clp']);
        $this->assertSame(0, $avance2['importe_pendiente_clp']);
        $this->assertSame(2, MovimientoFinanciero::query()->where('monto_clp', 50_126)->count());

        $cupoDespues = app(SaludCupoProyeccionService::class)->resumenCupo($elena, 2026);
        $this->assertSame($cupoAntes['disponible_clp'], $cupoDespues['disponible_clp']);
    }

    #[Test]
    public function despacho_rechaza_sin_permiso(): void
    {
        $ctx = $this->liquidacionConfirmadaDosPartidas();
        $socio = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($socio);
        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/procesar", [], [
            'Idempotency-Key' => 'm06-den',
        ])->assertForbidden();
    }

    #[Test]
    public function fallo_m12_en_despacho_revierte_entregas_parciales(): void
    {
        $ctx = $this->liquidacionConfirmadaDosPartidas();
        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        try {
            $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/procesar", [], [
                'Idempotency-Key' => 'm06-roll-desp',
            ])->assertStatus(500);
            $this->assertSame(0, M09EntregaBeneficio::query()->where('origen_modulo', 'M06')->count());
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }
    }
}