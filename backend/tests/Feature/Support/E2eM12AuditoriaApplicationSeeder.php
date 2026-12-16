<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Enums\RolUsuario;
use App\Models\M12BitacoraEvento;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\M11EscenarioSynth;

final class E2eM12AuditoriaApplicationSeeder
{
    public const ADMIN_EMAIL = 'directorio@peralillo.demo';

    public const AUDITOR_EMAIL = 'auditor.m12.global@synth';

    public const SIN_PERMISO_EMAIL = 'sin.auditoria.m12@synth';

    public const CANDIDATO_EMAIL = 'cupo.m12.candidato@test';

    public const AUDITOR_PASSWORD = 'auditor-m12-e2e';

    public const SIN_PERMISO_PASSWORD = 'sin-auditoria-m12';

    private static ?Application $app = null;

    public static function useApplication(Application $app): void
    {
        self::$app = $app;
    }

    /**
     * @return array<string, mixed>
     */
    public function bootstrapForE2e(): array
    {
        Artisan::call('db:seed', ['--class' => DemoBienestarSeeder::class, '--force' => true]);

        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);

        M11EscenarioSynth::vincularRolCupo($politicaId, 2, 'DIRECTIVO_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'auditoria.evento.consultar', 'COMITE');

        M11EscenarioSynth::vincularRolCupo($politicaId, 7, 'FUNCIONAL_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'seguridad.cupo.consultar', 'COMITE');

        $admin = User::query()->where('email', self::ADMIN_EMAIL)->firstOrFail();
        M11EscenarioSynth::ocuparCupo(1, self::ADMIN_EMAIL, 'ADMIN_COMITE');
        M11EscenarioSynth::marcarCuentaVerificada($admin);

        $auditor = User::query()->updateOrCreate(
            ['email' => self::AUDITOR_EMAIL],
            [
                'name' => 'Auditor M12 E2E',
                'password' => Hash::make(self::AUDITOR_PASSWORD),
                'rol' => RolUsuario::Directorio,
            ],
        );
        M11EscenarioSynth::marcarCuentaVerificada($auditor);
        M11EscenarioSynth::ocuparCupo(2, self::AUDITOR_EMAIL, 'DIRECTIVO_REF');

        $sin = User::query()->updateOrCreate(
            ['email' => self::SIN_PERMISO_EMAIL],
            [
                'name' => 'Sin auditoría M12',
                'password' => Hash::make(self::SIN_PERMISO_PASSWORD),
                'rol' => RolUsuario::Directorio,
            ],
        );
        M11EscenarioSynth::marcarCuentaVerificada($sin);
        M11EscenarioSynth::ocuparCupo(7, self::SIN_PERMISO_EMAIL, 'FUNCIONAL_REF');

        $candidato = User::query()->updateOrCreate(
            ['email' => self::CANDIDATO_EMAIL],
            [
                'name' => 'Candidato M12 Cupo',
                'password' => Hash::make('candidato-m12'),
                'rol' => RolUsuario::Directorio,
            ],
        );
        M11EscenarioSynth::marcarCuentaVerificada($candidato);

        $ajeno = User::factory()->create();
        $eventoFueraId = (string) Str::uuid();
        M12BitacoraEvento::query()->create([
            'event_id' => $eventoFueraId,
            'productor' => 'M09',
            'operacion_id' => 'e2e-m12-fuera',
            'secuencia' => 1,
            'correlacion_id' => (string) Str::uuid(),
            'modulo' => 'M09',
            'accion' => 'MOVIMIENTO_FUERA_ALCANCE',
            'resultado' => 'CONFIRMADO',
            'actor_user_id' => $ajeno->id,
            'registrado_at' => now('UTC'),
        ]);

        return [
            'politica_id' => $politicaId,
            'admin_email' => self::ADMIN_EMAIL,
            'admin_password' => 'directorio123',
            'auditor_email' => self::AUDITOR_EMAIL,
            'auditor_password' => self::AUDITOR_PASSWORD,
            'sin_permiso_email' => self::SIN_PERMISO_EMAIL,
            'sin_permiso_password' => self::SIN_PERMISO_PASSWORD,
            'candidato_email' => self::CANDIDATO_EMAIL,
            'evento_fuera_alcance_id' => $eventoFueraId,
            'accion_mutacion' => 'CUPO_ASIGNADO',
            'cupo_mutacion' => 3,
        ];
    }
}