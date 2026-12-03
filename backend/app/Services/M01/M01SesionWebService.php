<?php

namespace App\Services\M01;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

final class M01SesionWebService
{
    public const KEY_ABSOLUTE = 'm01_absolute_start';

    public const KEY_LAST_ACTIVITY = 'm01_last_activity';

    public const KEY_AUTH_VERSION = 'm01_auth_version';

    public function sesionWebHabilitada(): bool
    {
        return (bool) config('bienestar.m01.sesion_web_habilitada', false);
    }

    public function solicitaSesionWeb(Request $request): bool
    {
        if (! $this->sesionWebHabilitada()) {
            return false;
        }

        return $request->boolean('sesion_web')
            || strtolower((string) $request->header('X-Bienestar-Sesion', '')) === 'web';
    }

    public function iniciar(User $user, Request $request): void
    {
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $ahora = $this->reloj($request);
        $request->session()->put(self::KEY_ABSOLUTE, $ahora->timestamp);
        $request->session()->put(self::KEY_LAST_ACTIVITY, $ahora->timestamp);
        $request->session()->put(self::KEY_AUTH_VERSION, (int) ($user->m01_auth_version ?? 1));
    }

    public function cerrar(Request $request): void
    {
        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    public function tieneMarcasSesionM01(Request $request): bool
    {
        return $request->hasSession() && $request->session()->has(self::KEY_ABSOLUTE);
    }

    /**
     * @return array{expirada: bool, motivo: string|null}
     */
    public function evaluarVigencia(Request $request, ?User $user = null): array
    {
        $marcasM01 = $this->tieneMarcasSesionM01($request);
        $tieneVersionSesion = $request->hasSession() && $request->session()->has(self::KEY_AUTH_VERSION);
        if (! $marcasM01 && ! $tieneVersionSesion) {
            return ['expirada' => false, 'motivo' => null];
        }

        $user ??= $request->user();
        if ($user === null) {
            return ['expirada' => true, 'motivo' => 'sin_usuario'];
        }
        $user->refresh();

        $versionSesionRaw = $request->session()->get(self::KEY_AUTH_VERSION);
        if ($versionSesionRaw === null && \Illuminate\Support\Facades\Auth::guard('web')->check()) {
            return ['expirada' => true, 'motivo' => 'auth_version'];
        }
        $versionSesion = (int) ($versionSesionRaw ?? 0);
        if ($versionSesion !== (int) ($user->m01_auth_version ?? 1)) {
            return ['expirada' => true, 'motivo' => 'auth_version'];
        }

        if (! $marcasM01) {
            return ['expirada' => false, 'motivo' => null];
        }

        $ahora = $this->reloj($request);
        $inicio = (int) $request->session()->get(self::KEY_ABSOLUTE);
        $absolutoHoras = (int) config('bienestar.m01.vida_absoluta_horas', 8);
        if ($ahora->timestamp >= $inicio + ($absolutoHoras * 3600)) {
            return ['expirada' => true, 'motivo' => 'absoluta'];
        }

        $ultima = (int) $request->session()->get(self::KEY_LAST_ACTIVITY, $inicio);
        $inactividadMin = (int) config('bienestar.m01.inactividad_minutos', 30);
        if ($ahora->timestamp >= $ultima + ($inactividadMin * 60)) {
            return ['expirada' => true, 'motivo' => 'inactividad'];
        }

        return ['expirada' => false, 'motivo' => null];
    }

    public function registrarActividadSiCorresponde(Request $request): void
    {
        if (! $this->tieneMarcasSesionM01($request)) {
            return;
        }
        $ruta = $request->path();
        $sinTocar = config('bienestar.m01.rutas_sin_tocar_inactividad', []);
        foreach ($sinTocar as $patron) {
            if ($ruta === trim($patron, '/') || str_starts_with($ruta, trim($patron, '/'))) {
                return;
            }
        }
        $request->session()->put(self::KEY_LAST_ACTIVITY, $this->reloj($request)->timestamp);
    }

    public function emitirBearerPorDefecto(Request $request): bool
    {
        if ($request->has('emitir_bearer')) {
            return $request->boolean('emitir_bearer');
        }

        return (bool) config('bienestar.m01.emitir_bearer_en_transicion', true);
    }

    private function reloj(Request $request): CarbonInterface
    {
        $inyectado = $request->attributes->get('m01_reloj_prueba');
        if ($inyectado instanceof CarbonInterface) {
            return Carbon::instance($inyectado);
        }

        return now('UTC');
    }
}