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
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class CupoOcupacionCicloService
{
    public const ACCION_ASIGNAR = 'CUPO_ASIGNAR';

    public const ACCION_HABILITAR = 'CUPO_HABILITAR';

    public const ACCION_SUSPENDER = 'CUPO_SUSPENDER';

    public const ACCION_REVOCAR = 'CUPO_REVOCAR';

    public const RECURSO_TIPO = 'cupo_directivo';

    private const PERMISO_ASIGNAR = 'seguridad.cupo.asignar';

    private const PERMISO_HABILITAR = 'seguridad.cupo.habilitar';

    private const PERMISO_SUSPENDER = 'seguridad.cupo.suspender';

    private const PERMISO_REVOCAR = 'seguridad.cupo.revocar';

    public function __construct(
        private readonly ReconciliarOcupacionesVencidasService $reconciliar,
        private readonly AutorizacionCapacidadM11 $autorizacion,
        private readonly ResolverCapacidadesEfectivas $capacidades,
        private readonly M11EventoAuditoriaRegistro $auditoria,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function asignar(
        User $actor,
        int $cupoNumero,
        int $versionControl,
        int $usuarioId,
        string $desdeAt,
        ?string $hastaAt,
        ?int $evidenciaId,
        string $motivo,
        string $idempotencyKey,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $this->validarClaveIdempotencia($idempotencyKey);
        $this->assertCupoMutacion($cupoNumero);
        $motivo = $this->normalizarMotivo($motivo);

        $huella = M11CupoSolicitudHuella::asignar($versionControl, $usuarioId, $desdeAt, $hastaAt, $evidenciaId, $motivo);

        $previo = $this->buscarIdempotencia($actor, self::ACCION_ASIGNAR, $cupoNumero, $idempotencyKey);
        if ($previo !== null) {
            return $this->respuestaIdempotente($previo, $huella, self::PERMISO_ASIGNAR, $actor);
        }

        if (! User::query()->whereKey($usuarioId)->exists()) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La cuenta indicada no existe.');
        }

        $desdeAt = Carbon::parse($desdeAt)->utc()->toDateTimeString();
        $hastaAt = $hastaAt !== null ? Carbon::parse($hastaAt)->utc()->toDateTimeString() : null;

        try {
            return DB::transaction(function () use (
                $actor,
                $cupoNumero,
                $versionControl,
                $usuarioId,
                $desdeAt,
                $hastaAt,
                $evidenciaId,
                $motivo,
                $idempotencyKey,
                $huella,
                $ahoraUtc,
            ) {
                $this->assertAutorizado($actor, self::PERMISO_ASIGNAR, $ahoraUtc);
                $this->reconciliar->ejecutar($ahoraUtc);

                $control = $this->bloquearControl($versionControl);
                $politicaId = $this->obligarPoliticaVigente();

                $cupoFila = DB::table('cupos_directivos')->where('numero', $cupoNumero)->lockForUpdate()->first();
                if ($cupoFila?->ocupacion_vigente_id) {
                    $ocupacionVigente = DB::table('ocupaciones_directivas')->where('id', $cupoFila->ocupacion_vigente_id)->first();
                    if ($ocupacionVigente && $this->ocupacionMantienePlaza($ocupacionVigente, $ahoraUtc)) {
                        throw new M11ConflictoException('CUPO_OCUPADO', 'El cupo ya tiene una ocupación vigente.');
                    }
                }

                if ($this->usuarioTienePlazaActiva($usuarioId, $ahoraUtc)) {
                    throw new M11ConflictoException('USUARIO_CON_CUPO', 'El usuario ya tiene una plaza vigente.');
                }
                if ($this->cupoOcupado($cupoNumero, $ahoraUtc)) {
                    throw new M11ConflictoException('CUPO_OCUPADO', 'El cupo ya tiene una ocupación vigente.');
                }

                $ocupacionId = DB::table('ocupaciones_directivas')->insertGetId([
                'cupo_numero' => $cupoNumero,
                'usuario_id' => $usuarioId,
                'desde_at' => $desdeAt,
                'hasta_at' => $hastaAt,
                'estado' => EstadoOcupacionDirectiva::Reservado->value,
                'creado_por' => $actor->id,
                'creado_at' => now('UTC'),
                'evidencia_id' => $evidenciaId,
                'motivo' => $motivo,
            ]);

            DB::table('cupos_directivos')->where('numero', $cupoNumero)->update([
                'ocupacion_vigente_id' => $ocupacionId,
                'usuario_vigente_id' => $usuarioId,
                'updated_at' => now(),
            ]);

            $nuevaVersion = $this->incrementarControl($control);

            $cuerpo = [
                'data' => [
                    'cupo' => $cupoNumero,
                    'ocupacion_id' => $ocupacionId,
                    'usuario_id' => $usuarioId,
                    'estado' => EstadoOcupacionDirectiva::Reservado->value,
                    'version_control' => $nuevaVersion,
                    'politica_id' => $politicaId,
                    'permisos_efectivos' => [],
                ],
            ];

            $this->auditoria->registrar('CUPO_ASIGNADO', $actor->id, $cupoNumero, $ocupacionId, $nuevaVersion, [
                'usuario_id' => $usuarioId,
                'desde_at' => $desdeAt,
                'hasta_at' => $hastaAt,
            ]);

                $this->persistirIdempotencia($actor, self::ACCION_ASIGNAR, $cupoNumero, $idempotencyKey, 201, $cuerpo, $huella);

                return ['status' => 201, 'body' => $cuerpo];
            });
        } catch (M11ConflictoException $e) {
            throw $e;
        } catch (UniqueConstraintViolationException|\Illuminate\Database\QueryException $e) {
            throw $this->conflictoDesdeExcepcionPersistencia($e);
        }
    }

    /**
     * @param  list<string>  $rolesCodigos
     * @return array{status: int, body: array<string, mixed>}
     */
    public function habilitar(
        User $actor,
        int $cupoNumero,
        int $versionControl,
        int $ocupacionId,
        array $rolesCodigos,
        string $motivo,
        ?int $evidenciaId,
        string $idempotencyKey,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $this->validarClaveIdempotencia($idempotencyKey);
        $this->assertCupoMutacion($cupoNumero);
        $motivo = $this->normalizarMotivo($motivo);
        $rolesCodigos = array_values(array_unique(array_map('strval', $rolesCodigos)));
        if ($rolesCodigos === []) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Debe indicar al menos un rol.');
        }

        $huella = M11CupoSolicitudHuella::habilitar($versionControl, $ocupacionId, $rolesCodigos, $motivo, $evidenciaId);
        $previo = $this->buscarIdempotencia($actor, self::ACCION_HABILITAR, $cupoNumero, $idempotencyKey);
        if ($previo !== null) {
            return $this->respuestaIdempotente($previo, $huella, self::PERMISO_HABILITAR, $actor);
        }

        return DB::transaction(function () use (
            $actor,
            $cupoNumero,
            $versionControl,
            $ocupacionId,
            $rolesCodigos,
            $motivo,
            $evidenciaId,
            $idempotencyKey,
            $huella,
            $ahoraUtc,
        ) {
            $this->assertAutorizado($actor, self::PERMISO_HABILITAR, $ahoraUtc);
            $control = $this->bloquearControl($versionControl);
            $politicaId = $this->obligarPoliticaVigente();

            $ocupacion = $this->obtenerOcupacionDelCupo($cupoNumero, $ocupacionId);
            if (! in_array($ocupacion->estado, [
                EstadoOcupacionDirectiva::Reservado->value,
                EstadoOcupacionDirectiva::Suspendido->value,
            ], true)) {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'La ocupación no admite habilitación.');
            }

            if ($evidenciaId === null) {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'Se requiere evidencia_id para habilitar.');
            }

            $rolesIds = $this->validarRolesParaCupo($politicaId, $cupoNumero, $rolesCodigos);

            DB::table('ocupaciones_directivas')->where('id', $ocupacionId)->update([
                'estado' => EstadoOcupacionDirectiva::Habilitado->value,
                'evidencia_id' => $evidenciaId,
                'motivo' => $motivo,
            ]);

            DB::table('usuario_rol')->where('ocupacion_id', $ocupacionId)->delete();
            foreach ($rolesIds as $rolId) {
                DB::table('usuario_rol')->insert([
                    'ocupacion_id' => $ocupacionId,
                    'rol_id' => $rolId,
                    'asignado_por' => $actor->id,
                    'asignado_at' => now('UTC'),
                    'revocado_at' => null,
                ]);
            }

            $nuevaVersion = $this->incrementarControl($control);
            $usuario = User::query()->findOrFail((int) $ocupacion->usuario_id);

            $cuerpo = [
                'data' => [
                    'cupo' => $cupoNumero,
                    'ocupacion_id' => $ocupacionId,
                    'usuario_id' => (int) $ocupacion->usuario_id,
                    'estado' => EstadoOcupacionDirectiva::Habilitado->value,
                    'roles' => $rolesCodigos,
                    'version_control' => $nuevaVersion,
                    'permisos_efectivos' => $this->capacidades->resolver($usuario, $ahoraUtc)->toArray()['permisos'],
                ],
            ];

            $this->auditoria->registrar('CUPO_HABILITADO', $actor->id, $cupoNumero, $ocupacionId, $nuevaVersion, [
                'roles' => $rolesCodigos,
                'evidencia_id' => $evidenciaId,
            ]);

            $this->persistirIdempotencia($actor, self::ACCION_HABILITAR, $cupoNumero, $idempotencyKey, 200, $cuerpo, $huella);

            return ['status' => 200, 'body' => $cuerpo];
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function suspender(
        User $actor,
        int $cupoNumero,
        int $versionControl,
        int $ocupacionId,
        string $motivo,
        ?int $evidenciaId,
        string $idempotencyKey,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $this->validarClaveIdempotencia($idempotencyKey);
        $this->assertCupoMutacion($cupoNumero);
        $motivo = $this->normalizarMotivo($motivo);

        $huella = M11CupoSolicitudHuella::suspender($versionControl, $ocupacionId, $motivo, $evidenciaId);
        $previo = $this->buscarIdempotencia($actor, self::ACCION_SUSPENDER, $cupoNumero, $idempotencyKey);
        if ($previo !== null) {
            return $this->respuestaIdempotente($previo, $huella, self::PERMISO_SUSPENDER, $actor);
        }

        return DB::transaction(function () use (
            $actor,
            $cupoNumero,
            $versionControl,
            $ocupacionId,
            $motivo,
            $evidenciaId,
            $idempotencyKey,
            $huella,
            $ahoraUtc,
        ) {
            $this->assertAutorizado($actor, self::PERMISO_SUSPENDER, $ahoraUtc);
            $control = $this->bloquearControl($versionControl);
            $this->obligarPoliticaVigente();

            $ocupacion = $this->obtenerOcupacionDelCupo($cupoNumero, $ocupacionId);
            if ($ocupacion->estado !== EstadoOcupacionDirectiva::Habilitado->value) {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo se suspenden ocupaciones habilitadas.');
            }

            DB::table('ocupaciones_directivas')->where('id', $ocupacionId)->update([
                'estado' => EstadoOcupacionDirectiva::Suspendido->value,
                'motivo' => $motivo,
                'evidencia_id' => $evidenciaId ?? $ocupacion->evidencia_id,
            ]);

            $this->reconciliar->revocarDelegacionesOcupacion($ocupacionId, $actor->id, 'Suspensión de ocupación');

            $nuevaVersion = $this->incrementarControl($control);

            $cuerpo = [
                'data' => [
                    'cupo' => $cupoNumero,
                    'ocupacion_id' => $ocupacionId,
                    'estado' => EstadoOcupacionDirectiva::Suspendido->value,
                    'version_control' => $nuevaVersion,
                ],
            ];

            $this->auditoria->registrar('CUPO_SUSPENDIDO', $actor->id, $cupoNumero, $ocupacionId, $nuevaVersion, [
                'motivo' => $motivo,
            ]);

            $this->persistirIdempotencia($actor, self::ACCION_SUSPENDER, $cupoNumero, $idempotencyKey, 200, $cuerpo, $huella);

            return ['status' => 200, 'body' => $cuerpo];
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function revocar(
        User $actor,
        int $cupoNumero,
        int $versionControl,
        int $ocupacionId,
        string $motivo,
        ?int $evidenciaId,
        string $idempotencyKey,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $this->validarClaveIdempotencia($idempotencyKey);
        $this->assertCupoMutacion($cupoNumero);
        $motivo = $this->normalizarMotivo($motivo);

        $huella = M11CupoSolicitudHuella::revocar($versionControl, $ocupacionId, $motivo, $evidenciaId);
        $previo = $this->buscarIdempotencia($actor, self::ACCION_REVOCAR, $cupoNumero, $idempotencyKey);
        if ($previo !== null) {
            return $this->respuestaIdempotente($previo, $huella, self::PERMISO_REVOCAR, $actor);
        }

        return DB::transaction(function () use (
            $actor,
            $cupoNumero,
            $versionControl,
            $ocupacionId,
            $motivo,
            $evidenciaId,
            $idempotencyKey,
            $huella,
            $ahoraUtc,
        ) {
            $this->assertAutorizado($actor, self::PERMISO_REVOCAR, $ahoraUtc);
            $control = $this->bloquearControl($versionControl);
            $this->obligarPoliticaVigente();

            $ocupacion = $this->obtenerOcupacionDelCupo($cupoNumero, $ocupacionId);
            if ($ocupacion->estado === EstadoOcupacionDirectiva::Cerrado->value) {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'La ocupación ya está cerrada.');
            }

            $instante = ($ahoraUtc ?? now('UTC'))->toDateTimeString();

            DB::table('ocupaciones_directivas')->where('id', $ocupacionId)->update([
                'estado' => EstadoOcupacionDirectiva::Cerrado->value,
                'cerrado_at' => $instante,
                'cerrado_por' => $actor->id,
                'motivo_cierre' => $motivo,
                'hasta_at' => $ocupacion->hasta_at ?? $instante,
                'evidencia_id' => $evidenciaId ?? $ocupacion->evidencia_id,
            ]);

            DB::table('cupos_directivos')->where('numero', $cupoNumero)->update([
                'ocupacion_vigente_id' => null,
                'usuario_vigente_id' => null,
                'updated_at' => now(),
            ]);

            $this->reconciliar->revocarDelegacionesOcupacion($ocupacionId, $actor->id, 'Revocación de ocupación');
            $this->reconciliar->revocarRolesOcupacion($ocupacionId);

            $nuevaVersion = $this->incrementarControl($control);

            $cuerpo = [
                'data' => [
                    'cupo' => $cupoNumero,
                    'ocupacion_id' => $ocupacionId,
                    'estado' => EstadoOcupacionDirectiva::Cerrado->value,
                    'version_control' => $nuevaVersion,
                ],
            ];

            $this->auditoria->registrar('CUPO_REVOCADO', $actor->id, $cupoNumero, $ocupacionId, $nuevaVersion, [
                'motivo' => $motivo,
            ]);

            $this->persistirIdempotencia($actor, self::ACCION_REVOCAR, $cupoNumero, $idempotencyKey, 200, $cuerpo, $huella);

            return ['status' => 200, 'body' => $cuerpo];
        });
    }

    private function assertCupoMutacion(int $cupoNumero): void
    {
        if ($cupoNumero < 2 || $cupoNumero > 7) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Las mutaciones solo aplican a los cupos 2–7.');
        }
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

    private function cupoOcupado(int $cupoNumero, ?CarbonInterface $ahoraUtc): bool
    {
        $cupo = DB::table('cupos_directivos')->where('numero', $cupoNumero)->first();
        if (! $cupo?->ocupacion_vigente_id) {
            return false;
        }
        $ocupacion = DB::table('ocupaciones_directivas')->where('id', $cupo->ocupacion_vigente_id)->first();
        if (! $ocupacion) {
            return false;
        }

        return $this->ocupacionMantienePlaza($ocupacion, $ahoraUtc);
    }

    private function ocupacionMantienePlaza(object $ocupacion, ?CarbonInterface $ahoraUtc): bool
    {
        if ($ocupacion->estado === EstadoOcupacionDirectiva::Cerrado->value) {
            return false;
        }

        $instante = ($ahoraUtc ?? now('UTC'))->toDateTimeString();
        if ($ocupacion->hasta_at !== null && $ocupacion->hasta_at <= $instante) {
            return false;
        }

        return $ocupacion->desde_at <= $instante;
    }

    private function usuarioTienePlazaActiva(int $usuarioId, ?CarbonInterface $ahoraUtc): bool
    {
        if (DB::table('cupos_directivos')
            ->where('usuario_vigente_id', $usuarioId)
            ->whereNotNull('ocupacion_vigente_id')
            ->exists()) {
            return true;
        }

        $instante = ($ahoraUtc ?? now('UTC'))->toDateTimeString();

        return DB::table('ocupaciones_directivas')
            ->where('usuario_id', $usuarioId)
            ->whereIn('estado', [
                EstadoOcupacionDirectiva::Reservado->value,
                EstadoOcupacionDirectiva::Habilitado->value,
                EstadoOcupacionDirectiva::Suspendido->value,
            ])
            ->where('desde_at', '<=', $instante)
            ->where(function ($q) use ($instante) {
                $q->whereNull('hasta_at')->orWhere('hasta_at', '>', $instante);
            })
            ->exists();
    }

    private function obtenerOcupacionDelCupo(int $cupoNumero, int $ocupacionId): object
    {
        $cupo = DB::table('cupos_directivos')->where('numero', $cupoNumero)->first();
        if (! $cupo || (int) $cupo->ocupacion_vigente_id !== $ocupacionId) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La ocupación no coincide con el cupo vigente.');
        }
        $ocupacion = DB::table('ocupaciones_directivas')->where('id', $ocupacionId)->first();
        if (! $ocupacion) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Ocupación inexistente.');
        }

        return $ocupacion;
    }

    /**
     * @param  list<string>  $rolesCodigos
     * @return list<int>
     */
    private function validarRolesParaCupo(int $politicaId, int $cupoNumero, array $rolesCodigos): array
    {
        $rolesIds = [];
        foreach ($rolesCodigos as $codigo) {
            if ($codigo === 'ADMIN_COMITE' && $cupoNumero !== 1) {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'ADMIN_COMITE solo puede asignarse al cupo 1.');
            }
            $rolId = DB::table('roles')->where('codigo', $codigo)->where('activo', true)->value('id');
            if (! $rolId) {
                throw new M11ConflictoException('ESTADO_INVALIDO', "Rol desconocido: {$codigo}");
            }
            $permitido = DB::table('politica_cupo_rol')
                ->where('politica_id', $politicaId)
                ->where('numero_cupo', $cupoNumero)
                ->where('rol_id', $rolId)
                ->exists();
            if (! $permitido) {
                throw new M11ConflictoException('ESTADO_INVALIDO', "Rol no permitido en cupo {$cupoNumero}: {$codigo}");
            }
            $rolesIds[] = (int) $rolId;
        }

        return $rolesIds;
    }

    private function assertAutorizado(User $actor, string $permiso, ?CarbonInterface $ahoraUtc): void
    {
        if (! $this->autorizacion->autorizar($actor, $permiso, AlcanceM11::Global, [], $ahoraUtc)) {
            abort(403, 'Sin capacidad M11 para esta acción.');
        }
    }

    private function buscarIdempotencia(User $actor, string $accion, int $cupoNumero, string $clave): ?M11MutacionIdempotencia
    {
        return M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', $accion)
            ->where('recurso_tipo', self::RECURSO_TIPO)
            ->where('recurso_id', $cupoNumero)
            ->where('clave', trim($clave))
            ->first();
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    private function respuestaIdempotente(
        M11MutacionIdempotencia $previo,
        string $huella,
        string $permiso,
        User $actor,
    ): array {
        $guardada = $previo->resultado['solicitud_huella'] ?? null;
        if ($guardada !== null && $guardada !== $huella) {
            throw new M11ConflictoException(
                'IDEMPOTENCIA_CONFLICTO',
                'La clave idempotente ya fue usada con otra solicitud.',
            );
        }

        if (! $this->autorizacion->autorizar($actor, $permiso, AlcanceM11::Global)) {
            abort(403, 'Sin capacidad M11 para repetir esta operación.');
        }

        $body = $previo->resultado;
        unset($body['solicitud_huella']);

        return [
            'status' => (int) $previo->http_status,
            'body' => $body,
        ];
    }

    /**
     * @throws M11ConflictoException
     */
    private function conflictoDesdeExcepcionPersistencia(
        UniqueConstraintViolationException|\Illuminate\Database\QueryException $e,
    ): never {
        $texto = strtolower($e->getMessage());
        if (str_contains($texto, 'database is locked') || str_contains($texto, 'database locked')) {
            throw new M11ConflictoException('CUPO_OCUPADO', 'El cupo ya tiene una ocupación vigente.');
        }
        if (str_contains($texto, 'unique constraint failed') || str_contains($texto, 'unique')) {
            $codigo = str_contains($texto, 'usuario_vigente') ? 'USUARIO_CON_CUPO' : 'CUPO_OCUPADO';
            throw new M11ConflictoException(
                $codigo,
                $codigo === 'USUARIO_CON_CUPO'
                    ? 'El usuario ya tiene una plaza vigente.'
                    : 'El cupo ya tiene una ocupación vigente.',
            );
        }

        throw $e;
    }

    /**
     * @param  array<string, mixed>  $cuerpo
     */
    private function persistirIdempotencia(
        User $actor,
        string $accion,
        int $cupoNumero,
        string $clave,
        int $httpStatus,
        array $cuerpo,
        string $huella,
    ): void {
        M11MutacionIdempotencia::query()->create([
            'clave' => trim($clave),
            'actor_id' => $actor->id,
            'accion' => $accion,
            'recurso_tipo' => self::RECURSO_TIPO,
            'recurso_id' => $cupoNumero,
            'http_status' => $httpStatus,
            'resultado' => array_merge($cuerpo, ['solicitud_huella' => $huella]),
        ]);
    }
}