<?php

namespace Tests\Feature;

use App\Models\M09EntregaBeneficio;
use App\Models\M09EntregaDestinatarioPrivado;
use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M05BeneficioFallecimientoAfiliadoFlujoTest extends TestCase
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
        ], ['Idempotency-Key' => 'ben07-base']);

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
        ], ['Idempotency-Key' => 'ben07-pub']);
    }

    private function expedienteEnviado(bool $destinatarioVerificado): int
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
        if ($destinatarioVerificado) {
            $this->patchJson("/api/directorio/beneficios/solicitudes/{$id}/destinatario-pago", [
                'verificado' => true,
                'destinatario_pago_privado' => [
                    'nombre' => 'Herederos Unión',
                    'run' => '12.345.678-9',
                    'relacion' => 'sucesion',
                ],
            ]);
        }
        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar", [])->assertOk()->json('data');
        $this->postJson("/api/directorio/beneficios/registros-administrativos/{$id}/enviar", [
            'version_esperada' => $prev['revision'],
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
            'documento_ids' => [$docId],
        ], ['Idempotency-Key' => 'ben07-env-'.($destinatarioVerificado ? 'v' : 'nv')])->assertOk();

        return $id;
    }

    #[Test]
    public function afiliado_sin_destinatario_verificado_no_crea_entrega_m09(): void
    {
        $this->publicarAfiliado();
        $id = $this->expedienteEnviado(false);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/tomar", ['revision_expediente_esperada' => 1]);
        $res = $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => 1,
            'causal' => 'Aprobación sin pago hasta verificar destinatario',
            'mensaje_socio' => 'Expediente aprobado sin orden de pago pendiente de verificación.',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben07-apr-sin'])->assertOk();

        $this->assertNull($res->json('data.entrega_m09'));
        $this->assertDatabaseMissing('m09_entregas_beneficio', ['beneficio_solicitud_id' => $id]);
        $this->assertSame('DESTINATARIO_SIN_VERIFICAR', $res->json('data.motivo_revision_destinatario'));
    }

    #[Test]
    public function afiliado_con_destinatario_verificado_crea_entrega_y_privado_m09(): void
    {
        $this->publicarAfiliado();
        $id = $this->expedienteEnviado(true);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/tomar", ['revision_expediente_esperada' => 1]);
        $res = $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => 1,
            'causal' => 'Aprobación con destinatario verificado para M09',
            'mensaje_socio' => 'Beneficio aprobado; Finanzas tramitará pago al destinatario acreditado.',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben07-apr-con'])->assertOk();

        $entregaId = (int) $res->json('data.entrega_m09.entrega_id');
        $this->assertGreaterThan(0, $entregaId);
        $this->assertTrue(M09EntregaDestinatarioPrivado::query()->where('entrega_id', $entregaId)->exists());
        $priv = M09EntregaDestinatarioPrivado::query()->where('entrega_id', $entregaId)->firstOrFail();
        $datos = decrypt($priv->datos_cifrados);
        $this->assertSame('12.345.678-9', $datos['run']);
        $this->assertSame(200_000, (int) M09EntregaBeneficio::query()->find($entregaId)->importe_clp);
    }
}