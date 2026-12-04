<?php

namespace App\Services\M01;

use App\Models\M01EnlaceAcceso;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class M01EnlaceAccesoService
{
    public const PROPOSITO_ACTIVACION = 'ACTIVACION';

    public const PROPOSITO_RECUPERACION = 'RECUPERACION';

    public const PROPOSITO_RECUPERACION_ASISTIDA = 'REC_ASIST';

    public function emitir(
        User $user,
        string $proposito,
        ?Carbon $expira = null,
        ?int $actorId = null,
        ?string $motivoCodigo = null,
        bool $revocarAnteriores = true,
        ?string $contactoDestino = null,
        ?int $recuperacionAsistidaCasoId = null,
    ): array {
        $horas = match ($proposito) {
            self::PROPOSITO_ACTIVACION => (int) config('bienestar.m01.enlace_activacion_horas', 72),
            self::PROPOSITO_RECUPERACION, self::PROPOSITO_RECUPERACION_ASISTIDA => (int) config('bienestar.m01.enlace_recuperacion_horas', 24),
            default => (int) config('bienestar.m01.enlace_recuperacion_horas', 24),
        };

        $expira ??= now('UTC')->addHours($horas);
        $tokenPlano = Str::random(64);
        $hash = hash('sha256', $tokenPlano);

        return DB::transaction(function () use (
            $user,
            $proposito,
            $hash,
            $expira,
            $actorId,
            $motivoCodigo,
            $revocarAnteriores,
            $tokenPlano,
            $contactoDestino,
            $recuperacionAsistidaCasoId,
        ) {
            if ($revocarAnteriores) {
                M01EnlaceAcceso::query()
                    ->where('user_id', $user->id)
                    ->where('proposito', $proposito)
                    ->whereNull('consumed_at')
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now('UTC')]);
            }

            $version = (int) M01EnlaceAcceso::query()
                ->where('user_id', $user->id)
                ->where('proposito', $proposito)
                ->max('enlace_version') + 1;

            $enlace = M01EnlaceAcceso::query()->create([
                'user_id' => $user->id,
                'proposito' => $proposito,
                'token_hash' => $hash,
                'enlace_version' => $version,
                'auth_version_emision' => (int) ($user->m01_auth_version ?? 1),
                'expires_at' => $expira,
                'motivo_codigo' => $motivoCodigo,
                'actor_id' => $actorId,
                'contacto_destino' => $contactoDestino,
                'recuperacion_asistida_caso_id' => $recuperacionAsistidaCasoId,
            ]);

            return ['token' => $tokenPlano, 'enlace' => $enlace];
        });
    }

    /**
     * @return array{user: User, enlace: M01EnlaceAcceso}
     */
    public function previsualizar(string $tokenPlano, string $propositoEsperado, ?Carbon $reloj = null): array
    {
        $reloj ??= now('UTC');
        $enlace = $this->buscarPorToken($tokenPlano);
        $this->validarEnlace($enlace, $propositoEsperado, $reloj, consumir: false);

        return ['user' => $enlace->user, 'enlace' => $enlace];
    }

    public function resolverParaConsumo(string $tokenPlano, string $propositoEsperado, ?Carbon $reloj = null): M01EnlaceAcceso
    {
        $reloj ??= now('UTC');
        $enlace = $this->buscarPorToken($tokenPlano);
        $this->validarEnlace($enlace, $propositoEsperado, $reloj, consumir: false);

        return $enlace;
    }

    public function enlaceVigenteRecuperacion(User $user, ?Carbon $reloj = null): ?M01EnlaceAcceso
    {
        $reloj ??= now('UTC');

        return M01EnlaceAcceso::query()
            ->where('user_id', $user->id)
            ->where('proposito', self::PROPOSITO_RECUPERACION)
            ->whereNull('consumed_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', $reloj)
            ->orderByDesc('id')
            ->first();
    }

    private function buscarPorToken(string $tokenPlano): M01EnlaceAcceso
    {
        $hash = hash('sha256', $tokenPlano);
        $enlace = M01EnlaceAcceso::query()->where('token_hash', $hash)->with('user')->first();
        if ($enlace === null) {
            throw ValidationException::withMessages(['token' => ['Enlace inválido o vencido.']]);
        }

        return $enlace;
    }

    private function validarEnlace(
        M01EnlaceAcceso $enlace,
        string $propositoEsperado,
        Carbon $reloj,
        bool $consumir,
    ): void {
        if ($enlace->proposito !== $propositoEsperado) {
            throw ValidationException::withMessages(['token' => ['Enlace inválido o vencido.']]);
        }
        if ($enlace->consumed_at !== null) {
            throw ValidationException::withMessages(['token' => ['Enlace inválido o vencido.']]);
        }
        if ($enlace->revoked_at !== null) {
            throw ValidationException::withMessages(['token' => ['Enlace inválido o vencido.']]);
        }
        if ($enlace->expires_at->lessThanOrEqualTo($reloj)) {
            throw ValidationException::withMessages(['token' => ['Enlace inválido o vencido.']]);
        }

        if ($consumir) {
            return;
        }
    }

    public function marcarConsumido(M01EnlaceAcceso $enlace): void
    {
        $enlace->forceFill(['consumed_at' => now('UTC')])->save();
    }
}