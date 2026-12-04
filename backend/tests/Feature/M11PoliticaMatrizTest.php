<?php

namespace Tests\Feature;

use App\Enums\AlcanceM11;
use App\Models\M11EventoAuditoria;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M11\Cupos\M11EventoAuditoriaRegistro;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M11PoliticaMatrizTest extends TestCase
{
    use RefreshDatabase;

    private const EVIDENCIA = 91004;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    private function headers(string $clave): array
    {
        return ['Idempotency-Key' => $clave];
    }

    /**
     * @return array{politicaId: int, admin: User, destino: User, ocupAdmin: int, ocupDestino: int}
     */
    private function escenarioBase(): array
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        M11EscenarioSynth::vincularRolCupo($politicaId, 6, 'FUNCIONAL_REF');
        M11EscenarioSynth::politicaDelegable($politicaId, 6, 'reembolsos.solicitud.revisar', 'ASIGNADO');

        ['user' => $admin, 'ocupacion_id' => $ocupAdmin] = M11EscenarioSynth::ocuparCupo(1, 'admin.pol@synth', 'ADMIN_COMITE');
        ['user' => $destino, 'ocupacion_id' => $ocupDestino] = M11EscenarioSynth::ocuparCupo(6, 'destino.pol@synth', 'FUNCIONAL_REF');
        M11EscenarioSynth::evidenciaActoPolitica(self::EVIDENCIA);
        M11EscenarioSynth::evidenciaActoDelegacion(91003, $destino->id);

        return compact('politicaId', 'admin', 'destino', 'ocupAdmin', 'ocupDestino');
    }

    #[Test]
    public function borrador_copia_matriz_vigente(): void
    {
        ['admin' => $admin, 'politicaId' => $politicaId] = $this->escenarioBase();
        $countVigente = DB::table('rol_permiso')->where('politica_id', $politicaId)->count();

        Sanctum::actingAs($admin);
        $vc = M11EscenarioSynth::versionControl();
        $res = $this->postJson('/api/directorio/seguridad/politicas', [
            'version_control' => $vc,
            'motivo' => 'Borrador prueba',
        ], $this->headers('borrador-copia'))->assertCreated();

        $borradorId = (int) $res->json('data.politica_id');
        $this->assertSame($countVigente, DB::table('rol_permiso')->where('politica_id', $borradorId)->count());
        $this->assertSame('BORRADOR', DB::table('politicas_acceso')->where('id', $borradorId)->value('estado'));
    }

    #[Test]
    public function acc_09_publicacion_revision_obsoleta_no_altera_vigente(): void
    {
        ['admin' => $admin, 'politicaId' => $politicaVigente] = $this->escenarioBase();
        Sanctum::actingAs($admin);
        $vc = M11EscenarioSynth::versionControl();
        $borrador = $this->postJson('/api/directorio/seguridad/politicas', [
            'version_control' => $vc,
            'motivo' => 'Borrador ACC09',
        ], $this->headers('acc09-borrador'))->assertCreated();
        $borradorId = (int) $borrador->json('data.politica_id');
        $vc = M11EscenarioSynth::versionControl();

        $this->postJson("/api/directorio/seguridad/politicas/{$borradorId}/publicar", [
            'version_control' => $vc,
            'revision' => 99,
            'evidencia_id' => self::EVIDENCIA,
            'motivo' => 'Revisión obsoleta',
        ], $this->headers('acc09-pub'))->assertStatus(409);

        $vigenteActual = (int) DB::table('acceso_control')->where('id', 1)->value('politica_vigente_id');
        $this->assertSame($politicaVigente, $vigenteActual);
        $this->assertSame('VIGENTE', DB::table('politicas_acceso')->where('id', $politicaVigente)->value('estado'));
    }

    #[Test]
    public function sec_08_delegacion_deja_aplicar_tras_publicar(): void
    {
        [
            'admin' => $admin,
            'destino' => $destino,
            'ocupDestino' => $ocupDestino,
            'politicaId' => $politicaVigente,
        ] = $this->escenarioBase();

        Sanctum::actingAs($admin);
        $this->postJson('/api/directorio/seguridad/delegaciones', [
            'version_control' => M11EscenarioSynth::versionControl(),
            'ocupacion_destino_id' => $ocupDestino,
            'permiso_codigo' => 'reembolsos.solicitud.revisar',
            'alcance' => 'ASIGNADO',
            'desde_at' => now('UTC')->subHour()->toIso8601String(),
            'hasta_at' => now('UTC')->addMonth()->toIso8601String(),
            'evidencia_id' => 91003,
            'motivo' => 'Delegación antes de publicar',
        ], $this->headers('sec08-del'))->assertCreated();

        $aut = app(AutorizacionCapacidadM11::class);
        $this->assertTrue($aut->autorizar($destino, 'reembolsos.solicitud.revisar', AlcanceM11::Asignado, [
            'titular_user_id' => $destino->id,
        ]));

        $vc = M11EscenarioSynth::versionControl();
        $borrador = $this->postJson('/api/directorio/seguridad/politicas', [
            'version_control' => $vc,
            'motivo' => 'Nueva matriz sintética',
        ], $this->headers('sec08-borrador'))->assertCreated();
        $borradorId = (int) $borrador->json('data.politica_id');
        $revision = (int) $borrador->json('data.revision');
        $vc = M11EscenarioSynth::versionControl();

        $this->postJson("/api/directorio/seguridad/politicas/{$borradorId}/publicar", [
            'version_control' => $vc,
            'revision' => $revision,
            'evidencia_id' => self::EVIDENCIA,
            'motivo' => 'Publicación SEC-08',
        ], $this->headers('sec08-pub'))->assertOk();

        $this->assertNotSame($politicaVigente, (int) DB::table('acceso_control')->where('id', 1)->value('politica_vigente_id'));
        $this->assertFalse($aut->autorizar($destino, 'reembolsos.solicitud.revisar', AlcanceM11::Asignado, [
            'titular_user_id' => $destino->id,
        ]));
    }

    #[Test]
    public function rollback_publicacion_si_falla_auditoria(): void
    {
        ['admin' => $admin, 'politicaId' => $politicaVigente] = $this->escenarioBase();
        Sanctum::actingAs($admin);
        $vc = M11EscenarioSynth::versionControl();
        $borrador = $this->postJson('/api/directorio/seguridad/politicas', [
            'version_control' => $vc,
            'motivo' => 'Borrador rollback',
        ], $this->headers('roll-borrador'))->assertCreated();
        $borradorId = (int) $borrador->json('data.politica_id');
        $revision = (int) $borrador->json('data.revision');
        $vcAntes = M11EscenarioSynth::versionControl();

        M11EventoAuditoriaRegistro::forzarFalloEnPruebas(true);
        try {
            $this->postJson("/api/directorio/seguridad/politicas/{$borradorId}/publicar", [
                'version_control' => $vcAntes,
                'revision' => $revision,
                'evidencia_id' => self::EVIDENCIA,
                'motivo' => 'Falla auditoría política',
            ], $this->headers('roll-pub'))->assertStatus(500);
        } finally {
            M11EventoAuditoriaRegistro::forzarFalloEnPruebas(false);
        }

        $this->assertSame($politicaVigente, (int) DB::table('acceso_control')->where('id', 1)->value('politica_vigente_id'));
        $this->assertSame('BORRADOR', DB::table('politicas_acceso')->where('id', $borradorId)->value('estado'));
        $this->assertSame(0, M11EventoAuditoria::query()->where('codigo', 'POLITICA_PUBLICADA')->count());
    }

    #[Test]
    public function previsualizar_lista_delegaciones_que_dejan_aplicar(): void
    {
        ['admin' => $admin, 'ocupDestino' => $ocupDestino] = $this->escenarioBase();
        Sanctum::actingAs($admin);
        $this->postJson('/api/directorio/seguridad/delegaciones', [
            'version_control' => M11EscenarioSynth::versionControl(),
            'ocupacion_destino_id' => $ocupDestino,
            'permiso_codigo' => 'reembolsos.solicitud.revisar',
            'alcance' => 'ASIGNADO',
            'desde_at' => now('UTC')->subHour()->toIso8601String(),
            'hasta_at' => now('UTC')->addMonth()->toIso8601String(),
            'evidencia_id' => 91003,
            'motivo' => 'Para previsualización',
        ], $this->headers('prev-del'))->assertCreated();

        $vc = M11EscenarioSynth::versionControl();
        $borrador = $this->postJson('/api/directorio/seguridad/politicas', [
            'version_control' => $vc,
            'motivo' => 'Prev',
        ], $this->headers('prev-borr'))->assertCreated();
        $borradorId = (int) $borrador->json('data.politica_id');

        $prev = $this->getJson("/api/directorio/seguridad/politicas/{$borradorId}/previsualizar")->assertOk();
        $lista = $prev->json('data.delegaciones_que_dejan_aplicar');
        $this->assertNotEmpty($lista);
        $this->assertSame('reembolsos.solicitud.revisar', $lista[0]['permiso_codigo']);
    }
}