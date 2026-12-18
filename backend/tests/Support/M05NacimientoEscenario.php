<?php

namespace Tests\Support;

use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

final class M05NacimientoEscenario
{
    /**
     * @return array{solicitud_id: int, revision_expediente: int, folio: string}
     */
    public static function publicarReglasYEnviarSolicitud(
        BaseTestCase $t,
        User $admin,
        User $socioUser,
        Socio $socio,
        string $fechaEvento = '2026-06-10',
        bool $sembrarReglas = true,
    ): array {
        Sanctum::actingAs($admin);
        if ($sembrarReglas && DB::table('reglas_configuracion')->where('codigo', 'BASE_NACIMIENTO')->doesntExist()) {
            self::crearReglasNacimiento($t, $admin);
        }

        Sanctum::actingAs($socioUser);
        $cargaId = (int) CargaFamiliar::query()->where('socio_id', $socio->id)->value('id');
        self::sembrarVigenciaM03SiFalta($cargaId);
        $borrador = $t->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'NACIMIENTO'])->json('data');
        $rev = $t->patchJson("/api/socio/beneficios/solicitudes/{$borrador['id']}", [
            'version_esperada' => 1,
            'fecha_evento' => $fechaEvento,
            'carga_id' => $cargaId,
        ])->json('data.revision');
        $t->postJson("/api/socio/beneficios/solicitudes/{$borrador['id']}/documentos", [
            'proposito' => 'certificado_nacimiento',
            'archivo' => UploadedFile::fake()->create('cert.pdf', 10, 'application/pdf'),
        ]);
        $prev = $t->postJson("/api/socio/beneficios/solicitudes/{$borrador['id']}/previsualizar")->json('data');
        $enviado = $t->postJson("/api/socio/beneficios/solicitudes/{$borrador['id']}/enviar", [
            'version_esperada' => $rev + 1,
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
        ], ['Idempotency-Key' => 'm05-helper-envio-'.$fechaEvento])->json('data');

        return [
            'solicitud_id' => (int) $borrador['id'],
            'revision_expediente' => (int) $enviado['revision_expediente'],
            'folio' => (string) $enviado['folio'],
        ];
    }

    public static function sembrarVigenciaM03SiFalta(int $cargaId, string $desde = '2020-01-01'): void
    {
        if (DB::table('carga_familiar_vigencias')->where('carga_id', $cargaId)->exists()) {
            return;
        }
        DB::table('carga_familiar_vigencias')->insert([
            'carga_id' => $cargaId,
            'desde' => $desde,
            'hasta_exclusivo' => null,
            'fuente' => 'M03_SYNTH',
            'identidad_version_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function publicarReglasNacimientoSoloSiFaltan(BaseTestCase $t, User $admin): void
    {
        if (DB::table('reglas_configuracion')->where('codigo', 'NACIMIENTO')->exists()) {
            return;
        }
        self::crearReglasNacimiento($t, $admin);
    }

    private static function crearReglasNacimiento(BaseTestCase $t, User $admin): void
    {
        Sanctum::actingAs($admin);
        $baseId = $t->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'BASE_NACIMIENTO',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->assertCreated()->json('data.regla_id');

        $vBase = $t->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->assertCreated()->json('data');
        $t->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'concepto' => 'Base nacimiento',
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
            'fuente_ref' => 'TEST-BASE',
            'motivo' => 'Base M05',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm05-base-pub-helper'])->assertCreated();

        $navId = $t->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'NACIMIENTO',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
        ])->assertCreated()->json('data.regla_id');

        $vNav = $t->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones")->assertCreated()->json('data');
        $t->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones/{$vNav['version_id']}/publicar", [
            'revision_esperada' => 1,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST-NAC',
            'motivo' => 'Nacimiento M05',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm05-nac-pub-helper'])->assertCreated();
    }

    public static function publicarNuevaBase(BaseTestCase $t, User $admin, int $baseClp, string $fechaDesde = '2026-06-15'): void
    {
        Sanctum::actingAs($admin);
        $baseId = (int) DB::table('reglas_configuracion')->where('codigo', 'BASE_NACIMIENTO')->value('id');
        $vBase = $t->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->assertCreated()->json('data');
        $t->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'concepto' => 'Base revisada',
                'base_clp' => $baseClp,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'TEST-REV',
            ],
        ])->assertOk();
        $agenda = (int) DB::table('reglas_configuracion')->where('id', $baseId)->value('revision_agenda');
        $t->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => $agenda,
            'fecha_desde' => $fechaDesde,
            'fuente_ref' => 'REV',
            'motivo' => 'Revisión',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm05-rev-'.$baseClp])->assertCreated();
    }
}