<?php

namespace Tests\Feature;

use App\Enums\AlcanceM11;
use App\Models\M11EventoAuditoria;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M11\Cupos\M11EventoAuditoriaRegistro;
use App\Services\M11\ResolverCapacidadesEfectivas;
use Carbon\Carbon;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M11DelegacionApiTest extends TestCase
{
    use RefreshDatabase;

    private const EVIDENCIA = 91003;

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

        ['user' => $admin, 'ocupacion_id' => $ocupAdmin] = M11EscenarioSynth::ocuparCupo(1, 'otorgante.del@synth', 'ADMIN_COMITE');
        ['user' => $destino, 'ocupacion_id' => $ocupDestino] = M11EscenarioSynth::ocuparCupo(6, 'destino.del@synth', 'FUNCIONAL_REF');
        M11EscenarioSynth::evidenciaActoDelegacion(self::EVIDENCIA, $destino->id);

        return compact('politicaId', 'admin', 'destino', 'ocupAdmin', 'ocupDestino');
    }

    private function payloadOtorgar(int $ocupDestino, ?string $desde = null, ?string $hasta = null): array
    {
        $desde ??= now('UTC')->subHour()->toIso8601String();
        $hasta ??= now('UTC')->addMonth()->toIso8601String();

        return [
            'version_control' => M11EscenarioSynth::versionControl(),
            'ocupacion_destino_id' => $ocupDestino,
            'permiso_codigo' => 'reembolsos.solicitud.revisar',
            'alcance' => 'ASIGNADO',
            'desde_at' => $desde,
            'hasta_at' => $hasta,
            'evidencia_id' => self::EVIDENCIA,
            'motivo' => 'Delegación sintética SEC',
        ];
    }

    #[Test]
    public function sec_04_objeto_asignado_y_ajeno(): void
    {
        ['admin' => $admin, 'destino' => $destino, 'ocupDestino' => $ocupDestino] = $this->escenarioBase();

        Sanctum::actingAs($admin);
        $this->postJson('/api/directorio/seguridad/delegaciones', $this->payloadOtorgar($ocupDestino), $this->headers('sec04'))
            ->assertCreated();

        Sanctum::actingAs($destino);
        $aut = app(AutorizacionCapacidadM11::class);
        $this->assertTrue($aut->autorizar(
            $destino,
            'reembolsos.solicitud.revisar',
            AlcanceM11::Asignado,
            ['titular_user_id' => $destino->id],
        ));
        $this->assertFalse($aut->autorizar(
            $destino,
            'reembolsos.solicitud.revisar',
            AlcanceM11::Asignado,
            ['titular_user_id' => $destino->id + 100],
        ));
    }

    #[Test]
    public function sec_05_permiso_reservado_y_alcance_excesivo_rechazados(): void
    {
        ['admin' => $admin, 'ocupDestino' => $ocupDestino, 'politicaId' => $politicaId] = $this->escenarioBase();

        Sanctum::actingAs($admin);
        $this->postJson('/api/directorio/seguridad/delegaciones', array_merge(
            $this->payloadOtorgar($ocupDestino),
            ['permiso_codigo' => 'seguridad.cupo.asignar', 'alcance' => 'GLOBAL'],
        ), $this->headers('sec05-reservado'))
            ->assertStatus(409);

        M11EscenarioSynth::politicaDelegable($politicaId, 6, 'reembolsos.solicitud.revisar', 'ASIGNADO');
        $this->postJson('/api/directorio/seguridad/delegaciones', array_merge(
            $this->payloadOtorgar($ocupDestino),
            ['alcance' => 'GLOBAL'],
        ), $this->headers('sec05-alcance'))
            ->assertStatus(409);
    }

    #[Test]
    public function sec_06_revocacion_retira_capacidad_en_siguiente_peticion(): void
    {
        ['admin' => $admin, 'destino' => $destino, 'ocupDestino' => $ocupDestino] = $this->escenarioBase();

        Sanctum::actingAs($admin);
        $this->postJson('/api/directorio/seguridad/delegaciones', $this->payloadOtorgar($ocupDestino), $this->headers('sec06'))
            ->assertCreated();
        $delegacionId = (int) DB::table('delegaciones_permiso')->max('id');

        Sanctum::actingAs($destino);
        $this->getJson('/api/auth/me')
            ->assertJsonPath('capacidades_m11.permisos.0.codigo', 'reembolsos.solicitud.revisar');

        Sanctum::actingAs($admin);
        $this->postJson("/api/directorio/seguridad/delegaciones/{$delegacionId}/revocar", [
            'version_control' => M11EscenarioSynth::versionControl(),
            'motivo' => 'Revocación SEC-06',
        ], $this->headers('sec06-rev'))->assertOk();

        Sanctum::actingAs($destino);
        $this->getJson('/api/auth/me')->assertJsonPath('capacidades_m11.permisos', []);
    }

    #[Test]
    public function rechaza_solapamiento_misma_concesion(): void
    {
        ['admin' => $admin, 'ocupDestino' => $ocupDestino] = $this->escenarioBase();
        Sanctum::actingAs($admin);

        $desde = now('UTC')->toIso8601String();
        $hasta = now('UTC')->addDays(10)->toIso8601String();
        $this->postJson('/api/directorio/seguridad/delegaciones', $this->payloadOtorgar($ocupDestino, $desde, $hasta), $this->headers('overlap-1'))
            ->assertCreated();

        $hasta2 = now('UTC')->addDays(5)->toIso8601String();
        $this->postJson('/api/directorio/seguridad/delegaciones', $this->payloadOtorgar($ocupDestino, $desde, $hasta2), $this->headers('overlap-2'))
            ->assertStatus(409)
            ->assertJsonPath('code', 'ESTADO_INVALIDO');
    }

    #[Test]
    public function vencimiento_en_instante_exacto_de_hasta(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));
        try {
            ['admin' => $admin, 'destino' => $destino, 'ocupDestino' => $ocupDestino] = $this->escenarioBase();
            Sanctum::actingAs($admin);

            $fin = '2026-06-15T12:00:00Z';
            $this->postJson('/api/directorio/seguridad/delegaciones', $this->payloadOtorgar(
                $ocupDestino,
                '2026-06-01T12:00:00Z',
                $fin,
            ), $this->headers('vence-instante'))->assertCreated();

            Sanctum::actingAs($destino);
            $this->assertFalse(app(ResolverCapacidadesEfectivas::class)->resolver($destino)->tieneCodigo('reembolsos.solicitud.revisar'));
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function rollback_si_falla_auditoria_al_otorgar(): void
    {
        ['admin' => $admin, 'ocupDestino' => $ocupDestino] = $this->escenarioBase();
        $conteoAntes = DB::table('delegaciones_permiso')->count();
        $version = M11EscenarioSynth::versionControl();

        M11EventoAuditoriaRegistro::forzarFalloEnPruebas(true);
        try {
            Sanctum::actingAs($admin);
            $this->postJson('/api/directorio/seguridad/delegaciones', $this->payloadOtorgar($ocupDestino), $this->headers('audit-fail'))
                ->assertStatus(500);
        } finally {
            M11EventoAuditoriaRegistro::forzarFalloEnPruebas(false);
        }

        $this->assertSame($conteoAntes, DB::table('delegaciones_permiso')->count());
        $this->assertSame($version, M11EscenarioSynth::versionControl());
        $this->assertSame(0, M11EventoAuditoria::query()->where('codigo', 'DELEGACION_OTORGADA')->count());
    }

    #[Test]
    public function listado_filtra_vigencia_y_requiere_consultar(): void
    {
        ['admin' => $admin, 'ocupDestino' => $ocupDestino] = $this->escenarioBase();
        Sanctum::actingAs($admin);
        $this->postJson('/api/directorio/seguridad/delegaciones', $this->payloadOtorgar($ocupDestino), $this->headers('list-1'))
            ->assertCreated();

        $this->getJson('/api/directorio/seguridad/delegaciones?vigencia=vigente')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}