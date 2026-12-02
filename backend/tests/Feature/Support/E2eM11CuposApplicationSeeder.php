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

        return [
            'politica_id' => $politicaId,
            'admin_id' => $admin->id,
            'candidato_id' => $candidato->id,
            'version_control' => M11EscenarioSynth::versionControl(),
        ];
    }
}