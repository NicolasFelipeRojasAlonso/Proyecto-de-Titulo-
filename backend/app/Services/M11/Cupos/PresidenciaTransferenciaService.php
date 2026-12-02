<?php

namespace App\Services\M11\Cupos;

use App\Enums\AlcanceM11;
use App\Enums\EstadoOcupacionDirectiva;
use App\Exceptions\M11ConflictoException;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M11\M11CupoSolicitudHuella;
use App\Services\M11\ResolverCapacidadesEfectivas;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class PresidenciaTransferenciaService
{
    public const ACCION = 'PRESIDENCIA_TRANSFERIR';

    public const RECURSO_TIPO = 'cupo_directivo';

    public const CUPO_PRESIDENCIA = 1;

    private const PERMISO_TRANSFERIR = 'seguridad.presidencia.transferir';

    private const TIPO_ACTO = 'PRESIDENCIA_TRANSFERIR';

    private const ROL_ADMIN = 'ADMIN_COMITE';

    public function __construct(
        private readonly ReconciliarOcupacionesVencidasService $reconciliar,
        private readonly AutorizacionCapacidadM11 $autorizacion,
        private readonly ResolverCapacidadesEfectivas $capacidades,
        private readonly M11EventoAuditoriaRegistro $auditoria,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function transferir(
        User $actor,
        int $versionControl,
        int $usuarioSucesorId,
        int $evidenciaId,
        string $motivo,
        string $idempotencyKey,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $this->validarClaveIdempotencia($idempotencyKey);
        $motivo = $this->normalizarMotivo($motivo);

        $huella = M11CupoSolicitudHuella::transferirPresidencia($versionControl, $usuarioSucesorId, $evidenciaId, $motivo);
        $previo = $this->buscarIdempotencia($actor, $idempotencyKey);
        if ($previo !== null) {
            return $this->respuestaIdempotente($previo, $huella, $actor);
        }

        if ($usuarioSucesorId === $actor->id) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El sucesor debe ser distinto del titular vigente.');
        }

        $sucesor = User::query()->find($usuarioSucesorId);
        if ($sucesor === null) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La cuenta sucesora no existe.');
        }
        $this->assertCuentaActivaVerificada($sucesor);
        $this->assertEvidenciaAutorizada($evidenciaId, $usuarioSucesorId);

        try {
            return DB::transaction(function () use (
                $actor,
                $versionControl,
                $usuarioSucesorId,
                $evidenciaId,
                $motivo,
                $idempotencyKey,
                $huella,
                $ahoraUtc,
                $sucesor,
            ) {
                $this->assertTitularPresidencia($actor);
                $this->assertAutorizado($actor, $ahoraUtc);
                $this->reconciliar->ejecutar($ahoraUtc);

                $control = $this->bloquearControl($versionControl);
                $politicaId = $this->obligarPoliticaVigente();
                $this->validarRolAdminEnPolitica($politicaId);

                $cupo1 = DB::table('cupos_directivos')->where('numero', self::CUPO_PRESIDENCIA)->lockForUpdate()->first();
                if ((int) ($cupo1->usuario_vigente_id ?? 0) !== $actor->id) {
                    throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo el titular vigente del cupo 1 puede transferir.');
                }

                $instante = ($ahoraUtc ?? now('UTC'))->toDateTimeString();
                $ocupacionSalienteId = (int) $cupo1->ocupacion_vigente_id;
                $cupoLiberado = null;

                $this->cerrarOcupacion($ocupacionSalienteId, self::CUPO_PRESIDENCIA, $actor->id, 'Transferencia de Presidencia', $instante);

                $otroCupo = DB::table('cupos_directivos')
                    ->where('usuario_vigente_id', $usuarioSucesorId)
                    ->where('numero', '!=', self::CUPO_PRESIDENCIA)
                    ->first();
                if ($otroCupo?->ocupacion_vigente_id) {
                    $cupoLiberado = (int) $otroCupo->numero;
                    $this->cerrarOcupacion(
                        (int) $otroCupo->ocupacion_vigente_id,
                        $cupoLiberado,
                        $actor->id,
                        'Cierre por ascenso a Presidencia',
                        $instante,
                    );
                }

                $nuevaOcupacionId = DB::table('ocupaciones_directivas')->insertGetId([
                    'cupo_numero' => self::CUPO_PRESIDENCIA,
                    'usuario_id' => $usuarioSucesorId,
                    'desde_at' => $instante,
                    'hasta_at' => null,
                    'estado' => EstadoOcupacionDirectiva::Habilitado->value,
                    'creado_por' => $actor->id,
                    'creado_at' => now('UTC'),
                    'evidencia_id' => $evidenciaId,
                    'motivo' => $motivo,
                ]);

                DB::table('usuario_rol')->insert([
                    'ocupacion_id' => $nuevaOcupacionId,
                    'rol_id' => $this->idRol(self::ROL_ADMIN),
                    'asignado_por' => $actor->id,
                    'asignado_at' => now('UTC'),
                    'revocado_at' => null,
                ]);

                DB::table('cupos_directivos')->where('numero', self::CUPO_PRESIDENCIA)->update([
                    'ocupacion_vigente_id' => $nuevaOcupacionId,
                    'usuario_vigente_id' => $usuarioSucesorId,
                    'updated_at' => now(),
                ]);

                $nuevaVersion = $this->incrementarControl($control);

                $cuerpo = [
                    'data' => [
                        'cupo' => self::CUPO_PRESIDENCIA,
                        'ocupacion_id' => $nuevaOcupacionId,
                        'usuario_id' => $usuarioSucesorId,
                        'titular_anterior_id' => $actor->id,
                        'cupo_liberado' => $cupoLiberado,
                        'estado' => EstadoOcupacionDirectiva::Habilitado->value,
                        'roles' => [self::ROL_ADMIN],
                        'version_control' => $nuevaVersion,
                        'evidencia_id' => $evidenciaId,
                        'permisos_efectivos' => $this->capacidades->resolver($sucesor, $ahoraUtc)->toArray()['permisos'],
                    ],
                ];

                $this->auditoria->registrar('PRESIDENCIA_TRANSFERIDA', $actor->id, self::CUPO_PRESIDENCIA, $nuevaOcupacionId, $nuevaVersion, [
                    'titular_anterior_id' => $actor->id,
                    'usuario_sucesor_id' => $usuarioSucesorId,
                    'cupo_liberado' => $cupoLiberado,
                    'evidencia_id' => $evidenciaId,
                ]);

                $this->persistirIdempotencia($actor, $idempotencyKey, 200, $cuerpo, $huella);

                return ['status' => 200, 'body' => $cuerpo];
            });
        } catch (M11ConflictoException $e) {
            throw $e;
        }
    }

    private function assertTitularPresidencia(User $actor): void
    {
        $titularId = DB::table('cupos_directivos')->where('numero', self::CUPO_PRESIDENCIA)->value('usuario_vigente_id');
        if ((int) $titularId !== $actor->id) {
            abort(403, 'Solo el titular del cupo 1 puede transferir la Presidencia.');
        }
    }

    private function assertCuentaActivaVerificada(User $user): void
    {
        if ($user->email_verified_at === null) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El sucesor debe tener una cuenta verificada.');
        }
    }

    private function assertEvidenciaAutorizada(int $evidenciaId, int $usuarioSucesorId): void
    {
        $fila = DB::table('m11_evidencias_acto')->where('id', $evidenciaId)->first();
        if ($fila === null) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El acto de respaldo no está registrado.');
        }
        if ($fila->tipo_acto !== self::TIPO_ACTO || $fila->estado !== 'AUTORIZADO') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El documento de respaldo no está autorizado para esta transferencia.');
        }
        if ($fila->usuario_sucesor_id !== null && (int) $fila->usuario_sucesor_id !== $usuarioSucesorId) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El acto no corresponde al sucesor indicado.');
        }
    }

    private function validarRolAdminEnPolitica(int $politicaId): void
    {
        $existe = DB::table('politica_cupo_rol')
            ->where('politica_id', $politicaId)
            ->where('numero_cupo', self::CUPO_PRESIDENCIA)
            ->where('rol_id', $this->idRol(self::ROL_ADMIN))
            ->exists();
        if (! $existe) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La política no admite ADMIN_COMITE en el cupo 1.');
        }
    }

    private function cerrarOcupacion(int $ocupacionId, int $cupoNumero, int $actorId, string $motivo, string $instante): void
    {
        $ocupacion = DB::table('ocupaciones_directivas')->where('id', $ocupacionId)->lockForUpdate()->first();
        if ($ocupacion === null || $ocupacion->estado === EstadoOcupacionDirectiva::Cerrado->value) {
            return;
        }

        DB::table('ocupaciones_directivas')->where('id', $ocupacionId)->update([
            'estado' => EstadoOcupacionDirectiva::Cerrado->value,
            'cerrado_at' => $instante,
            'cerrado_por' => $actorId,
            'motivo_cierre' => $motivo,
            'hasta_at' => $ocupacion->hasta_at ?? $instante,
        ]);

        DB::table('cupos_directivos')
            ->where('numero', $cupoNumero)
            ->where('ocupacion_vigente_id', $ocupacionId)
            ->update([
                'ocupacion_vigente_id' => null,
                'usuario_vigente_id' => null,
                'updated_at' => now(),
            ]);

        $this->reconciliar->revocarDelegacionesOcupacion($ocupacionId, $actorId, $motivo);
        $this->reconciliar->revocarRolesOcupacion($ocupacionId);
    }

    private function idRol(string $codigo): int
    {
        return (int) DB::table('roles')->where('codigo', $codigo)->value('id');
    }

    private function validarClaveIdempotencia(string $clave): void
    {
        $clave = trim($clave);
        if ($clave === '' || strlen($clave) > 128) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Idempotency-Key inválida.');
        }
    }

    private function normalizarMotivo(string $motivo): string
    {
        $motivo = trim($motivo);
        if ($motivo === '' || strlen($motivo) > 500) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El motivo es obligatorio (máx. 500 caracteres).');
        }

        return $motivo;
    }

    private function bloquearControl(int $versionEsperada): object
    {
        $control = DB::table('acceso_control')->where('id', 1)->lockForUpdate()->first();
        if (! $control || (int) $control->version !== $versionEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La versión de control no coincide.');
        }

        return $control;
    }

    private function incrementarControl(object $control): int
    {
        $nueva = (int) $control->version + 1;
        DB::table('acceso_control')->where('id', 1)->update([
            'version' => $nueva,
            'updated_at' => now(),
        ]);

        return $nueva;
    }

    private function obligarPoliticaVigente(): int
    {
        $control = DB::table('acceso_control')->where('id', 1)->first();
        if (! $control?->politica_vigente_id) {
            throw new M11ConflictoException('POLITICA_PENDIENTE', 'No hay política de acceso vigente.');
        }
        $politica = DB::table('politicas_acceso')
            ->where('id', $control->politica_vigente_id)
            ->where('estado', 'VIGENTE')
            ->first();
        if (! $politica) {
            throw new M11ConflictoException('POLITICA_PENDIENTE', 'La política vigente no está disponible.');
        }

        return (int) $politica->id;
    }

    private function assertAutorizado(User $actor, ?CarbonInterface $ahoraUtc): void
    {
        if (! $this->autorizacion->autorizar($actor, self::PERMISO_TRANSFERIR, AlcanceM11::Global, [], $ahoraUtc)) {
            abort(403, 'Sin capacidad para transferir la Presidencia.');
        }
    }

    private function buscarIdempotencia(User $actor, string $clave): ?M11MutacionIdempotencia
    {
        return M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION)
            ->where('recurso_tipo', self::RECURSO_TIPO)
            ->where('recurso_id', self::CUPO_PRESIDENCIA)
            ->where('clave', trim($clave))
            ->first();
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    private function respuestaIdempotente(M11MutacionIdempotencia $previo, string $huella, User $actor): array
    {
        $guardada = $previo->resultado['solicitud_huella'] ?? null;
        if ($guardada !== null && $guardada !== $huella) {
            throw new M11ConflictoException(
                'IDEMPOTENCIA_CONFLICTO',
                'La clave idempotente ya fue usada con otra solicitud.',
            );
        }

        if (! $this->autorizacion->autorizar($actor, self::PERMISO_TRANSFERIR, AlcanceM11::Global)) {
            abort(403, 'Sin capacidad para repetir esta transferencia.');
        }

        $body = $previo->resultado;
        unset($body['solicitud_huella']);

        return [
            'status' => (int) $previo->http_status,
            'body' => $body,
        ];
    }

    /**
     * @param  array<string, mixed>  $cuerpo
     */
    private function persistirIdempotencia(
        User $actor,
        string $clave,
        int $httpStatus,
        array $cuerpo,
        string $huella,
    ): void {
        M11MutacionIdempotencia::query()->create([
            'clave' => trim($clave),
            'actor_id' => $actor->id,
            'accion' => self::ACCION,
            'recurso_tipo' => self::RECURSO_TIPO,
            'recurso_id' => self::CUPO_PRESIDENCIA,
            'http_status' => $httpStatus,
            'resultado' => array_merge($cuerpo, ['solicitud_huella' => $huella]),
        ]);
    }
}