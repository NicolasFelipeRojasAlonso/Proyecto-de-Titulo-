<?php

namespace App\Services\M11\Delegaciones;

use App\Enums\AlcanceM11;
use App\Enums\EstadoOcupacionDirectiva;
use App\Exceptions\M11ConflictoException;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M11\M11DelegacionSolicitudHuella;
use App\Services\M11\ResolverCapacidadesEfectivas;
use App\Services\M11\Cupos\M11EventoAuditoriaRegistro;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class DelegacionPermisoService
{
    public const ACCION_OTORGAR = 'DELEGACION_OTORGAR';

    public const ACCION_REVOCAR = 'DELEGACION_REVOCAR';

    public const RECURSO_TIPO = 'delegacion_permiso';

    private const PERMISO_OTORGAR = 'seguridad.delegacion.otorgar';

    private const PERMISO_REVOCAR = 'seguridad.delegacion.revocar';

    private const TIPO_EVIDENCIA = 'DELEGACION_OTORGAR';

    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
        private readonly ResolverCapacidadesEfectivas $capacidades,
        private readonly M11EventoAuditoriaRegistro $auditoria,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function otorgar(
        User $actor,
        int $versionControl,
        int $ocupacionDestinoId,
        string $permisoCodigo,
        string $alcance,
        string $desdeAt,
        string $hastaAt,
        int $evidenciaId,
        string $motivo,
        string $idempotencyKey,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $this->validarClaveIdempotencia($idempotencyKey);
        $motivo = $this->normalizarMotivo($motivo);
        $alcanceEnum = AlcanceM11::tryFromString($alcance);
        if ($alcanceEnum === null) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Alcance inválido.');
        }

        $desdeAt = Carbon::parse($desdeAt)->utc()->toDateTimeString();
        $hastaAt = Carbon::parse($hastaAt)->utc()->toDateTimeString();
        if ($hastaAt <= $desdeAt) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La vigencia debe usar intervalo [desde, hasta).');
        }

        $huella = M11DelegacionSolicitudHuella::otorgar(
            $versionControl,
            $ocupacionDestinoId,
            $permisoCodigo,
            $alcanceEnum->value,
            $desdeAt,
            $hastaAt,
            $evidenciaId,
            $motivo,
        );
        $previo = $this->buscarIdempotencia($actor, self::ACCION_OTORGAR, $ocupacionDestinoId, $idempotencyKey);
        if ($previo !== null) {
            return $this->respuestaIdempotente($previo, $huella, self::PERMISO_OTORGAR, $actor);
        }

        $ocupacionOtorgante = $this->obligarOcupacionOtorgante($actor, $ahoraUtc);
        $ocupacionDestino = $this->obligarOcupacionDestino($ocupacionDestinoId, $ahoraUtc);
        $this->assertEvidenciaDelegacion($evidenciaId, (int) $ocupacionDestino->usuario_id);
        $this->validarPoliticaYPermiso(
            $permisoCodigo,
            $alcanceEnum,
            $actor,
            $ocupacionDestino,
            $ocupacionOtorgante,
            $ahoraUtc,
        );
        $this->assertSinSolapamiento($ocupacionDestinoId, $permisoCodigo, $desdeAt, $hastaAt);

        return DB::transaction(function () use (
            $actor,
            $versionControl,
            $ocupacionDestinoId,
            $permisoCodigo,
            $alcanceEnum,
            $desdeAt,
            $hastaAt,
            $evidenciaId,
            $motivo,
            $idempotencyKey,
            $huella,
            $ahoraUtc,
            $ocupacionOtorgante,
            $ocupacionDestino,
        ) {
            $this->assertAutorizado($actor, self::PERMISO_OTORGAR, $ahoraUtc);
            $control = $this->bloquearControl($versionControl);
            $politicaId = $this->obligarPoliticaVigente();
            $this->validarPoliticaYPermiso(
                $permisoCodigo,
                $alcanceEnum,
                $actor,
                $ocupacionDestino,
                $ocupacionOtorgante,
                $ahoraUtc,
            );
            $this->assertSinSolapamiento($ocupacionDestinoId, $permisoCodigo, $desdeAt, $hastaAt);

            $delegacionId = DB::table('delegaciones_permiso')->insertGetId([
                'politica_id' => $politicaId,
                'ocupacion_otorgante_id' => $ocupacionOtorgante->id,
                'ocupacion_destino_id' => $ocupacionDestinoId,
                'permiso_id' => $this->idPermiso($permisoCodigo),
                'alcance' => $alcanceEnum->value,
                'desde_at' => $desdeAt,
                'hasta_at' => $hastaAt,
                'motivo' => $motivo,
                'evidencia_id' => $evidenciaId,
                'creado_at' => now('UTC'),
                'revocado_at' => null,
                'revocado_por' => null,
                'motivo_revocacion' => null,
            ]);

            $nuevaVersion = $this->incrementarControl($control);
            $destinoUser = User::query()->findOrFail((int) $ocupacionDestino->usuario_id);

            $cuerpo = [
                'data' => [
                    'delegacion_id' => $delegacionId,
                    'permiso_codigo' => $permisoCodigo,
                    'alcance' => $alcanceEnum->value,
                    'desde_at' => $desdeAt,
                    'hasta_at' => $hastaAt,
                    'ocupacion_destino_id' => $ocupacionDestinoId,
                    'version_control' => $nuevaVersion,
                    'permisos_efectivos_destino' => $this->capacidades->resolver($destinoUser, $ahoraUtc)->toArray()['permisos'],
                ],
            ];

            $this->auditoria->registrar('DELEGACION_OTORGADA', $actor->id, null, $delegacionId, $nuevaVersion, [
                'permiso' => $permisoCodigo,
                'alcance' => $alcanceEnum->value,
                'ocupacion_destino_id' => $ocupacionDestinoId,
            ]);

            $this->persistirIdempotencia($actor, self::ACCION_OTORGAR, $ocupacionDestinoId, $idempotencyKey, 201, $cuerpo, $huella);

            return ['status' => 201, 'body' => $cuerpo];
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function revocar(
        User $actor,
        int $versionControl,
        int $delegacionId,
        string $motivo,
        string $idempotencyKey,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $this->validarClaveIdempotencia($idempotencyKey);
        $motivo = $this->normalizarMotivo($motivo);

        $huella = M11DelegacionSolicitudHuella::revocar($versionControl, $delegacionId, $motivo);
        $previo = $this->buscarIdempotencia($actor, self::ACCION_REVOCAR, $delegacionId, $idempotencyKey);
        if ($previo !== null) {
            return $this->respuestaIdempotente($previo, $huella, self::PERMISO_REVOCAR, $actor);
        }

        return DB::transaction(function () use (
            $actor,
            $versionControl,
            $delegacionId,
            $motivo,
            $idempotencyKey,
            $huella,
            $ahoraUtc,
        ) {
            $this->assertAutorizado($actor, self::PERMISO_REVOCAR, $ahoraUtc);
            $control = $this->bloquearControl($versionControl);
            $this->obligarPoliticaVigente();

            $delegacion = DB::table('delegaciones_permiso')->where('id', $delegacionId)->lockForUpdate()->first();
            if ($delegacion === null) {
                abort(404);
            }
            if ($delegacion->revocado_at !== null) {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'La delegación ya está revocada.');
            }

            $this->assertPuedeRevocar($actor, $delegacion, $ahoraUtc);

            $instante = ($ahoraUtc ?? now('UTC'))->toDateTimeString();
            DB::table('delegaciones_permiso')->where('id', $delegacionId)->update([
                'revocado_at' => $instante,
                'revocado_por' => $actor->id,
                'motivo_revocacion' => $motivo,
            ]);

            $nuevaVersion = $this->incrementarControl($control);
            $destino = DB::table('ocupaciones_directivas')->where('id', $delegacion->ocupacion_destino_id)->first();
            $destinoUser = $destino ? User::query()->find((int) $destino->usuario_id) : null;

            $cuerpo = [
                'data' => [
                    'delegacion_id' => $delegacionId,
                    'revocado_at' => $instante,
                    'version_control' => $nuevaVersion,
                    'permisos_efectivos_destino' => $destinoUser
                        ? $this->capacidades->resolver($destinoUser, $ahoraUtc)->toArray()['permisos']
                        : [],
                ],
            ];

            $this->auditoria->registrar('DELEGACION_REVOCADA', $actor->id, null, $delegacionId, $nuevaVersion, [
                'motivo' => $motivo,
            ]);

            $this->persistirIdempotencia($actor, self::ACCION_REVOCAR, $delegacionId, $idempotencyKey, 200, $cuerpo, $huella);

            return ['status' => 200, 'body' => $cuerpo];
        });
    }

    private function validarPoliticaYPermiso(
        string $permisoCodigo,
        AlcanceM11 $alcanceSolicitado,
        User $actor,
        object $ocupacionDestino,
        object $ocupacionOtorgante,
        ?CarbonInterface $ahoraUtc,
    ): void {
        $politicaId = (int) DB::table('acceso_control')->where('id', 1)->value('politica_vigente_id');
        $permiso = DB::table('permisos')->where('codigo', $permisoCodigo)->first();
        if ($permiso === null || ! $permiso->delegable || $permiso->reservado) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El permiso no es delegable.');
        }

        $regla = DB::table('politica_delegable')
            ->where('politica_id', $politicaId)
            ->where('numero_cupo', $ocupacionDestino->cupo_numero)
            ->where('permiso_id', $permiso->id)
            ->first();
        if ($regla === null) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El permiso no está habilitado para delegar en ese cupo.');
        }

        $alcanceMax = AlcanceM11::tryFromString($regla->alcance_maximo);
        if ($alcanceMax === null || ! $alcanceMax->cubre($alcanceSolicitado)) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Alcance excesivo para la política delegable.');
        }

        $directo = collect($this->capacidades->resolver($actor, $ahoraUtc)->permisos)
            ->first(fn ($p) => $p->codigo === $permisoCodigo && $p->origen === 'directo');
        if ($directo === null || ! $directo->alcance->cubre($alcanceSolicitado)) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El otorgante no tiene capacidad directa suficiente.');
        }

        if ((int) $ocupacionOtorgante->id === (int) $ocupacionDestino->id) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'No puede delegarse a la misma ocupación.');
        }
    }

    private function assertSinSolapamiento(int $ocupacionDestinoId, string $permisoCodigo, string $desdeAt, string $hastaAt): void
    {
        $permisoId = $this->idPermiso($permisoCodigo);
        $solapa = DB::table('delegaciones_permiso')
            ->where('ocupacion_destino_id', $ocupacionDestinoId)
            ->where('permiso_id', $permisoId)
            ->whereNull('revocado_at')
            ->where('desde_at', '<', $hastaAt)
            ->where('hasta_at', '>', $desdeAt)
            ->exists();
        if ($solapa) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Ya existe una delegación solapada para el mismo permiso.');
        }
    }

    private function obligarOcupacionDestino(int $ocupacionDestinoId, ?CarbonInterface $ahoraUtc): object
    {
        $instante = ($ahoraUtc ?? now('UTC'))->toDateTimeString();
        $row = DB::table('ocupaciones_directivas')->where('id', $ocupacionDestinoId)->first();
        if ($row === null
            || $row->estado !== EstadoOcupacionDirectiva::Habilitado->value
            || (int) $row->cupo_numero < 2
            || (int) $row->cupo_numero > 7
            || $row->desde_at > $instante
            || ($row->hasta_at !== null && $row->hasta_at <= $instante)) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El destinatario debe estar habilitado en un cupo 2–7.');
        }

        return $row;
    }

    private function obligarOcupacionOtorgante(User $actor, ?CarbonInterface $ahoraUtc): object
    {
        $instante = ($ahoraUtc ?? now('UTC'))->toDateTimeString();
        $row = DB::table('ocupaciones_directivas')
            ->where('usuario_id', $actor->id)
            ->where('estado', EstadoOcupacionDirectiva::Habilitado->value)
            ->where('desde_at', '<=', $instante)
            ->where(function ($q) use ($instante) {
                $q->whereNull('hasta_at')->orWhere('hasta_at', '>', $instante);
            })
            ->orderByDesc('desde_at')
            ->first();
        if ($row === null) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El otorgante debe tener una ocupación habilitada.');
        }

        return $row;
    }

    private function assertEvidenciaDelegacion(int $evidenciaId, int $usuarioDestinoId): void
    {
        $fila = DB::table('m11_evidencias_acto')->where('id', $evidenciaId)->first();
        if ($fila === null || $fila->tipo_acto !== self::TIPO_EVIDENCIA || $fila->estado !== 'AUTORIZADO') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Respaldo no autorizado para delegación.');
        }
        if ($fila->usuario_sucesor_id !== null && (int) $fila->usuario_sucesor_id !== $usuarioDestinoId) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El respaldo no corresponde al destinatario.');
        }
    }

    private function assertPuedeRevocar(User $actor, object $delegacion, ?CarbonInterface $ahoraUtc): void
    {
        if ($this->autorizacion->autorizar($actor, self::PERMISO_REVOCAR, AlcanceM11::Global, [], $ahoraUtc)) {
            return;
        }
        $ocupacion = $this->obligarOcupacionOtorgante($actor, $ahoraUtc);
        if ((int) $ocupacion->id !== (int) $delegacion->ocupacion_otorgante_id) {
            abort(403, 'Sin capacidad para revocar esta delegación.');
        }
    }

    private function idPermiso(string $codigo): int
    {
        return (int) DB::table('permisos')->where('codigo', $codigo)->value('id');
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

    private function assertAutorizado(User $actor, string $permiso, ?CarbonInterface $ahoraUtc): void
    {
        if (! $this->autorizacion->autorizar($actor, $permiso, AlcanceM11::Global, [], $ahoraUtc)
            && ! $this->autorizacion->autorizar($actor, $permiso, AlcanceM11::Comite, [], $ahoraUtc)) {
            abort(403, 'Sin capacidad M11 para esta operación.');
        }
    }

    private function buscarIdempotencia(User $actor, string $accion, int $recursoId, string $clave): ?M11MutacionIdempotencia
    {
        return M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', $accion)
            ->where('recurso_tipo', self::RECURSO_TIPO)
            ->where('recurso_id', $recursoId)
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
        if (! $this->autorizacion->autorizar($actor, $permiso, AlcanceM11::Global)
            && ! $this->autorizacion->autorizar($actor, $permiso, AlcanceM11::Comite)) {
            abort(403, 'Sin capacidad para repetir esta operación.');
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
        string $accion,
        int $recursoId,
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
            'recurso_id' => $recursoId,
            'http_status' => $httpStatus,
            'resultado' => array_merge($cuerpo, ['solicitud_huella' => $huella]),
        ]);
    }
}