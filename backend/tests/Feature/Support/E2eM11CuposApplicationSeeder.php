<?php

namespace Tests\Feature\Support;

use App\Enums\RolUsuario;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\Support\M11EscenarioSynth;

final class E2eM11CuposApplicationSeeder
{
    public const ADMIN_EMAIL = 'directorio@peralillo.demo';

    public const CANDIDATO_EMAIL = 'cupo.e2e.candidato@test';

    public const EVIDENCIA_ID = 91001;

    public const EVIDENCIA_PRESIDENCIA_ID = 91002;

    public const SUCESOR_EMAIL = 'presidencia.e2e.sucesor@test';

    public const DELEGADO_EMAIL = 'delegado.e2e.sucesor@test';

    public const EVIDENCIA_DELEGACION_ID = 91003;

    public const EVIDENCIA_POLITICA_ID = 91004;

    private static ?Application $app = null;

    public static function useApplication(Application $app): void
    {
        self::$app = $app;
    }

    public function bootstrapForE2e(): array
    {
        Artisan::call('db:seed', ['--class' => DemoBienestarSeeder::class, '--force' => true]);

        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        for ($c = 2; $c <= 7; $c++) {
            M11EscenarioSynth::vincularRolCupo($politicaId, $c, 'DIRECTIVO_REF');
        }
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'socios.ficha.consultar', 'COMITE');

        $admin = User::query()->where('email', self::ADMIN_EMAIL)->firstOrFail();
        M11EscenarioSynth::ocuparCupo(1, self::ADMIN_EMAIL, 'ADMIN_COMITE');

        $candidato = User::query()->updateOrCreate(
            ['email' => self::CANDIDATO_EMAIL],
            [
                'name' => 'Candidato E2E Cupo',
                'password' => Hash::make('candidato-e2e'),
                'rol' => RolUsuario::Directorio,
            ],
        );

        M11EscenarioSynth::marcarCuentaVerificada($admin);
        M11EscenarioSynth::marcarCuentaVerificada($candidato);

        $sucesor = User::query()->updateOrCreate(
            ['email' => self::SUCESOR_EMAIL],
            [
                'name' => 'Sucesor E2E Presidencia',
                'password' => Hash::make('sucesor-e2e'),
                'rol' => RolUsuario::Directorio,
            ],
        );
        M11EscenarioSynth::marcarCuentaVerificada($sucesor);
        M11EscenarioSynth::asegurarSocio($sucesor, '22.222.222-2');
        M11EscenarioSynth::ocuparCupo(5, self::SUCESOR_EMAIL, 'DIRECTIVO_REF');
        M11EscenarioSynth::evidenciaActoPresidencia(self::EVIDENCIA_PRESIDENCIA_ID, $sucesor->id);

        $delegado = User::query()->updateOrCreate(
            ['email' => self::DELEGADO_EMAIL],
            [
                'name' => 'Delegado E2E',
                'password' => Hash::make('delegado-e2e'),
                'rol' => RolUsuario::Directorio,
            ],
        );
        M11EscenarioSynth::marcarCuentaVerificada($delegado);
        M11EscenarioSynth::ocuparCupo(6, self::DELEGADO_EMAIL, 'DIRECTIVO_REF');
        M11EscenarioSynth::politicaDelegable($politicaId, 6, 'reembolsos.solicitud.revisar', 'ASIGNADO');
        M11EscenarioSynth::evidenciaActoDelegacion(self::EVIDENCIA_DELEGACION_ID, $delegado->id);
        M11EscenarioSynth::evidenciaActoPolitica(self::EVIDENCIA_POLITICA_ID);

        return [
            'politica_id' => $politicaId,
            'admin_id' => $admin->id,
            'candidato_id' => $candidato->id,
            'sucesor_id' => $sucesor->id,
            'delegado_id' => $delegado->id,
            'version_control' => M11EscenarioSynth::versionControl(),
        ];
    }
}