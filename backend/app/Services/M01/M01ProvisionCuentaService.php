<?php

namespace App\Services\M01;

use App\Enums\RolUsuario;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class M01ProvisionCuentaService
{
    public function __construct(
        private readonly M01EnlaceAccesoService $enlaces,
        private readonly M01CorreoSimService $correo,
    ) {}

  /**
     * @return array{user: User, token: string}
     */
    public function crearInvitada(
        string $email,
        string $nombre,
        string $referenciaVerificacion,
        User $actor,
    ): array {
        $normalizado = mb_strtolower(trim($email));
        if (User::query()->whereRaw('LOWER(email) = ?', [$normalizado])->exists()) {
            throw ValidationException::withMessages([
                'email' => ['El correo ya está asociado a una cuenta.'],
            ]);
        }

        return DB::transaction(function () use ($normalizado, $nombre, $referenciaVerificacion, $actor) {
            $user = User::query()->create([
                'name' => $nombre,
                'email' => $normalizado,
                'password' => Hash::make(Str::random(48)),
                'rol' => RolUsuario::Socio,
                'm01_estado_cuenta' => 'invitada',
                'm01_auth_version' => 1,
                'email_verified_at' => null,
            ]);

            $emision = $this->enlaces->emitir(
                $user,
                M01EnlaceAccesoService::PROPOSITO_ACTIVACION,
                actorId: $actor->id,
                motivoCodigo: $referenciaVerificacion,
            );

            $ruta = '/activar';
            $this->correo->registrarEntrega(
                $user,
                M01EnlaceAccesoService::PROPOSITO_ACTIVACION,
                $ruta,
                $emision['token'],
                $emision['enlace'],
            );

            return ['user' => $user, 'token' => $emision['token']];
        });
    }

  /**
     * @return array{user: User, token: string}
     */
    public function reemitirInvitacion(User $cuenta, User $actor, ?int $versionControl, string $motivoCodigo): array
    {
        if ((string) $cuenta->m01_estado_cuenta !== 'invitada') {
            throw ValidationException::withMessages([
                'cuenta' => ['La cuenta no está en estado invitada.'],
            ]);
        }
        if ($versionControl !== null && $versionControl !== (int) $cuenta->m01_auth_version) {
            throw ValidationException::withMessages([
                'version_control' => ['La versión de la cuenta cambió. Actualice y reintente.'],
            ]);
        }

        $emision = $this->enlaces->emitir(
            $cuenta,
            M01EnlaceAccesoService::PROPOSITO_ACTIVACION,
            actorId: $actor->id,
            motivoCodigo: $motivoCodigo,
            revocarAnteriores: true,
        );

        $this->correo->registrarEntrega(
            $cuenta,
            M01EnlaceAccesoService::PROPOSITO_ACTIVACION,
            '/activar',
            $emision['token'],
            $emision['enlace'],
        );

        return ['user' => $cuenta, 'token' => $emision['token']];
    }
}