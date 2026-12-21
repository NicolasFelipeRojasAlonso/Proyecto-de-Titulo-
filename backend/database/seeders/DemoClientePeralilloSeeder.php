<?php

namespace Database\Seeders;

use App\Enums\RolUsuario;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\M11EscenarioSynth;

/**
 * Cuentas para mostrar el sistema al municipio (demo local). No usar en producción.
 */
class DemoClientePeralilloSeeder extends Seeder
{
    public const CLAVE_DEMO = 'Peralillo2026';

    public const ADMIN_EMAIL = 'administracion@peralillo.demo';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('DemoClientePeralilloSeeder solo en entornos local/testing.');
        }

        $clave = Hash::make(self::CLAVE_DEMO);

        $admin = User::query()->updateOrCreate(
            ['email' => self::ADMIN_EMAIL],
            [
                'name' => 'Administración Comité de Bienestar',
                'password' => $clave,
                'rol' => RolUsuario::Directorio,
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'directorio@peralillo.demo'],
            [
                'name' => 'Patricia Lagos (legacy demo)',
                'password' => $clave,
                'rol' => RolUsuario::Directorio,
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'tesoreria@peralillo.demo'],
            [
                'name' => 'Tesorería Comité',
                'password' => $clave,
                'rol' => RolUsuario::Directorio,
            ],
        );

        $socioPrincipal = User::query()->updateOrCreate(
            ['email' => 'maria.venegas@peralillo.demo'],
            [
                'name' => 'María Venegas',
                'password' => $clave,
                'rol' => RolUsuario::Socio,
            ],
        );

        Socio::query()->updateOrCreate(
            ['user_id' => $socioPrincipal->id],
            [
                'run' => '12.345.678-5',
                'fecha_ingreso' => now()->subMonths(10)->toDateString(),
                'unidad' => 'Administración Municipal',
                'prevision' => 'fonasa',
            ],
        );

        $socioNuevo = User::query()->updateOrCreate(
            ['email' => 'rodrigo.torres@peralillo.demo'],
            [
                'name' => 'Rodrigo Torres',
                'password' => $clave,
                'rol' => RolUsuario::Socio,
            ],
        );

        Socio::query()->updateOrCreate(
            ['user_id' => $socioNuevo->id],
            [
                'run' => '18.765.432-1',
                'fecha_ingreso' => now()->subMonths(4)->toDateString(),
                'unidad' => 'Obras Municipales',
                'prevision' => 'fonasa',
            ],
        );

        $this->bootstrapM11DemoCliente($admin);

        M11EscenarioSynth::marcarCuentaVerificada($admin);
        M11EscenarioSynth::marcarCuentaVerificada($socioPrincipal);
        M11EscenarioSynth::marcarCuentaVerificada($socioNuevo);

        if ($this->command) {
            $this->command->info('Demo cliente Peralillo lista. Clave única: '.self::CLAVE_DEMO);
        }
    }

    private function bootstrapM11DemoCliente(User $admin): void
    {
        $control = DB::table('acceso_control')->where('id', 1)->first();
        $politicaId = $control?->politica_vigente_id;

        if ($politicaId === null) {
            $politicaId = M11EscenarioSynth::activarPoliticaVigente();
            M11EscenarioSynth::matrizSeguridadAdmin((int) $politicaId);
        }

        $this->asegurarPermisosDemoMunicipal((int) $politicaId);

        $cupo1 = DB::table('cupos_directivos')->where('numero', 1)->first();
        if ($cupo1 && $cupo1->usuario_vigente_id && (int) $cupo1->usuario_vigente_id !== (int) $admin->id) {
            DB::table('ocupaciones_directivas')
                ->where('id', $cupo1->ocupacion_vigente_id)
                ->update(['estado' => 'Revocado', 'hasta_at' => now('UTC')]);
        }

        if (! $cupo1 || (int) $cupo1->usuario_vigente_id !== (int) $admin->id) {
            M11EscenarioSynth::ocuparCupo(1, self::ADMIN_EMAIL, 'ADMIN_COMITE');
        }

        $teso = User::query()->where('email', 'tesoreria@peralillo.demo')->first();
        if ($teso) {
            $ocupado2 = DB::table('cupos_directivos')->where('numero', 2)->value('usuario_vigente_id');
            if (! $ocupado2 || (int) $ocupado2 !== (int) $teso->id) {
                if ($ocupado2 && (int) $ocupado2 !== (int) $teso->id) {
                    $ocupacionId = DB::table('cupos_directivos')->where('numero', 2)->value('ocupacion_vigente_id');
                    if ($ocupacionId) {
                        DB::table('ocupaciones_directivas')
                            ->where('id', $ocupacionId)
                            ->update(['estado' => 'Revocado', 'hasta_at' => now('UTC')]);
                    }
                }
                M11EscenarioSynth::ocuparCupo(2, 'tesoreria@peralillo.demo', 'DIRECTIVO_REF');
            }
            M11EscenarioSynth::marcarCuentaVerificada($teso);
        }
    }

    /** Matriz demo: Administración exporta cartola; Tesorería consulta sin exportación masiva. */
    private function asegurarPermisosDemoMunicipal(int $politicaId): void
    {
        for ($c = 2; $c <= 7; $c++) {
            M11EscenarioSynth::vincularRolCupo($politicaId, $c, 'DIRECTIVO_REF');
        }

        foreach ([
            'socios.ficha.consultar',
            'cartola.cartola.consultar',
            'cartola.movimiento.consultar',
            'reportes.reporte.exportar',
        ] as $codigo) {
            $this->concederRolPermisoSiFalta($politicaId, 'ADMIN_COMITE', $codigo);
        }

        foreach ([
            'socios.ficha.consultar',
            'cartola.cartola.consultar',
            'cartola.movimiento.consultar',
            'finanzas.pago.consultar',
        ] as $codigo) {
            $this->concederRolPermisoSiFalta($politicaId, 'DIRECTIVO_REF', $codigo);
        }
    }

    private function concederRolPermisoSiFalta(int $politicaId, string $rolCodigo, string $permisoCodigo): void
    {
        if (! DB::table('permisos')->where('codigo', $permisoCodigo)->exists()) {
            return;
        }
        $rolId = DB::table('roles')->where('codigo', $rolCodigo)->value('id');
        $permisoId = DB::table('permisos')->where('codigo', $permisoCodigo)->value('id');
        if ($rolId === null || $permisoId === null) {
            return;
        }
        $yaExiste = DB::table('rol_permiso')->where([
            'politica_id' => $politicaId,
            'rol_id' => $rolId,
            'permiso_id' => $permisoId,
        ])->exists();
        if ($yaExiste) {
            return;
        }
        M11EscenarioSynth::concederRolPermiso($politicaId, $rolCodigo, $permisoCodigo, 'COMITE');
    }
}