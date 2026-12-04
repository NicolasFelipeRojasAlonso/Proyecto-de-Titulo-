<?php

namespace Tests\Support;

use App\Enums\EstadoOcupacionDirectiva;
use App\Enums\RolUsuario;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Datos sintéticos de prueba: política vigente, ocupaciones y matrices.
 * No usar en producción.
 */
final class M11EscenarioSynth
{
    public static function activarPoliticaVigente(int $version = 1): int
    {
        $politicaId = DB::table('politicas_acceso')->insertGetId([
            'version' => $version,
            'estado' => 'VIGENTE',
            'evidencia_id' => null,
            'motivo' => 'Matriz sintética de prueba',
            'creado_por' => null,
            'publicado_por' => null,
            'publicado_at' => now('UTC'),
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('acceso_control')->where('id', 1)->update([
            'politica_vigente_id' => $politicaId,
            'version' => $version,
            'updated_at' => now(),
        ]);

        return $politicaId;
    }

    public static function idRol(string $codigo): int
    {
        return (int) DB::table('roles')->where('codigo', $codigo)->value('id');
    }

    public static function idPermiso(string $codigo): int
    {
        return (int) DB::table('permisos')->where('codigo', $codigo)->value('id');
    }

    public static function vincularRolCupo(int $politicaId, int $cupo, string $rolCodigo): void
    {
        DB::table('politica_cupo_rol')->insert([
            'politica_id' => $politicaId,
            'numero_cupo' => $cupo,
            'rol_id' => self::idRol($rolCodigo),
        ]);
    }

    public static function concederRolPermiso(
        int $politicaId,
        string $rolCodigo,
        string $permisoCodigo,
        string $alcance = 'COMITE',
    ): void {
        DB::table('rol_permiso')->insert([
            'politica_id' => $politicaId,
            'rol_id' => self::idRol($rolCodigo),
            'permiso_id' => self::idPermiso($permisoCodigo),
            'alcance' => $alcance,
        ]);
    }

    /**
     * @return array{user: User, ocupacion_id: int}
     */
    public static function ocuparCupo(
        int $cupo,
        string $email,
        string $rolCodigo,
        EstadoOcupacionDirectiva $estado = EstadoOcupacionDirectiva::Habilitado,
        ?string $desdeUtc = null,
        ?string $hastaUtc = null,
        RolUsuario $rolLegacy = RolUsuario::Directorio,
    ): array {
        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            $user = User::query()->create([
                'email' => $email,
                'name' => 'Synth '.$email,
                'password' => Hash::make('synth-test'),
                'rol' => $rolLegacy,
            ]);
        }

        $desdeUtc ??= now('UTC')->subDay()->toDateTimeString();

        $ocupacionId = DB::table('ocupaciones_directivas')->insertGetId([
            'cupo_numero' => $cupo,
            'usuario_id' => $user->id,
            'desde_at' => $desdeUtc,
            'hasta_at' => $hastaUtc,
            'estado' => $estado->value,
            'creado_por' => null,
            'creado_at' => now('UTC'),
            'evidencia_id' => null,
            'motivo' => 'Ocupación sintética',
            'cerrado_at' => null,
            'cerrado_por' => null,
            'motivo_cierre' => null,
        ]);

        DB::table('cupos_directivos')->where('numero', $cupo)->update([
            'ocupacion_vigente_id' => $ocupacionId,
            'usuario_vigente_id' => $user->id,
            'updated_at' => now(),
        ]);

        if ($estado === EstadoOcupacionDirectiva::Habilitado) {
            DB::table('usuario_rol')->insert([
                'ocupacion_id' => $ocupacionId,
                'rol_id' => self::idRol($rolCodigo),
                'asignado_por' => null,
                'asignado_at' => now('UTC'),
                'revocado_at' => null,
            ]);
        }

        return ['user' => $user->fresh(), 'ocupacion_id' => $ocupacionId];
    }

    public static function revocarRolesOcupacion(int $ocupacionId): void
    {
        DB::table('usuario_rol')->where('ocupacion_id', $ocupacionId)->update([
            'revocado_at' => now('UTC'),
        ]);
    }

    public static function asegurarSocio(User $user, string $run = '11.111.111-1'): Socio
    {
        return Socio::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'run' => $run,
                'fecha_ingreso' => now()->subYear()->toDateString(),
                'unidad' => 'Synth',
                'prevision' => 'fonasa',
                'fecha_habilitacion_beneficios' => now()->subMonths(6)->toDateString(),
            ],
        );
    }

    public static function matrizConfiguracionAdmin(int $politicaId): void
    {
        foreach ([
            'configuracion.regla.consultar',
            'configuracion.regla.editar',
            'configuracion.regla.simular',
            'configuracion.regla.publicar',
            'configuracion.regla.evidencia_consultar',
        ] as $codigo) {
            self::concederRolPermiso($politicaId, 'ADMIN_COMITE', $codigo, 'GLOBAL');
        }
    }

    public static function matrizSeguridadAdmin(int $politicaId): void
    {
        self::vincularRolCupo($politicaId, 1, 'ADMIN_COMITE');
        foreach ([
            'seguridad.usuario.consultar',
            'seguridad.cupo.consultar',
            'seguridad.cupo.asignar',
            'seguridad.cupo.habilitar',
            'seguridad.cupo.suspender',
            'seguridad.cupo.revocar',
            'seguridad.presidencia.transferir',
            'seguridad.politica.consultar',
            'seguridad.politica.editar',
            'seguridad.politica.publicar',
            'seguridad.delegacion.consultar',
            'seguridad.delegacion.otorgar',
            'seguridad.delegacion.revocar',
            'seguridad.historial.consultar',
            'seguridad.cuenta.alta',
            'seguridad.cuenta.invitar',
            'seguridad.cuenta.recuperacion_asistida',
            'auditoria.evento.consultar',
        ] as $codigo) {
            self::concederRolPermiso($politicaId, 'ADMIN_COMITE', $codigo, 'GLOBAL');
        }
        self::matrizConfiguracionAdmin($politicaId);
        self::concederRolPermiso($politicaId, 'ADMIN_COMITE', 'reembolsos.solicitud.revisar', 'COMITE');
        foreach ([
            'aportes.municipal.consultar',
            'aportes.padron.consultar',
            'aportes.padron.generar',
            'aportes.padron.confirmar',
            'aportes.municipal.calcular',
            'aportes.municipal.confirmar',
            'aportes.municipal.registrar_recepcion',
            'beneficios.solicitud.revisar',
            'beneficios.solicitud.resolver',
            'beneficios.solicitud.votar',
            'beneficios.solicitud.consultar',
            'beneficios.documento.descargar',
            'finanzas.pago.consultar',
            'finanzas.pago.visar',
            'finanzas.pago.registrar',
            'bonos.liquidacion.consultar',
            'bonos.liquidacion.preparar',
            'bonos.liquidacion.importar',
            'bonos.liquidacion.calcular',
            'bonos.liquidacion.validar',
            'bonos.liquidacion.confirmar',
            'bonos.liquidacion.despachar',
            'bonos.liquidacion.exportar',
            'notificaciones.alerta.consultar',
            'notificaciones.aviso.consultar',
            'socios.ficha.consultar',
            'incorporaciones.solicitud.consultar',
            'incorporaciones.solicitud.revisar',
            'incorporaciones.solicitud.resolver',
            'socios.entrega_rrhh.consultar',
            'socios.entrega_rrhh.enviar',
            'cargas.vigencia.consultar',
            'cargas.vigencia.resolver',
            'cargas.alta.materializar',
            'cargas.identidad.rectificar',
        ] as $codigo) {
            self::concederRolPermiso($politicaId, 'ADMIN_COMITE', $codigo, 'COMITE');
        }
    }

    public static function politicaDelegable(
        int $politicaId,
        int $cupo,
        string $permisoCodigo,
        string $alcanceMaximo = 'ASIGNADO',
    ): void {
        DB::table('politica_delegable')->updateOrInsert(
            [
                'politica_id' => $politicaId,
                'numero_cupo' => $cupo,
                'permiso_id' => self::idPermiso($permisoCodigo),
            ],
            ['alcance_maximo' => $alcanceMaximo],
        );
    }

    public static function evidenciaActoPolitica(int $evidenciaId): void
    {
        DB::table('m11_evidencias_acto')->updateOrInsert(
            ['id' => $evidenciaId],
            [
                'tipo_acto' => 'POLITICA_PUBLICAR',
                'estado' => 'AUTORIZADO',
                'usuario_sucesor_id' => null,
                'referencia' => 'Acto sintético publicación matriz M11',
                'registrado_at' => now('UTC'),
            ],
        );
    }

    public static function evidenciaActoDelegacion(int $evidenciaId, int $usuarioDestinoId): void
    {
        DB::table('m11_evidencias_acto')->updateOrInsert(
            ['id' => $evidenciaId],
            [
                'tipo_acto' => 'DELEGACION_OTORGAR',
                'estado' => 'AUTORIZADO',
                'usuario_sucesor_id' => $usuarioDestinoId,
                'referencia' => 'Respaldo sintético delegación M11',
                'registrado_at' => now('UTC'),
            ],
        );
    }

    public static function evidenciaActoRecuperacionAsistida(int $evidenciaId, int $titularUserId): void
    {
        DB::table('m11_evidencias_acto')->updateOrInsert(
            ['id' => $evidenciaId],
            [
                'tipo_acto' => 'RECUPERACION_ASISTIDA',
                'estado' => 'AUTORIZADO',
                'usuario_sucesor_id' => $titularUserId,
                'referencia' => 'Acto sintético recuperación asistida M01',
                'registrado_at' => now('UTC'),
            ],
        );
    }

    public static function evidenciaActoPresidencia(
        int $evidenciaId,
        int $usuarioSucesorId,
        string $estado = 'AUTORIZADO',
    ): void {
        DB::table('m11_evidencias_acto')->updateOrInsert(
            ['id' => $evidenciaId],
            [
                'tipo_acto' => 'PRESIDENCIA_TRANSFERIR',
                'estado' => $estado,
                'usuario_sucesor_id' => $usuarioSucesorId,
                'referencia' => 'Acto sintético transferencia Presidencia',
                'registrado_at' => now('UTC'),
            ],
        );
    }

    public static function marcarCuentaVerificada(User $user): User
    {
        $user->forceFill(['email_verified_at' => now('UTC')])->save();

        return $user->fresh();
    }

    public static function versionControl(): int
    {
        return (int) DB::table('acceso_control')->where('id', 1)->value('version');
    }

    public static function delegar(
        int $politicaId,
        int $ocupacionOtorganteId,
        int $ocupacionDestinoId,
        string $permisoCodigo,
        string $alcance = 'ASIGNADO',
        ?string $desdeUtc = null,
        ?string $hastaUtc = null,
    ): int {
        $desdeUtc ??= now('UTC')->subHour()->toDateTimeString();

        return DB::table('delegaciones_permiso')->insertGetId([
            'politica_id' => $politicaId,
            'ocupacion_otorgante_id' => $ocupacionOtorganteId,
            'ocupacion_destino_id' => $ocupacionDestinoId,
            'permiso_id' => self::idPermiso($permisoCodigo),
            'alcance' => $alcance,
            'desde_at' => $desdeUtc,
            'hasta_at' => $hastaUtc,
            'motivo' => 'Delegación sintética',
            'evidencia_id' => null,
            'creado_at' => now('UTC'),
            'revocado_at' => null,
            'revocado_por' => null,
            'motivo_revocacion' => null,
        ]);
    }
}