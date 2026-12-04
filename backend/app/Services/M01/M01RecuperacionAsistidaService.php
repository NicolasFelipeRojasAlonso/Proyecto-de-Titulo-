<?php

namespace App\Services\M01;

use App\Enums\AlcanceM11;
use App\Exceptions\M11ConflictoException;
use App\Models\M01EnlaceAcceso;
use App\Models\M01RecuperacionAsistidaCaso;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M12\M12BitacoraEscritor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class M01RecuperacionAsistidaService
{
    public const ACCION_ABRIR = 'RECUPERACION_ASISTIDA_ABRIR';

    public const ACCION_RESOLVER = 'RECUPERACION_ASISTIDA_RESOLVER';

    public const RECURSO_TIPO = 'cuenta_usuario';

  private const PERMISO = 'seguridad.cuenta.recuperacion_asistida';

    private const TIPO_ACTO = 'RECUPERACION_ASISTIDA';

    private const CUPO_PRESIDENCIA = 1;

    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
        private readonly M01EnlaceAccesoService $enlaces,
        private readonly M01CorreoSimService $correo,
        private readonly M01RevocacionCredencialService $revocacion,
        private readonly M01LimitesAccesoService $limites,
        private readonly M12BitacoraEscritor $bitacora,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function abrirCaso(
        User $actor,
        User $titular,
        int $versionControl,
        int $evidenciaId,
        string $motivo,
        string $idempotencyKey,
    ): array {
        $this->validarClaveIdempotencia($idempotencyKey);
        $motivo = $this->normalizarMotivo($motivo);
        $huella = M01RecuperacionAsistidaHuella::abrirCaso($titular->id, $versionControl, $evidenciaId, $motivo);

        $previo = $this->buscarIdempotencia($actor, self::ACCION_ABRIR, $titular->id, $idempotencyKey);
        if ($previo !== null) {
            return $this->respuestaIdempotente($previo, $huella, $actor, self::PERMISO);
        }

        if (! $this->autorizacion->autorizar($actor, self::PERMISO, AlcanceM11::Global)) {
            abort(403, 'Permiso insuficiente.');
        }

        $this->assertNoTitularPresidencia($titular);
        $this->assertElegibleTitular($titular);
        $this->assertEvidenciaAutorizada($evidenciaId, $titular->id);
        $this->assertVersionControl($versionControl);

        return DB::transaction(function () use ($actor, $titular, $versionControl, $evidenciaId, $motivo, $idempotencyKey, $huella) {
            $abierto = M01RecuperacionAsistidaCaso::query()
                ->where('titular_user_id', $titular->id)
                ->where('estado', 'ABIERTO')
                ->lockForUpdate()
                ->first();
            if ($abierto !== null) {
                $cuerpo = $this->cuerpoCaso($abierto);

                return $this->finalizarIdempotencia($actor, self::ACCION_ABRIR, $titular->id, $idempotencyKey, 200, $cuerpo, $huella);
            }

            $caso = M01RecuperacionAsistidaCaso::query()->create([
                'folio' => 'RA-'.Str::upper(Str::random(8)),
                'titular_user_id' => $titular->id,
                'actor_apertura_id' => $actor->id,
                'estado' => 'ABIERTO',
                'motivo' => $motivo,
                'evidencia_id' => $evidenciaId,
                'version_control' => $versionControl,
            ]);

            $this->bitacora->agregarDesdeM01(
                'RECUPERACION_ASISTIDA_ABIERTA',
                $titular->id,
                ['caso_id' => $caso->id, 'folio' => $caso->folio, 'actor_id' => $actor->id],
                'USUARIO',
                (string) $titular->id,
            );

            $cuerpo = $this->cuerpoCaso($caso);

            return $this->finalizarIdempotencia($actor, self::ACCION_ABRIR, $titular->id, $idempotencyKey, 201, $cuerpo, $huella);
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function resolverCaso(
        User $actor,
        M01RecuperacionAsistidaCaso $caso,
        int $versionControl,
        string $contactoEmail,
        string $idempotencyKey,
    ): array {
        $this->validarClaveIdempotencia($idempotencyKey);
        $contactoEmail = mb_strtolower(trim($contactoEmail));
        if ($contactoEmail === '' || ! filter_var($contactoEmail, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['contacto_email' => ['Correo de contacto inválido.']]);
        }

        $huella = M01RecuperacionAsistidaHuella::resolverCaso($caso->id, $versionControl, $contactoEmail);
        $previo = $this->buscarIdempotencia($actor, self::ACCION_RESOLVER, $caso->id, $idempotencyKey);
        if ($previo !== null) {
            return $this->respuestaIdempotente($previo, $huella, $actor, self::PERMISO);
        }

        if (! $this->autorizacion->autorizar($actor, self::PERMISO, AlcanceM11::Global)) {
            abort(403, 'Permiso insuficiente.');
        }

        $this->assertVersionControl($versionControl);

        if (User::query()->where('email', $contactoEmail)->where('id', '!=', $caso->titular_user_id)->exists()) {
            throw ValidationException::withMessages(['contacto_email' => ['El correo ya está asignado a otra cuenta.']]);
        }

        return DB::transaction(function () use ($actor, $caso, $versionControl, $contactoEmail, $idempotencyKey, $huella) {
            $caso = M01RecuperacionAsistidaCaso::query()->whereKey($caso->id)->lockForUpdate()->firstOrFail();
            if ($caso->estado === 'RESUELTO') {
                $cuerpo = $this->cuerpoCaso($caso);

                return $this->finalizarIdempotencia($actor, self::ACCION_RESOLVER, $caso->id, $idempotencyKey, 200, $cuerpo, $huella);
            }
            if ($caso->estado !== 'ABIERTO') {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'El caso no admite resolución.');
            }

            $titular = User::query()->whereKey($caso->titular_user_id)->lockForUpdate()->firstOrFail();
            $this->assertNoTitularPresidencia($titular);

            $emision = $this->enlaces->emitir(
                $titular,
                M01EnlaceAccesoService::PROPOSITO_RECUPERACION_ASISTIDA,
                actorId: $actor->id,
                motivoCodigo: 'CASO_'.$caso->id,
                contactoDestino: $contactoEmail,
                recuperacionAsistidaCasoId: $caso->id,
            );

            $this->correo->registrarEntrega(
                $titular,
                M01EnlaceAccesoService::PROPOSITO_RECUPERACION_ASISTIDA,
                '/recuperacion-asistida',
                $emision['token'],
                $emision['enlace'],
                destinatarioOverride: $contactoEmail,
            );

            $caso->forceFill([
                'estado' => 'RESUELTO',
                'contacto_email_normalizado' => $contactoEmail,
                'actor_resolucion_id' => $actor->id,
                'resuelto_at' => now('UTC'),
            ])->save();

            $this->bitacora->agregarDesdeM01(
                'RECUPERACION_ASISTIDA_RESUELTA',
                $titular->id,
                ['caso_id' => $caso->id, 'folio' => $caso->folio, 'actor_id' => $actor->id],
                'USUARIO',
                (string) $titular->id,
            );

            $cuerpo = $this->cuerpoCaso($caso->fresh());

            return $this->finalizarIdempotencia($actor, self::ACCION_RESOLVER, $caso->id, $idempotencyKey, 200, $cuerpo, $huella);
        });
    }

    public function confirmar(
        string $token,
        string $password,
        string $passwordConfirmation,
        ?Carbon $reloj = null,
        ?string $ip = null,
    ): void {
        $reloj ??= now('UTC');
        $this->limites->exigirDisponible();
        if ($ip !== null) {
            $ventanaCorta = (int) config('bienestar.m01.ventana_limites_corta_seg', 900);
            $conf = $this->limites->intentar(
                M01LimitesAccesoService::OP_CONFIRMACION_IP,
                $ip,
                (int) config('bienestar.m01.confirmacion_limite_ip_15min', 10),
                $ventanaCorta,
                $reloj,
            );
            if (! $conf['permitido']) {
                throw ValidationException::withMessages(['token' => ['Enlace inválido o vencido.']]);
            }
        }

        DB::transaction(function () use ($token, $password, $passwordConfirmation, $reloj) {
            $enlace = $this->enlaces->resolverParaConsumo(
                $token,
                M01EnlaceAccesoService::PROPOSITO_RECUPERACION_ASISTIDA,
                $reloj,
            );

            $user = User::query()->whereKey($enlace->user_id)->lockForUpdate()->firstOrFail();
            $estadoPrevio = (string) $user->m01_estado_cuenta;

            if ($estadoPrevio === 'invitada') {
                throw ValidationException::withMessages(['token' => ['Enlace inválido o vencido.']]);
            }

            $enlace = M01EnlaceAcceso::query()->whereKey($enlace->id)->lockForUpdate()->firstOrFail();
            if ($enlace->consumed_at !== null || $enlace->revoked_at !== null || $enlace->expires_at->lessThanOrEqualTo($reloj)) {
                throw ValidationException::withMessages(['token' => ['Enlace inválido o vencido.']]);
            }

            $contacto = $enlace->contacto_destino ?? null;
            if ($contacto === null || $contacto === '') {
                throw ValidationException::withMessages(['token' => ['Enlace inválido o vencido.']]);
            }

            if ($password !== $passwordConfirmation) {
                throw ValidationException::withMessages(['password_confirmation' => ['La confirmación no coincide.']]);
            }

            $this->revocacion->aplicarNuevaContrasena($user, $password);
            $user->forceFill([
                'email' => $contacto,
                'email_verified_at' => now('UTC'),
            ]);
            if ($estadoPrevio !== 'suspendida') {
                $user->m01_estado_cuenta = 'activa';
            }
            $user->save();

            $this->enlaces->marcarConsumido($enlace);
            $this->revocacion->invalidarEnlacesPendientes($user);

            $this->bitacora->agregarDesdeM01(
                'RECUPERACION_ASISTIDA_CONFIRMADA',
                $user->id,
                [
                    'cuenta_id' => $user->id,
                    'proposito' => M01EnlaceAccesoService::PROPOSITO_RECUPERACION_ASISTIDA,
                    'estado_cuenta' => $user->m01_estado_cuenta,
                ],
                'USUARIO',
                (string) $user->id,
            );
        });
    }

  /**
   * @return array{caso: M01RecuperacionAsistidaCaso, user: User, contacto_enmascarado: string}
   */
    public function previsualizar(string $tokenPlano, ?Carbon $reloj = null): array
    {
        $info = $this->enlaces->previsualizar(
            $tokenPlano,
            M01EnlaceAccesoService::PROPOSITO_RECUPERACION_ASISTIDA,
            $reloj,
        );
        $contacto = $info['enlace']->contacto_destino ?? '';

        return [
            'user' => $info['user'],
            'caso' => $info['enlace']->recuperacion_asistida_caso_id
                ? M01RecuperacionAsistidaCaso::query()->find($info['enlace']->recuperacion_asistida_caso_id)
                : null,
            'contacto_enmascarado' => $this->enmascararEmail($contacto),
        ];
    }

    private function assertNoTitularPresidencia(User $titular): void
    {
        $titularId = DB::table('cupos_directivos')->where('numero', self::CUPO_PRESIDENCIA)->value('usuario_vigente_id');
        if ((int) $titularId === $titular->id) {
            abort(403, 'La recuperación del titular de Presidencia debe tramitarse mediante el procedimiento M11 de transferencia.');
        }
    }

    private function assertElegibleTitular(User $titular): void
    {
        $estado = (string) $titular->m01_estado_cuenta;
        if ($estado === 'invitada') {
            throw ValidationException::withMessages(['titular' => ['La cuenta invitada debe activarse por invitación.']]);
        }
    }

    private function assertEvidenciaAutorizada(int $evidenciaId, int $titularId): void
    {
        $fila = DB::table('m11_evidencias_acto')->where('id', $evidenciaId)->first();
        if ($fila === null) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El acto de respaldo no está registrado.');
        }
        if ($fila->tipo_acto !== self::TIPO_ACTO || $fila->estado !== 'AUTORIZADO') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El documento de respaldo no está autorizado para esta recuperación.');
        }
        if ($fila->usuario_sucesor_id !== null && (int) $fila->usuario_sucesor_id !== $titularId) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El acto no corresponde al titular indicado.');
        }
    }

    private function assertVersionControl(int $versionEsperada): void
    {
        $actual = (int) DB::table('acceso_control')->where('id', 1)->value('version');
        if ($actual !== $versionEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La versión de control no coincide.');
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
    private function respuestaIdempotente(M11MutacionIdempotencia $previo, string $huella, User $actor, string $permiso): array
    {
        $guardada = $previo->resultado['solicitud_huella'] ?? null;
        if ($guardada !== null && $guardada !== $huella) {
            throw new M11ConflictoException(
                'IDEMPOTENCIA_CONFLICTO',
                'La clave idempotente ya fue usada con otra solicitud.',
            );
        }

        if (! $this->autorizacion->autorizar($actor, $permiso, AlcanceM11::Global)) {
            abort(403, 'Permiso insuficiente.');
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
     * @return array{status: int, body: array<string, mixed>}
     */
    private function finalizarIdempotencia(
        User $actor,
        string $accion,
        int $recursoId,
        string $clave,
        int $httpStatus,
        array $cuerpo,
        string $huella,
    ): array {
        M11MutacionIdempotencia::query()->create([
            'clave' => trim($clave),
            'actor_id' => $actor->id,
            'accion' => $accion,
            'recurso_tipo' => self::RECURSO_TIPO,
            'recurso_id' => $recursoId,
            'http_status' => $httpStatus,
            'resultado' => array_merge($cuerpo, ['solicitud_huella' => $huella]),
        ]);

        return ['status' => $httpStatus, 'body' => $cuerpo];
    }

    /**
     * @return array<string, mixed>
     */
    private function cuerpoCaso(M01RecuperacionAsistidaCaso $caso): array
    {
        return [
            'id' => $caso->id,
            'folio' => $caso->folio,
            'estado' => $caso->estado,
            'titular_user_id' => $caso->titular_user_id,
            'contacto_email' => $caso->contacto_email_normalizado,
            'version_control' => $caso->version_control,
        ];
    }

    private function enmascararEmail(string $email): string
    {
        $partes = explode('@', $email);
        if (count($partes) !== 2) {
            return '***';
        }
        $local = $partes[0];
        $dominio = $partes[1];
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $visible.'***@'.$dominio;
    }
}