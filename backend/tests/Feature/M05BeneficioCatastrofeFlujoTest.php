<?php

namespace Tests\Feature;

use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M05BeneficioCatastrofeFlujoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $socioUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        M11EscenarioSynth::evidenciaActoPolitica(100);
        $this->socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        Socio::query()->where('user_id', $this->socioUser->id)->firstOrFail()
            ->update(['fecha_habilitacion_beneficios' => now()->subYear()->toDateString()]);
    }

    private function publicarCatastrofe(): void
    {
        Sanctum::actingAs($this->admin);
        $baseId = (int) $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'BASE_CATASTROFE_SINIESTRO',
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
        ], ['Idempotency-Key' => 'ben09-base']);

        $benId = (int) $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'CATASTROFE_SINIESTRO',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
        ])->json('data.regla_id');
        $vBen = $this->postJson("/api/directorio/configuracion/reglas/{$benId}/versiones")->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$benId}/versiones/{$vBen['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'modalidad' => 'INDIVIDUAL',
                'fuentes_informe_admitidas' => ['FIBE', 'BOMBEROS', 'DIDECO'],
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '50.0000',
                    'base_codigo' => 'BASE_CATASTROFE_SINIESTRO',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'requisitos_documento' => ['certificado_fibe', 'informe_tecnico_institucion'],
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
            'motivo' => 'BEN-09',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben09-pub']);
    }

    private function borradorConFuente(string $fuente): int
    {
        Sanctum::actingAs($this->socioUser);
        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'CATASTROFE_SINIESTRO'])->json('data.id');
        $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'fecha_evento' => '2026-07-01',
            'evento_catastrofe' => 'INCENDIO_ESTRUCTURAL',
            'fuente_informe' => $fuente,
            'afectacion_acreditada' => 'Vivienda principal',
        ]);

        return $id;
    }

    #[Test]
    public function catastrofe_fibe_y_informe_habilitado_50pct(): void
    {
        $this->publicarCatastrofe();
        $id = $this->borradorConFuente('FIBE');
        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/documentos", [
            'proposito' => 'certificado_fibe',
            'archivo' => UploadedFile::fake()->create('fibe.pdf', 8, 'application/pdf'),
        ]);
        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->json('data');
        $this->assertSame(200_000, (int) $prev['calculo']['importe_redondeado_clp']);
    }

    #[Test]
    public function catastrofe_informe_dideco_habilitado(): void
    {
        $this->publicarCatastrofe();
        $id = $this->borradorConFuente('DIDECO');
        $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 2,
            'fecha_evento' => '2026-07-01',
            'evento_catastrofe' => 'INUNDACION',
            'fuente_informe' => 'DIDECO',
            'afectacion_acreditada' => 'Sector rural',
        ])->assertOk();
    }

    #[Test]
    public function catastrofe_fuente_no_autorizada_rechaza(): void
    {
        $this->publicarCatastrofe();
        Sanctum::actingAs($this->socioUser);
        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'CATASTROFE_SINIESTRO'])->json('data.id');
        $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'fecha_evento' => '2026-07-01',
            'evento_catastrofe' => 'SISMO',
            'fuente_informe' => 'MUNICIPIO_AJENO',
            'afectacion_acreditada' => 'Taller',
        ])->assertStatus(422);
    }
}