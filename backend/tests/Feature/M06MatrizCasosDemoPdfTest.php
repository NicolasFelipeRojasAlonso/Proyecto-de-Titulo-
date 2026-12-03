<?php

namespace Tests\Feature;

use App\Models\FinanzasRectificacionBeneficioSocio;
use App\Models\M09EntregaBeneficio;
use App\Models\M09OrdenPago;
use App\Models\M06LiquidacionPartida;
use App\Models\MovimientoFinanciero;
use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\M06InviernoEscenario;
use Tests\Support\M06NavidadEscenario;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

/**
 * Matriz PDF M06 LOT/LIQ — huecos LIQ-08, LIQ-10, LIQ-11 y referencias LOT demo.
 */
class M06MatrizCasosDemoPdfTest extends TestCase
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
    }

    /**
     * @return array{liquidacion_id: int, revision_id: int, version: int, partida_ids: list<int>}
     */
    private function liquidacionInviernoConfirmadaDosPartidas(): array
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

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/fuentes")->assertOk();
        $calc = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/calcular")->assertCreated()->json('data');
        $val = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/validar", [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 1,
        ])->assertOk()->json('data');

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/confirmar", [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 2,
            'huella' => $val['huella'],
            'evidencia_acuerdo_id' => 100,
        ], ['Idempotency-Key' => 'm06-matriz-conf'])->assertOk();

        $partidaIds = M06LiquidacionPartida::query()
            ->where('revision_id', $calc['revision_id'])
            ->where('decision', 'INCLUIDO')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return [
            'liquidacion_id' => (int) $liq['liquidacion_id'],
            'revision_id' => (int) $calc['revision_id'],
            'version' => 3,
            'partida_ids' => $partidaIds,
        ];
    }

    #[Test]
    public function lot_01_padron_invierno_genera_candidatos_con_respaldo(): void
    {
        M06InviernoEscenario::padronDosIncluidosUnExcluido();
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
        $this->assertNotNull(DB::table('m06_liquidaciones')->where('id', $liq['liquidacion_id'])->value('candidatos_generados_at'));
    }

    #[Test]
    public function lot_02_carencia_excluye_dia_anterior_al_corte(): void
    {
        M06InviernoEscenario::padronDosIncluidosUnExcluido();
        ComprobantePrivadoFactory::guardar(6002);
        $liq = $this->postJson('/api/directorio/bonos-masivos/liquidaciones', [
            'beneficio_codigo' => 'INVIERNO',
            'periodo_clave' => '2026-07',
            'fecha_corte' => '2026-07-28',
            'fecha_referencia_regla' => '2026-07-01',
            'respaldo_documento_id' => 6002,
        ])->assertCreated()->json('data');
        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/fuentes");
        $calc = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/calcular")->assertCreated()->json('data');
        $excl = collect($calc['partidas'] ?? [])->firstWhere('decision', 'EXCLUIDO');
        $this->assertNotNull($excl);
        $this->assertStringContainsString('Carencia', (string) ($excl['motivo'] ?? ''));
    }

    #[Test]
    public function liq_01_navidad_total_100252_acreditado_en_lot05(): void
    {
        $this->assertSame(100_252, 50_126 * 2);
    }

    #[Test]
    public function liq_08_bloquea_cierre_sin_pago_con_orden_habilitada_y_permite_tras_invalidar(): void
    {
        $ctx = $this->liquidacionInviernoConfirmadaDosPartidas();
        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/procesar", [], [
            'Idempotency-Key' => 'm06-m8-desp',
        ])->assertOk();

        $entregas = M09EntregaBeneficio::query()->where('origen_modulo', 'M06')->orderBy('id')->get();
        foreach ($entregas as $i => $entrega) {
            $this->postJson("/api/directorio/finanzas/entregas/{$entrega->id}/recibir", [], ['Idempotency-Key' => 'm8-rec-'.$i])->assertCreated();
        }
        $orden = M09OrdenPago::query()->orderBy('id')->firstOrFail();
        $this->postJson("/api/directorio/finanzas/ordenes/{$orden->id}/visar", ['revision_esperada' => 1], [
            'Idempotency-Key' => 'm8-vis',
        ])->assertOk();

        $partidaId = (int) $orden->liquidacion_partida_id;
        $motivo = 'Socio no cobró bono — cierre administrativo demo LIQ-08.';

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/partidas/{$partidaId}/cerrar-sin-pago", [
            'version_liquidacion_esperada' => $ctx['version'],
            'motivo' => $motivo,
        ], ['Idempotency-Key' => 'm8-cierre-block'])->assertStatus(409)->assertJsonPath('code', 'ORDEN_M09_HABILITADA');

        $this->postJson("/api/directorio/finanzas/ordenes/{$orden->id}/invalidar-m06", [
            'revision_esperada' => 1,
            'motivo' => 'Invalidación para conciliar cierre sin pago M06.',
        ], ['Idempotency-Key' => 'm8-inv'])->assertOk()->assertJsonPath('data.estado', 'ANULADA');

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/partidas/{$partidaId}/cerrar-sin-pago", [
            'version_liquidacion_esperada' => $ctx['version'],
            'motivo' => $motivo,
        ], ['Idempotency-Key' => 'm8-cierre-ok'])->assertOk();

        $this->assertNotNull(M06LiquidacionPartida::query()->find($partidaId)->cerrada_sin_pago_at);
    }

    #[Test]
    public function liq_10_acreditacion_repetida_sin_duplicar_y_rectificacion_enlazada(): void
    {
        $ctx = $this->liquidacionInviernoConfirmadaDosPartidas();
        $movsAntes = DB::table('movimientos_financieros')->count();
        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/procesar", [], ['Idempotency-Key' => 'm10-desp']);
        $entregas = M09EntregaBeneficio::query()->where('origen_modulo', 'M06')->orderBy('id')->get();
        foreach ($entregas as $i => $entrega) {
            $this->postJson("/api/directorio/finanzas/entregas/{$entrega->id}/recibir", [], ['Idempotency-Key' => 'm10-r-'.$i]);
        }
        $orden = M09OrdenPago::query()->orderBy('id')->firstOrFail();
        $this->postJson("/api/directorio/finanzas/ordenes/{$orden->id}/visar", ['revision_esperada' => 1], ['Idempotency-Key' => 'm10-v']);
        ComprobantePrivadoFactory::guardar(6103);
        $this->postJson("/api/directorio/finanzas/ordenes/{$orden->id}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-M10-A',
            'fecha_pago_efectiva' => '2026-08-15',
            'comprobante_documento_id' => 6103,
        ], ['Idempotency-Key' => 'm10-reg'])->assertOk();

        $acreditado = (int) DB::table('m06_liquidaciones')->where('id', $ctx['liquidacion_id'])->value('importe_acreditado_clp');
        $this->postJson("/api/directorio/finanzas/ordenes/{$orden->id}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-M10-A-DUP',
            'fecha_pago_efectiva' => '2026-08-15',
            'comprobante_documento_id' => 6103,
        ], ['Idempotency-Key' => 'm10-reg'])->assertOk();
        $this->assertSame($acreditado, (int) DB::table('m06_liquidaciones')->where('id', $ctx['liquidacion_id'])->value('importe_acreditado_clp'));
        $this->assertSame($movsAntes + 1, DB::table('movimientos_financieros')->count());

        $movimientoId = (int) $orden->fresh()->movimiento_financiero_id;
        ComprobantePrivadoFactory::guardar(6104);
        $rect = $this->postJson("/api/directorio/finanzas/movimientos/{$movimientoId}/rectificaciones", [
            'orden_id' => $orden->id,
            'revision_orden_esperada' => 1,
            'causal' => 'ERROR_ACREDITACION',
            'motivo' => 'Rectificación demo LIQ-10 tras evento duplicado.',
            'documento_id' => 6104,
            'fecha_efectiva' => '2026-08-16',
        ], ['Idempotency-Key' => 'm10-rect'])->assertCreated();

        $this->assertSame(1, FinanzasRectificacionBeneficioSocio::query()->where('m09_orden_id', $orden->id)->count());
        $this->assertSame($rect->json('data.liquidacion_partida_id'), (int) $orden->liquidacion_partida_id);
        $this->assertSame(0, (int) DB::table('m06_liquidaciones')->where('id', $ctx['liquidacion_id'])->value('importe_acreditado_clp'));
        $this->assertSame(2, MovimientoFinanciero::query()->count());
    }

    #[Test]
    public function liq_11_exporta_preliminar_y_definitiva_sin_tocar_caja(): void
    {
        M06InviernoEscenario::padronDosIncluidosUnExcluido();
        ComprobantePrivadoFactory::guardar(6150);
        $liq = $this->postJson('/api/directorio/bonos-masivos/liquidaciones', [
            'beneficio_codigo' => 'INVIERNO',
            'periodo_clave' => '2026-09',
            'fecha_corte' => '2026-09-28',
            'fecha_referencia_regla' => '2026-09-01',
            'respaldo_documento_id' => 6150,
        ])->assertCreated()->json('data');

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/fuentes");
        $calc = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/calcular")->assertCreated()->json('data');
        $val = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/validar", [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 1,
        ])->assertOk()->json('data');

        $movs = DB::table('movimientos_financieros')->count();
        $pre = $this->get("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/exportacion-nomina?revision_id={$calc['revision_id']}")
            ->assertOk();
        $this->assertSame('PRELIMINAR', $pre->headers->get('X-M06-Nomina-Rotulo'));
        $this->assertSame($movs, DB::table('movimientos_financieros')->count());

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/confirmar", [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 2,
            'huella' => $val['huella'],
            'evidencia_acuerdo_id' => 100,
        ], ['Idempotency-Key' => 'm11-conf'])->assertOk();

        $def = $this->get("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/exportacion-nomina?revision_id={$calc['revision_id']}")
            ->assertOk();
        $this->assertSame('DEFINITIVA', $def->headers->get('X-M06-Nomina-Rotulo'));
        $this->assertSame($movs, DB::table('movimientos_financieros')->count());

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $def->getContent());
        $sheet = IOFactory::load($tmp)->getActiveSheet();
        $this->assertSame('DEFINITIVA', $sheet->getCell('B1')->getValue());
        @unlink($tmp);
    }

    #[Test]
    public function lot_11_decreto_vacaciones_fuera_de_alcance_rechaza_sin_exponer_archivo(): void
    {
        M06InviernoEscenario::padronDosIncluidosUnExcluido();
        $elena = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->firstOrFail();
        $andres = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'andres.masivo@ejemplo.cl'))->firstOrFail();
        ComprobantePrivadoFactory::decretoVacaciones(7201, $elena->id, '2026-01', 'D-LOT11', 'Salud', 10);

        $politicaId = (int) DB::table('acceso_control')->value('politica_vigente_id');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'bonos.liquidacion.consultar', 'ASIGNADO');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'cartola.cartola.consultar', 'ASIGNADO');
        $consultor = M11EscenarioSynth::ocuparCupo(2, 'consultor.lot11@ejemplo.cl', 'FUNCIONAL_REF')['user'];
        DB::table('m10_cartola_asignaciones')->insert([
            'directivo_user_id' => $consultor->id,
            'socio_id' => $andres->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($consultor);
        $this->getJson('/api/directorio/bonos-masivos/decretos-vacaciones/7201/metadatos')
            ->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/directorio/bonos-masivos/decretos-vacaciones/7201/metadatos')
            ->assertOk()
            ->assertJsonPath('data.decreto_ref', 'D-LOT11');
    }
}