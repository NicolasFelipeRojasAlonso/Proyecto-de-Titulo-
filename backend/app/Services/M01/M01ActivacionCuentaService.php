<?php

namespace App\Services\M01;

use App\Models\M01EnlaceAcceso;
use App\Models\User;
use App\Services\M12\M12BitacoraEscritor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class M01ActivacionCuentaService
{
    public function __construct(
        private readonly M01EnlaceAccesoService $enlaces,
        private readonly M01RevocacionCredencialService $revocacion,
        private readonly M01LimitesAccesoService $limites,
        private readonly M12BitacoraEscritor $bitacora,
    ) {}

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
                M01EnlaceAccesoService::PROPOSITO_ACTIVACION,
                $reloj,
            );

            $user = User::query()->whereKey($enlace->user_id)->lockForUpdate()->firstOrFail();

            if ((string) $user->m01_estado_cuenta !== 'invitada') {
                throw ValidationException::withMessages(['token' => ['Enlace inválido o vencido.']]);
            }

            $enlace = M01EnlaceAcceso::query()->whereKey($enlace->id)->lockForUpdate()->firstOrFail();
            if ($enlace->consumed_at !== null || $enlace->revoked_at !== null || $enlace->expires_at->lessThanOrEqualTo($reloj)) {
                throw ValidationException::withMessages(['token' => ['Enlace inválido o vencido.']]);
            }

            if ($password !== $passwordConfirmation) {
                throw ValidationException::withMessages(['password_confirmation' => ['La confirmación no coincide.']]);
            }

            $this->revocacion->aplicarNuevaContrasena($user, $password);
            $user->forceFill([
                'm01_estado_cuenta' => 'activa',
                'email_verified_at' => now('UTC'),
            ])->save();

            $this->enlaces->marcarConsumido($enlace);
            $this->revocacion->invalidarEnlacesPendientes($user);

            $this->bitacora->agregarDesdeM01(
                'CUENTA_ACTIVADA',
                $user->id,
                ['cuenta_id' => $user->id, 'proposito' => M01EnlaceAccesoService::PROPOSITO_ACTIVACION],
                'USUARIO',
                (string) $user->id,
            );
        });
    }
}