<?php

namespace Tests\Support;

use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

final class M05EscolaridadEscenario
{
    /**
     * @return array{solicitud_id: int, revision_expediente: int}
     */
    public static function publicarReglasYEnviarSolicitud(
        BaseTestCase $t,
        User $admin,
        User $socioUser,
        Socio $socio,
    ): array {
        self::publicarReglasEscolaridadSoloSiFaltan($t, $admin);
        Sanctum::actingAs($socioUser);
        $cargaId = (int) CargaFamiliar::query()->create([
            'socio_id' => $socio->id,
            'nombre' => 'Hijo escolaridad demo',
            'run' => '17.777.777-7',
            'estado' => 'vigente',
            'fecha_nacimiento' => '2002-03-15',
        ])->id;

        $id = (int) $t->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'ESCOLARIDAD'])->json('data.id');
        $rev = $t->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'periodo_escolar' => '2026',
            'categoria_estudio' => 'superior',
            'carga_id' => $cargaId,
            'fecha_referencia_regla' => '2026-03-15',
        ])->assertOk()->json('data.revision');

        $t->postJson("/api/socio/beneficios/solicitudes/{$id}/documentos", [
            'proposito' => 'certificado_alumno_regular',
            'archivo' => UploadedFile::fake()->create('alumno.pdf', 10, 'application/pdf'),
        ])->assertCreated();

        $prev = $t->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->assertOk()->json('data');
        $enviado = $t->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
            'version_esperada' => $rev + 1,
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
            'documento_ids' => $prev['documento_ids'],
        ], ['Idempotency-Key' => 'demo-esc-env-'.uniqid()])->assertOk()->json('data');

        return [
            'solicitud_id' => $id,
            'revision_expediente' => (int) $enviado['revision_expediente'],
        ];
    }

    public static function publicarReglasEscolaridadSoloSiFaltan(BaseTestCase $t, User $admin): void
    {
        if (DB::table('reglas_configuracion')->where('codigo', 'ESCOLARIDAD')->exists()) {
            return;
        }
        Sanctum::actingAs($admin);
        $baseId = $t->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'BASE_ESCOLARIDAD',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->assertCreated()->json('data.regla_id');

        $vBase = $t->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->assertCreated()->json('data');
        $t->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'concepto' => 'Base escolaridad',
                'base_clp' => 400_000,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'TEST',
            ],
        ])->assertOk();

        $t->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST-BASE-ESC',
            'motivo' => 'Base escolaridad demo',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm05-esc-base-demo'])->assertCreated();

        $escId = $t->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'ESCOLARIDAD',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
        ])->assertCreated()->json('data.regla_id');

        $vEsc = $t->postJson("/api/directorio/configuracion/reglas/{$escId}/versiones")->assertCreated()->json('data');
        $t->patchJson("/api/directorio/configuracion/reglas/{$escId}/versiones/{$vEsc['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'modalidad' => 'INDIVIDUAL',
                'etiqueta' => 'Escolaridad',
                'referencia_devengo' => 'PRIMERA_QUINCENA_ABRIL',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '8.0000',
                    'base_codigo' => 'BASE_ESCOLARIDAD',
                    'criterio_periodo' => 'FECHA_REFERENCIA',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'elegibilidad' => [
                    'edad_max_inclusive_anos' => 24,
                    'fecha_evaluacion_edad' => '2026-03-15',
                ],
                'requisitos_documento' => ['certificado_alumno_regular'],
                'requiere_carga' => true,
                'otorgamiento_unidad' => 'PERIODO_ESCOLAR',
            ],
        ])->assertOk();

        $t->postJson("/api/directorio/configuracion/reglas/{$escId}/versiones/{$vEsc['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST-ESC',
            'motivo' => 'Escolaridad demo municipal',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm05-esc-pub-demo'])->assertCreated();
    }
}