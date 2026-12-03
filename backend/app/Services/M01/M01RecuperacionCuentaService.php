<?php

namespace App\Services\M01;

use App\Models\M01EnlaceAcceso;
use App\Models\M01RecuperacionPendiente;
use App\Models\User;
use App\Services\M12\M12BitacoraEscritor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class M01RecuperacionCuentaService
{
    public function __construct(
        private readonly M01EnlaceAccesoService $enlaces,
        private readonly M01CorreoSimService $correo,
        private readonly M01RevocacionCredencialService $revocacion,
        private readonly M01InvalidarSesionesWebService $sesionesWeb,
        private readonly M01LimitesAccesoService $limites,
        private readonly M12BitacoraEscritor $bitacora,
    ) {}

    /**
     * @return array{correlacion: string}
     */
    public function solicitarPublica(string $email, string $ip, ?Carbon $reloj = null): array
    {
        $correlacion = (string) Str::uuid();
        $reloj ??= Carbon::now('UTC');
        $this->limites->exigirDisponible();
        $ventanaCorta = (int) config('bienestar.m01.ventana_limites_corta_seg', 900);
        $ipRes = $this->limites->intentar(
            M01LimitesAccesoService::OP_RECUPERACION_IP,
            $ip,
            (int) config('bienestar.m01.recuperacion_limite_ip_15min', 15),
            $ventanaCorta,
            $reloj,
        );
        if (! $ipRes['permitido']) {
            return ['correlacion' => $correlacion];
        }

        $normalizado = mb_strtolower(trim($email));
        if (! filter_var($normalizado, FILTER_VALIDATE_EMAIL)) {
            return ['correlacion' => $correlacion];
        }

        M01RecuperacionPendiente::query()->create([
            'email_normalizado' => $normalizado,
            'correlacion_id' => $correlacion,
            'estado' => 'PENDIENTE',
        ]);

        return ['correlacion' => $correlacion];
    }

    public function procesarPendientes(): int
    {
        $procesadas = 0;
        $pendientes = M01RecuperacionPendiente::query()
            ->where('estado', 'PENDIENTE')
            ->orderBy('id')
            ->limit(50)
            ->get();

        foreach ($pendientes as $fila) {
            if ($this->procesarUna($fila)) {
                $procesadas++;
            }
        }

        return $procesadas;
    }

    private function procesarUna(M01RecuperacionPendiente $fila): bool
    {
        return DB::transaction(function () use ($fila) {
            $fila = M01RecuperacionPendiente::query()->whereKey($fila->id)->lockForUpdate()->firstOrFail();
            if ($fila->estado !== 'PENDIENTE') {
                return false;
            }

            $user = User::query()->whereRaw('LOWER(email) = ?', [$fila->email_normalizado])->first();
            if ($user === null
                || (string) $user->m01_estado_cuenta !== 'activa'
                || $user->email_verified_at === null) {
                $fila->forceFill(['estado' => 'PROCESADA'])->save();

                return true;
            }

            $mailRes = $this->limites->intentar(
                M01LimitesAccesoService::OP_RECUPERACION_MAIL,
                $fila->email_normalizado,
                (int) config('bienestar.m01.recuperacion_limite_email_hora', 3),
                3600,
            );
            if (! $mailRes['permitido']) {
                $fila->forceFill(['estado' => 'PROCESADA'])->save();

                return true;
            }

            if ($this->enlaces->enlaceVigenteRecuperacion($user) !== null) {
                $fila->forceFill(['estado' => 'PROCESADA'])->save();

                return true;
            }

            $emision = $this->enlaces->emitir(
                $user,
                M01EnlaceAccesoService::PROPOSITO_RECUPERACION,
                revocarAnteriores: false,
            );

            $this->correo->registrarEntrega(
                $user,
                M01EnlaceAccesoService::PROPOSITO_RECUPERACION,
                '/recuperar',
                $emision['token'],
                $emision['enlace'],
            );

            $fila->forceFill(['estado' => 'PROCESADA'])->save();

            return true;
        });
    }

    public function confirmar(string $token, string $password, string $passwordConfirmation, ?Carbon $reloj = null, ?string $ip = null): void
    {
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

        $dualConfirm = strtolower((string) getenv('M01_CP12_DUAL_CONFIRM')) === '1';
        if ($dualConfirm) {
            M01ConcurrenciaBarrera::sincronizar('antes_lock_usuario');
        }

        DB::transaction(function () use ($token, $password, $passwordConfirmation, $reloj, $dualConfirm) {
            $enlace = $this->enlaces->resolverParaConsumo(
                $token,
                M01EnlaceAccesoService::PROPOSITO_RECUPERACION,
                $reloj,
            );

            if (! $dualConfirm) {
                M01ConcurrenciaBarrera::sincronizar('antes_lock_usuario');
            }

            $user = User::query()->whereKey($enlace->user_id)->lockForUpdate()->firstOrFail();

            if ((string) $user->m01_estado_cuenta !== 'activa' || $user->email_verified_at === null) {
                throw ValidationException::withMessages(['token' => ['Enlace inválido o vencido.']]);
            }

            $enlace = M01EnlaceAcceso::query()->whereKey($enlace->id)->lockForUpdate()->firstOrFail();
            if ($enlace->consumed_at !== null || $enlace->revoked_at !== null || $enlace->expires_at->lessThanOrEqualTo($reloj)) {
                throw ValidationException::withMessages(['token' => ['Enlace inválido o vencido.']]);
            }

            if ($password !== $passwordConfirmation) {
                throw ValidationException::withMessages(['password_confirmation' => ['La confirmación no coincide.']]);
            }

            M01ConcurrenciaBarrera::sincronizar('antes_commit_revocacion');

            $this->revocacion->aplicarNuevaContrasena($user, $password);
            $this->enlaces->marcarConsumido($enlace);
            $this->revocacion->invalidarEnlacesPendientes($user);
            $this->sesionesWeb->revocarReferenciasWeb($user);

            $this->bitacora->agregarDesdeM01(
                'CREDENCIAL_RESTAURADA',
                $user->id,
                ['cuenta_id' => $user->id, 'proposito' => M01EnlaceAccesoService::PROPOSITO_RECUPERACION],
                'USUARIO',
                (string) $user->id,
            );
        });
    }
}