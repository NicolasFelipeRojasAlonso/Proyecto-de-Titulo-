<?php

namespace Tests\Feature\Support;

use App\Enums\EstadoConciliacionAporte;
use App\Enums\TipoRegularizacionAporte;
use App\Models\RegularizacionAporte;
use App\Models\Socio;
use App\Models\User;
use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BaseAporteRespaldoFactory;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\NominaXlsxFactory;

trait EscenarioCon09Trait
{
    private const PERFIL_CON09 = 'PERALILLO_RRHH_SYNTH';

    /** @var array<string, int> */
    private array $sociosPorRun = [];

    private function socioUsuario(): User
    {
        return User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
    }

    private function directorioCon09(): User
    {
        return User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
    }

    protected function usuarioSemillaAportes(): User
    {
        return $this->directorioCon09();
    }

    private function crearTrioSociosDemo(): void
    {
        $this->registrarSocioDemo('12.345.678-5', 'elena.vargas@ejemplo.cl', 'Elena Vargas');
        $this->registrarSocioDemo('15.678.901-1', 'maria.rechazo@ejemplo.cl', 'María Contreras');
        $this->registrarSocioDemo('18.765.432-7', 'pedro.postulante@ejemplo.cl', 'Pedro Lagos');
    }

    private function registrarSocioDemo(string $run, string $email, string $nombre): void
    {
        $user = User::query()->updateOrCreate(
            ['email' => $email],
            ['name' => $nombre, 'password' => bcrypt('socio123'), 'rol' => \App\Enums\RolUsuario::Socio],
        );
        $socio = Socio::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'run' => $run,
                'fecha_ingreso' => now()->subYear()->toDateString(),
                'unidad' => 'Demo',
                'prevision' => 'fonasa',
            ],
        );
        $this->sociosPorRun[$run] = $socio->id;
    }

    private function archivoTemporalCon09(array $filas): UploadedFile
    {
        $ruta = sys_get_temp_dir().'/'.uniqid('nomina_', true).'.xlsx';
        NominaXlsxFactory::crear($ruta, $filas);

        return new UploadedFile(
            $ruta,
            'nomina.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    /**
     * @return array{
     *   periodo: string,
     *   version_regularizada: int,
     *   soc_s02: int,
     *   soc_s03: int,
     *   reg_s02_id: int,
     *   importacion_id: int
     * }
     */
    protected function periodoCon06Regularizada(): array
    {
        Sanctum::actingAs($this->usuarioSemillaAportes());
        $periodo = '2026-09';

        $archivo = $this->archivoTemporalCon09([
            NominaXlsxFactory::filaValida('12.345.678-5', 40_000),
            NominaXlsxFactory::filaValida('15.678.901-1', 35_000),
        ]);
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => $periodo,
            'perfil_codigo' => self::PERFIL_CON09,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();
        $v = (int) $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'conf-hist'])->json('data.periodo_version_vigente');

        BaseAporteRespaldoFactory::guardar(9400, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 1_000_000],
            ['run' => '15.678.901-1', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 900_000],
            ['run' => '18.765.432-7', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 800_000],
        ], ['criterio_corte' => '2026-09-30']);
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/bases", [
            'version_esperada' => $v,
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9400,
        ], ['Idempotency-Key' => 'base-hist'])->assertCreated();
        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');

        ComprobantePrivadoFactory::guardar(5400);
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/abonos", [
            'version_esperada' => $v,
            'documento_id' => 5400,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2026-10-01',
            'monto_clp' => 75_000,
            'referencia' => 'ABONO-HIST',
        ], ['Idempotency-Key' => 'abono-hist'])->assertCreated();
        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');

        $prevDif = $this->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/previsualizar", [
            'version_esperada' => $v,
        ])->assertOk();
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/confirmar", [
            'version_esperada' => $v,
            'huella' => $prevDif->json('data.huella'),
        ], ['Idempotency-Key' => 'conc-hist-dif'])->assertCreated();
        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');

        $socS02 = $this->sociosPorRun['15.678.901-1'];
        $socS03 = $this->sociosPorRun['18.765.432-7'];
        ComprobantePrivadoFactory::guardar(5410);
        ComprobantePrivadoFactory::guardar(5420);
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/regularizaciones", [
            'version_esperada' => $v,
            'socio_id' => $socS02,
            'motivo' => 'Pago S02',
            'documento_id' => 5410,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2026-10-05',
            'monto_clp' => 1_000,
            'referencia' => 'REG-HIST-S02',
        ], ['Idempotency-Key' => 'reg-hist-s02'])->assertCreated();
        $regS02Id = (int) RegularizacionAporte::query()
            ->where('socio_id', $socS02)
            ->where('tipo', TipoRegularizacionAporte::Pago)
            ->value('id');

        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/regularizaciones", [
            'version_esperada' => $v,
            'socio_id' => $socS03,
            'motivo' => 'Pago S03',
            'documento_id' => 5420,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2026-10-06',
            'monto_clp' => 32_000,
            'referencia' => 'REG-HIST-S03',
        ], ['Idempotency-Key' => 'reg-hist-s03'])->assertCreated();

        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');
        $prev = $this->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/previsualizar", [
            'version_esperada' => $v,
        ])->assertOk();
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/confirmar", [
            'version_esperada' => $v,
            'huella' => $prev->json('data.huella'),
        ], ['Idempotency-Key' => 'conc-hist-reg'])->assertCreated();

        $versionRegularizada = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');

        return [
            'periodo' => $periodo,
            'version_regularizada' => $versionRegularizada,
            'soc_s02' => $socS02,
            'soc_s03' => $socS03,
            'reg_s02_id' => $regS02Id,
            'importacion_id' => $id,
        ];
    }
}