<?php

namespace Tests\Feature;

use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M05BeneficioEnfermedadCatastroficaFlujoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $socioUser;

    private Socio $socio;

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
        $this->socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->socio = Socio::query()->where('user_id', $this->socioUser->id)->firstOrFail();
        $this->socio->update(['fecha_habilitacion_beneficios' => now()->subYear()->toDateString()]);
    }

    private function publicarEnfermedad(): void
    {
        Sanctum::actingAs($this->admin);
        $baseId = (int) $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'BASE_ENFERMEDAD_CATASTROFICA',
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
        ], ['Idempotency-Key' => 'ben08-base']);

        $benId = (int) $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'ENFERMEDAD_CATASTROFICA',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
        ])->json('data.regla_id');
        $vBen = $this->postJson("/api/directorio/configuracion/reglas/{$benId}/versiones")->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$benId}/versiones/{$vBen['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'modalidad' => 'INDIVIDUAL',
                'clasificacion_operativa_defecto' => 'CATASTROFICA_POR_VALIDAR',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '100.0000',
                    'base_codigo' => 'BASE_ENFERMEDAD_CATASTROFICA',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'requisitos_documento' => ['certificado_especialista', 'informe_especialista'],
                'requisitos_documento_uno_de' => true,
                'requiere_carga' => false,
                'otorgamiento_unidad' => 'EVENTO',
            ],
        ]);
        $this->postJson("/api/directorio/configuracion/reglas/{$benId}/versiones/{$vBen['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST',
            'motivo' => 'BEN-08',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben08-pub']);
    }

    #[Test]
    public function enfermedad_catastrofica_100pct_acceso_clinico_y_sin_datos_en_bitacora(): void
    {
        $this->publicarEnfermedad();
        Sanctum::actingAs($this->socioUser);
        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'ENFERMEDAD_CATASTROFICA'])->json('data.id');
        $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'fecha_evento' => '2026-05-10',
        ]);
        $docId = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/documentos", [
            'proposito' => 'informe_especialista',
            'archivo' => UploadedFile::fake()->create('informe-oncologia.pdf', 10, 'application/pdf'),
        ])->json('data.documento_id');

        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->json('data');
        $this->assertSame(400_000, (int) $prev['calculo']['importe_redondeado_clp']);

        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
            'version_esperada' => 3,
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
            'documento_ids' => [$docId],
        ], ['Idempotency-Key' => 'ben08-env'])->assertOk();

        $bitacora = DB::table('m12_bitacora_eventos')->where('accion', 'SOLICITUD_ENVIADA')->latest('id')->first();
        $cambio = json_decode((string) $bitacora->cambio, true);
        $this->assertStringNotContainsString('oncologia', strtolower(json_encode($cambio)));

        $otro = User::query()->where('email', 'nuevo.socio@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($otro);
        $this->getJson("/api/directorio/beneficios/solicitudes/{$id}/documentos/{$docId}/descarga")->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->get("/api/directorio/beneficios/solicitudes/{$id}/documentos/{$docId}/descarga")->assertOk();
    }
}