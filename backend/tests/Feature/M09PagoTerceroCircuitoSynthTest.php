<?php

namespace Tests\Feature;

use App\Models\M09EntregaBeneficio;
use App\Models\M09OrdenPago;
use App\Models\M12BitacoraEvento;
use App\Models\MovimientoFinanciero;
use App\Models\Socio;
use App\Models\User;
use App\Services\M09\M09PagoTerceroAutorizacionService;
use App\Services\M12\M12BitacoraEscritor;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\TestCase;
use Tests\Support\M11EscenarioSynth;

class M09PagoTerceroCircuitoSynthTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Socio $causante;

    private string $runSecreto = '12.345.678-9';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Config::set('bienestar.m09.pago_tercero_sintetico', true);
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        M11EscenarioSynth::evidenciaActoPolitica(100);
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->causante = Socio::query()->where('user_id', $socioUser->id)->firstOrFail();
        $this->causante->update([
            'fecha_habilitacion_beneficios' => '2025-01-01',
            'fecha_ingreso' => '2020-01-01',
            'fecha_cese' => null,
        ]);
        $this->publicarAfiliado();
    }

    private function publicarAfiliado(): void
    {
        Sanctum::actingAs($this->admin);
        $baseId = (int) $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'BASE_FALLECIMIENTO_AFILIADO',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->json('data.regla_id');
        $vBase = $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'concepto' => 'Base',
                'base_clp' => 400_000,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'TEST',
            ],
        ]);
        $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST',
            'motivo' => 'Base circuito',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben07-base-circ']);

        $benId = (int) $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'FALLECIMIENTO_AFILIADO',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
        ])->json('data.regla_id');
        $vBen = $this->postJson("/api/directorio/configuracion/reglas/{$benId}/versiones")->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$benId}/versiones/{$vBen['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'modalidad' => 'INDIVIDUAL',
                'elegibilidad' => ['fecha_referencia_m02' => '2026-06-01'],
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '50.0000',
                    'base_codigo' => 'BASE_FALLECIMIENTO_AFILIADO',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'requisitos_documento' => ['certificado_defuncion_afiliado'],
                'requiere_carga' => false,
                'otorgamiento_unidad' => 'EVENTO',
            ],
        ]);
        $this->postJson("/api/directorio/configuracion/reglas/{$benId}/versiones/{$vBen['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST',
            'motivo' => 'BEN-07 circuito',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben07-pub-circ']);
    }

    /**
     * @return array{solicitud_id: int, entrega_id: int}
     */
    private function expedienteAprobado(): array
    {
        Sanctum::actingAs($this->admin);
        $id = (int) $this->postJson('/api/directorio/beneficios/registros-administrativos', [
            'socio_causante_id' => $this->causante->id,
        ])->json('data.id');
        $this->patchJson("/api/directorio/beneficios/registros-administrativos/{$id}", [
            'version_esperada' => 1,
            'fecha_evento' => '2026-06-15',
        ]);
        $docId = $this->postJson("/api/directorio/beneficios/registros-administrativos/{$id}/documentos", [
            'proposito' => 'certificado_defuncion_afiliado',
            'archivo' => UploadedFile::fake()->create('defuncion.pdf', 8, 'application/pdf'),
        ])->json('data.documento_id');
        $this->patchJson("/api/directorio/beneficios/solicitudes/{$id}/destinatario-pago", [
            'verificado' => true,
            'destinatario_pago_privado' => [
                'nombre' => 'Herederos Union E2E',
                'run' => $this->runSecreto,
                'relacion' => 'sucesion',
            ],
        ]);
        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar", [])->json('data');
        $this->postJson("/api/directorio/beneficios/registros-administrativos/{$id}/enviar", [
            'version_esperada' => $prev['revision'],
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
            'documento_ids' => [$docId],
        ], ['Idempotency-Key' => 'ben07-circ-env'])->assertOk();
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/tomar", ['revision_expediente_esperada' => 1]);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => 1,
            'causal' => 'Aprobación circuito M09 tercero',
            'mensaje_socio' => 'Beneficio aprobado con pago a tercero.',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben07-circ-apr'])->assertOk();
        $entregaId = (int) M09EntregaBeneficio::query()->where('beneficio_solicitud_id', $id)->value('id');

        return ['solicitud_id' => $id, 'entrega_id' => $entregaId];
    }

    /**
     * @return array{orden_id: int, solicitud_id: int}
     */
    private function hastaVisado(): array
    {
        $ctx = $this->expedienteAprobado();
        $this->postJson("/api/directorio/finanzas/entregas/{$ctx['entrega_id']}/recibir", [], [
            'Idempotency-Key' => 'rec-circ',
        ])->assertCreated();
        $orden = M09OrdenPago::query()->firstOrFail();
        $this->assertTrue($orden->pago_a_tercero);
        $this->assertSame(1, (int) $orden->revision_origen_expediente);
        $this->postJson("/api/directorio/finanzas/ordenes/{$orden->id}/visar", [
            'revision_esperada' => 1,
        ], ['Idempotency-Key' => 'vis-circ'])->assertOk();

        return ['orden_id' => (int) $orden->id, 'solicitud_id' => $ctx['solicitud_id']];
    }

    #[Test]
    public function circuito_sintetico_acredita_con_respaldo_verificable(): void
    {
        $ctx = $this->hastaVisado();
        $synth = $this->getJson("/api/directorio/finanzas/ordenes/{$ctx['orden_id']}/pago-tercero-sintetico")->assertOk();
        $this->assertSame('6789', $synth->json('data.huella_run'));
        $this->assertStringNotContainsString('Herederos', json_encode($synth->json()));
        $this->assertStringNotContainsString($this->runSecreto, json_encode($synth->json()));

        ComprobantePrivadoFactory::guardar(9500);
        $reg = $this->postJson("/api/directorio/finanzas/ordenes/{$ctx['orden_id']}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-BEN07-CIRC',
            'fecha_pago_efectiva' => '2026-06-22',
            'comprobante_documento_id' => 9500,
        ], ['Idempotency-Key' => 'reg-circ'])->assertOk();

        $this->assertSame('PAGADO_ACREDITADO', $reg->json('data.estado'));
        $this->assertSame(1, MovimientoFinanciero::query()->where('referencia', 'TR-BEN07-CIRC')->count());
        $bitacora = M12BitacoraEvento::query()->where('accion', 'PAGO_BENEFICIO_ACREDITADO')->latest('id')->first();
        $this->assertNotNull($bitacora);
        $cambio = $bitacora->cambio;
        $this->assertTrue($cambio['pago_a_tercero'] ?? false);
        $this->assertStringNotContainsString('Herederos', json_encode($cambio));

        $this->postJson("/api/directorio/finanzas/ordenes/{$ctx['orden_id']}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-BEN07-CIRC',
            'fecha_pago_efectiva' => '2026-06-22',
            'comprobante_documento_id' => 9500,
        ], ['Idempotency-Key' => 'reg-circ'])->assertOk();
        $this->assertSame(1, MovimientoFinanciero::query()->where('referencia', 'TR-BEN07-CIRC')->count());
    }

    #[Test]
    public function cambio_destinatario_invalida_visacion_y_exige_revision(): void
    {
        $ctx = $this->hastaVisado();
        $this->patchJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/destinatario-pago", [
            'verificado' => true,
            'destinatario_pago_privado' => [
                'nombre' => 'Otro Beneficiario',
                'run' => '98.765.432-1',
                'relacion' => 'sucesion',
            ],
        ])->assertOk();

        $orden = M09OrdenPago::query()->findOrFail($ctx['orden_id']);
        $this->assertSame('PENDIENTE_VISACION', $orden->estado);
        $this->assertSame(2, (int) $orden->revision);

        ComprobantePrivadoFactory::guardar(9501);
        $this->postJson("/api/directorio/finanzas/ordenes/{$ctx['orden_id']}/registrar", [
            'revision_esperada' => 2,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-SIN-VIS-2',
            'fecha_pago_efectiva' => now()->toDateString(),
            'comprobante_documento_id' => 9501,
        ], ['Idempotency-Key' => 'reg-sv2'])->assertStatus(409);
    }

    #[Test]
    public function fallo_m12_en_pago_tercero_revierte_operacion(): void
    {
        $ctx = $this->hastaVisado();
        ComprobantePrivadoFactory::guardar(9502);
        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        try {
            $this->postJson("/api/directorio/finanzas/ordenes/{$ctx['orden_id']}/registrar", [
                'revision_esperada' => 1,
                'cuenta_id' => 1,
                'referencia_pago' => 'TR-ROLL-T',
                'fecha_pago_efectiva' => now()->toDateString(),
                'comprobante_documento_id' => 9502,
            ], ['Idempotency-Key' => 'reg-roll-t'])->assertStatus(500);
            $orden = M09OrdenPago::query()->findOrFail($ctx['orden_id']);
            $this->assertSame('LISTA_PAGO', $orden->estado);
            $this->assertNull($orden->movimiento_financiero_id);
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }
    }

    #[Test]
    public function endpoint_sintetico_404_si_flag_apagado(): void
    {
        Config::set('bienestar.m09.pago_tercero_sintetico', false);
        $ctx = $this->hastaVisado();
        $this->getJson("/api/directorio/finanzas/ordenes/{$ctx['orden_id']}/pago-tercero-sintetico")->assertNotFound();
    }
}