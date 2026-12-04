<?php

namespace Tests\Feature;

use App\Models\AporteEvento;
use App\Models\M12BitacoraEvento;
use App\Models\PeriodoAporte;
use App\Models\User;
use App\Services\M07\M07EventoAuditoriaRegistro;
use App\Services\M07\M07OperacionBitacora;
use App\Services\M12\M12BitacoraEscritor;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M12M07BitacoraIntegracionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Config::set('bienestar.aportes.habilitado', true);
    }

    #[Test]
    public function registro_m07_duplica_evento_en_m12(): void
    {
        $actor = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        $periodo = PeriodoAporte::query()->firstOrCreate(
            ['periodo' => Carbon::create(2026, 3, 1)],
            ['version_vigente' => 0],
        );
        $registro = app(M07EventoAuditoriaRegistro::class);
        DB::transaction(function () use ($registro, $actor, $periodo) {
            $registro->registrar(
                'ABONO_REGISTRADO',
                $actor->id,
                $periodo->id,
                null,
                ['abono_id' => 1, 'monto_clp' => 1000, 'version_periodo' => 1],
                'periodo_aporte',
                (string) $periodo->id,
                'op-m07-sync',
            );
        });
        $this->assertSame(1, AporteEvento::query()->count());
        $this->assertSame(1, M12BitacoraEvento::query()->where('modulo', 'M07')->count());
        $m12 = M12BitacoraEvento::query()->first();
        $this->assertSame('M07', $m12->modulo);
        $this->assertArrayNotHasKey('run', $m12->cambio ?? []);
    }

    #[Test]
    public function reintento_idempotente_no_duplica_m12(): void
    {
        $escritor = app(M12BitacoraEscritor::class);
        $operacion = M07OperacionBitacora::desdeIdempotencia('ABONO_REGISTRAR', 9, 'periodo_aporte', 1, 'clave-idem');
        $actor = User::factory()->create();
        DB::transaction(function () use ($escritor, $operacion, $actor) {
            $escritor->agregarDesdeM07('ABONO_REGISTRADO', $actor->id, ['monto_clp' => 1], operacionId: $operacion);
            $escritor->agregarDesdeM07('ABONO_REGISTRADO', $actor->id, ['monto_clp' => 1], operacionId: $operacion);
        });
        $this->assertSame(1, M12BitacoraEvento::query()->where('operacion_id', $operacion)->count());
    }

    #[Test]
    public function fallo_m12_revierte_aporte_evento_y_negocio(): void
    {
        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        try {
            $actor = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
            $registro = app(M07EventoAuditoriaRegistro::class);
            try {
                DB::transaction(function () use ($registro, $actor) {
                    PeriodoAporte::query()->create(['periodo' => '2026-04-01', 'version_vigente' => 0]);
                    $registro->registrar('BASE_REGISTRADA', $actor->id, 1, null, ['version_periodo' => 1], operacionId: 'op-fail-m07');
                });
                $this->fail('Debía fallar escritura M12');
            } catch (\RuntimeException) {
            }
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }
        $this->assertSame(0, AporteEvento::query()->count());
        $this->assertSame(0, M12BitacoraEvento::query()->count());
        $this->assertSame(0, PeriodoAporte::query()->whereDate('periodo', '2026-04-01')->count());
    }

    #[Test]
    public function auditoria_comite_sin_aportes_no_ve_m07(): void
    {
        Config::set('bienestar.aportes.piloto_permisos_m11', true);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'auditoria.evento.consultar', 'COMITE');
        M11EscenarioSynth::vincularRolCupo($politicaId, 3, 'DIRECTIVO_REF');
        ['user' => $auditor] = M11EscenarioSynth::ocuparCupo(3, 'audit.sin.aportes@synth', 'DIRECTIVO_REF');

        app(M12BitacoraEscritor::class)->agregarDesdeM07('ABONO_REGISTRADO', User::factory()->create()->id, ['monto_clp' => 500], operacionId: 'op-vis-m07');

        Sanctum::actingAs($auditor);
        $this->getJson('/api/directorio/auditoria/eventos?modulo=M07&accion=ABONO_REGISTRADO')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    #[Test]
    public function auditoria_comite_con_aportes_ve_m07(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'auditoria.evento.consultar', 'COMITE');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'aportes.historial.consultar', 'COMITE');
        M11EscenarioSynth::vincularRolCupo($politicaId, 4, 'FUNCIONAL_REF');
        ['user' => $auditor] = M11EscenarioSynth::ocuparCupo(4, 'audit.aportes@synth', 'FUNCIONAL_REF');

        Config::set('bienestar.aportes.piloto_permisos_m11', true);
        app(M12BitacoraEscritor::class)->agregarDesdeM07('ABONO_REGISTRADO', User::factory()->create()->id, ['monto_clp' => 500], operacionId: 'op-vis-m07-ok');

        Sanctum::actingAs($auditor);
        $this->getJson('/api/directorio/auditoria/eventos?modulo=M07&accion=ABONO_REGISTRADO')
            ->assertOk()
            ->assertJsonFragment(['accion' => 'ABONO_REGISTRADO']);
    }
}