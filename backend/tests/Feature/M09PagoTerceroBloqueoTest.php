<?php

namespace Tests\Feature;

use App\Models\M09EntregaBeneficio;
use App\Models\M09EntregaDestinatarioPrivado;
use App\Models\M09OrdenPago;
use App\Models\MovimientoFinanciero;
use App\Models\Socio;
use App\Models\User;
use App\Services\M04\SaludCupoProyeccionService;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\M05NacimientoEscenario;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M09PagoTerceroBloqueoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Socio $causante;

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
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->causante = Socio::query()->where('user_id', $socioUser->id)->firstOrFail();
        $this->causante->update([
            'fecha_habilitacion_beneficios' => '2025-01-01',
            'fecha_ingreso' => '2020-01-01',
            'fecha_cese' => null,
        ]);
        $this->causante->cargasFamiliares()->firstOrCreate(
            ['run' => '22.222.222-2'],
            ['nombre' => 'Hija Demo', 'estado' => 'vigente'],
        );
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
            'motivo' => 'Base',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben07-base-blk']);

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
            'motivo' => 'BEN-07',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben07-pub-blk']);
    }

    /**
     * @return array{solicitud_id: int, entrega_id: int}
     */
    private function expedienteAprobadoConEntrega(): array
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
                'nombre' => 'Herederos Unión',
                'run' => '12.345.678-9',
                'relacion' => 'sucesion',
            ],
        ]);
        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar", [])->json('data');
        $this->postJson("/api/directorio/beneficios/registros-administrativos/{$id}/enviar", [
            'version_esperada' => $prev['revision'],
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
            'documento_ids' => [$docId],
        ], ['Idempotency-Key' => 'ben07-blk-env'])->assertOk();
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/tomar", ['revision_expediente_esperada' => 1]);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => 1,
            'causal' => 'Aprobación BEN-07 bloqueo M09',
            'mensaje_socio' => 'Aprobado',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben07-blk-apr'])->assertOk();
        $entregaId = (int) M09EntregaBeneficio::query()->where('beneficio_solicitud_id', $id)->value('id');

        return ['solicitud_id' => $id, 'entrega_id' => $entregaId];
    }

    /**
     * @return array{orden_id: int, entrega_id: int, solicitud_id: int}
     */
    private function recibirYVisar(): array
    {
        $ctx = $this->expedienteAprobadoConEntrega();
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/finanzas/entregas/{$ctx['entrega_id']}/recibir", [], [
            'Idempotency-Key' => 'rec-terc-blk',
        ])->assertCreated();
        $orden = M09OrdenPago::query()->firstOrFail();
        $this->postJson("/api/directorio/finanzas/ordenes/{$orden->id}/visar", [
            'revision_esperada' => 1,
        ], ['Idempotency-Key' => 'vis-terc-blk'])->assertOk();

        return [
            'orden_id' => (int) $orden->id,
            'entrega_id' => $ctx['entrega_id'],
            'solicitud_id' => $ctx['solicitud_id'],
        ];
    }

    #[Test]
    public function bloquea_acreditacion_si_falta_vinculo_privado_en_entrega(): void
    {
        $this->publicarAfiliado();
        $ctx = $this->recibirYVisar();
        M09EntregaDestinatarioPrivado::query()->where('entrega_id', $ctx['entrega_id'])->delete();
        ComprobantePrivadoFactory::guardar(9401);
        $movsAntes = MovimientoFinanciero::query()->count();

        $this->postJson("/api/directorio/finanzas/ordenes/{$ctx['orden_id']}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-BLK-NO-VINC',
            'fecha_pago_efectiva' => now()->toDateString(),
            'comprobante_documento_id' => 9401,
        ], ['Idempotency-Key' => 'reg-blk-1'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DESTINATARIO_NO_VINCULADO');

        $orden = M09OrdenPago::query()->findOrFail($ctx['orden_id']);
        $this->assertSame('LISTA_PAGO', $orden->estado);
        $this->assertSame($movsAntes, MovimientoFinanciero::query()->count());
    }

    #[Test]
    public function bloquea_si_autorizacion_obsoleta_por_hash(): void
    {
        $this->publicarAfiliado();
        $ctx = $this->recibirYVisar();
        M09OrdenPago::query()->whereKey($ctx['orden_id'])->update([
            'autorizacion_destinatario_hash' => hash('sha256', 'hash-viejo'),
        ]);
        ComprobantePrivadoFactory::guardar(9402);

        $this->postJson("/api/directorio/finanzas/ordenes/{$ctx['orden_id']}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-BLK-OBS',
            'fecha_pago_efectiva' => now()->toDateString(),
            'comprobante_documento_id' => 9402,
        ], ['Idempotency-Key' => 'reg-blk-2'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'AUTORIZACION_OBSOLETA');
    }

    #[Test]
    public function orden_legada_sin_hash_se_vincula_al_visar(): void
    {
        $this->publicarAfiliado();
        $ctx = $this->expedienteAprobadoConEntrega();
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/finanzas/entregas/{$ctx['entrega_id']}/recibir", [], [
            'Idempotency-Key' => 'rec-legado',
        ])->assertCreated();
        $orden = M09OrdenPago::query()->firstOrFail();
        $orden->update([
            'pago_a_tercero' => false,
            'autorizacion_destinatario_hash' => null,
            'revision_origen_expediente' => null,
        ]);
        $this->postJson("/api/directorio/finanzas/ordenes/{$orden->id}/visar", [
            'revision_esperada' => 1,
        ], ['Idempotency-Key' => 'vis-legado'])->assertOk();
        $orden->refresh();
        $this->assertNotNull($orden->autorizacion_destinatario_hash);
        $this->assertTrue($orden->pago_a_tercero);
    }

    #[Test]
    public function beneficio_ordinario_m05_no_exige_pago_tercero(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $socioUser, $this->causante);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/tomar", [
            'revision_expediente_esperada' => $ctx['revision_expediente'],
        ]);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => $ctx['revision_expediente'],
            'causal' => 'Acta sintética ordinaria',
            'mensaje_socio' => 'Beneficio aprobado.',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'apr-ord-blk'])->assertOk();

        $entregaId = (int) M09EntregaBeneficio::query()->where('beneficio_solicitud_id', $ctx['solicitud_id'])->value('id');
        $this->postJson("/api/directorio/finanzas/entregas/{$entregaId}/recibir", [], ['Idempotency-Key' => 'rec-ord']);
        $ordenId = (int) M09OrdenPago::query()->orderByDesc('id')->value('id');
        $orden = M09OrdenPago::query()->findOrFail($ordenId);
        $this->assertFalse($orden->pago_a_tercero);

        $cupoAntes = app(SaludCupoProyeccionService::class)->resumenCupo($this->causante, (int) now()->year);
        ComprobantePrivadoFactory::guardar(9403);
        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/visar", ['revision_esperada' => 1], ['Idempotency-Key' => 'v-ord']);
        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-ORD-M05',
            'fecha_pago_efectiva' => now()->toDateString(),
            'comprobante_documento_id' => 9403,
        ], ['Idempotency-Key' => 'r-ord'])->assertOk();
        $cupoDespues = app(SaludCupoProyeccionService::class)->resumenCupo($this->causante, (int) now()->year);
        $this->assertSame($cupoAntes['disponible_clp'], $cupoDespues['disponible_clp']);
    }
}