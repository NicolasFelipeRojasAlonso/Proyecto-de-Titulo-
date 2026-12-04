<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Enums\RolUsuario;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\Support\M11EscenarioSynth;
use Tests\Support\NominaXlsxFactory;

final class E2eM07PilotoM11ApplicationSeeder extends E2eHistorialDescargaApplicationSeeder
{
    public const ADMIN_EMAIL = 'admin.piloto.m07@synth';

    public const LECTOR_EMAIL = 'lector.piloto.m07@synth';

    public const DESCARGADOR_EMAIL = 'descargador.piloto.m07@synth';

    public const LECTOR_PASSWORD = 'lector-piloto-m07';

    public const DESCARGADOR_PASSWORD = 'descargador-piloto-m07';

    public function bootstrapForE2e(): void
    {
        parent::bootstrapForE2e();
        $this->sembrarMatrizPiloto();
    }

    private function sembrarMatrizPiloto(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        foreach (['aportes.periodo.consultar', 'aportes.historial.consultar', 'aportes.documento.descargar', 'aportes.importacion.cargar', 'aportes.importacion.validar', 'aportes.importacion.confirmar'] as $codigo) {
            M11EscenarioSynth::concederRolPermiso($politicaId, 'ADMIN_COMITE', $codigo, 'GLOBAL');
        }

        M11EscenarioSynth::vincularRolCupo($politicaId, 4, 'DIRECTIVO_REF');
        M11EscenarioSynth::vincularRolCupo($politicaId, 5, 'FUNCIONAL_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'aportes.periodo.consultar', 'COMITE');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'aportes.historial.consultar', 'COMITE');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'aportes.periodo.consultar', 'COMITE');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'aportes.historial.consultar', 'COMITE');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'aportes.documento.descargar', 'COMITE');

        $admin = User::query()->updateOrCreate(
            ['email' => self::ADMIN_EMAIL],
            [
                'name' => 'Admin piloto M07',
                'password' => Hash::make('admin-piloto-m07'),
                'rol' => RolUsuario::Directorio,
            ],
        );
        M11EscenarioSynth::ocuparCupo(1, self::ADMIN_EMAIL, 'ADMIN_COMITE');

        User::query()->updateOrCreate(
            ['email' => self::LECTOR_EMAIL],
            [
                'name' => 'Lector piloto M07',
                'password' => Hash::make(self::LECTOR_PASSWORD),
                'rol' => RolUsuario::Directorio,
            ],
        );
        M11EscenarioSynth::ocuparCupo(4, self::LECTOR_EMAIL, 'DIRECTIVO_REF');

        User::query()->updateOrCreate(
            ['email' => self::DESCARGADOR_EMAIL],
            [
                'name' => 'Descargador piloto M07',
                'password' => Hash::make(self::DESCARGADOR_PASSWORD),
                'rol' => RolUsuario::Directorio,
            ],
        );
        M11EscenarioSynth::ocuparCupo(5, self::DESCARGADOR_EMAIL, 'FUNCIONAL_REF');
    }

    protected function usuarioSemillaAportes(): User
    {
        return User::query()->where('email', self::ADMIN_EMAIL)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    public function sembrarHistorialComoAdmin(): array
    {
        $meta = $this->sembrarSustitucionConHistorial();
        $politicaId = (int) \Illuminate\Support\Facades\DB::table('acceso_control')->value('politica_vigente_id');

        return array_merge($meta, [
            'piloto_m11' => true,
            'politica_id' => $politicaId,
            'admin_email' => self::ADMIN_EMAIL,
            'lector_email' => self::LECTOR_EMAIL,
            'descargador_email' => self::DESCARGADOR_EMAIL,
            'descargador_password' => self::DESCARGADOR_PASSWORD,
        ]);
    }

    public function revocarPermisoDescargaDescargador(): void
    {
        $politicaId = (int) \Illuminate\Support\Facades\DB::table('acceso_control')->value('politica_vigente_id');
        $this->revocarPermisoDocumentoRol($politicaId, 'FUNCIONAL_REF');
    }

    private function revocarPermisoDocumentoRol(int $politicaId, string $rolCodigo): void
    {
        $rolId = M11EscenarioSynth::idRol($rolCodigo);
        $permId = M11EscenarioSynth::idPermiso('aportes.documento.descargar');
        \Illuminate\Support\Facades\DB::table('rol_permiso')
            ->where('politica_id', $politicaId)
            ->where('rol_id', $rolId)
            ->where('permiso_id', $permId)
            ->delete();
    }
}