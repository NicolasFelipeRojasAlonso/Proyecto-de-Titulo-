<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Exceptions\M01LimitadorIndisponibleException;
use App\Services\M01\M01CambioContrasenaService;
use App\Services\M01\M01CredencialesService;
use App\Services\M01\M01LimitesAccesoService;
use App\Services\M01\M01SesionWebService;
use Illuminate\Support\Carbon;
use App\Services\M11\ResolverCapacidadesEfectivas;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly M01CredencialesService $credenciales,
        private readonly M01SesionWebService $sesionWeb,
        private readonly M01LimitesAccesoService $limites,
    ) {}

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'sesion_web' => ['sometimes', 'boolean'],
            'emitir_bearer' => ['sometimes', 'boolean'],
        ]);

        $reloj = $this->relojPrueba($request);
        $ip = $request->ip() ?? '0.0.0.0';
        $ventana = (int) config('bienestar.m01.ventana_limites_corta_seg', 900);

        try {
            $this->limites->exigirDisponible();
            $this->assertLoginNoBloqueado($data['email'], $ip, $reloj);
            $user = $this->credenciales->autenticar($data['email'], $data['password']);
        } catch (ValidationException $e) {
            if ($this->esFalloCredencial($e)) {
                $this->registrarLoginFallido($data['email'], $ip, $reloj);
            }

            throw $e;
        } catch (M01LimitadorIndisponibleException $e) {
            throw $e;
        }

        if ($this->sesionWeb->solicitaSesionWeb($request)) {
            $this->sesionWeb->iniciar($user, $request);
        }

        $token = null;
        if ($this->sesionWeb->emitirBearerPorDefecto($request)) {
            $nombre = $this->esClienteLegado($request) ? 'legacy' : 'spa';
            $token = $user->createToken($nombre)->plainTextToken;
        }

        return response()->json([
            'token' => $token,
            'sesion_web' => $this->sesionWeb->tieneMarcasSesionM01($request),
            'user' => [
                'id' => $user->id,
                'nombre' => $user->name,
                'email' => $user->email,
                'rol' => $user->rol->value,
                'cargo' => $user->esDirectorio() ? 'Secretaría del Directorio' : 'Socio',
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        if ($user !== null) {
            $user->tokens()->delete();
        }
        if ($this->sesionWeb->tieneMarcasSesionM01($request) || $request->hasSession()) {
            $this->sesionWeb->cerrar($request);
        } elseif ($request->user()?->currentAccessToken() !== null) {
            $request->user()->currentAccessToken()->delete();
        }

        return response()->noContent();
    }

    public function me(Request $request, ResolverCapacidadesEfectivas $capacidades)
    {
        $vigencia = $this->sesionWeb->evaluarVigencia($request);
        if ($vigencia['expirada']) {
            $this->sesionWeb->cerrar($request);
            $request->user()?->tokens()->delete();

            return response()->json([
                'message' => 'Sesión expirada.',
                'code' => 'M01_SESION_EXPIRADA',
                'motivo' => $vigencia['motivo'],
            ], 401);
        }

        $user = $request->user()->loadMissing('socio');
        $socio = $user->socio;

        return response()->json([
            'id' => $user->id,
            'nombre' => $user->name,
            'email' => $user->email,
            'rol' => $user->rol->value,
            'cargo' => $user->esDirectorio() ? 'Secretaría del Directorio' : 'Socio',
            'tiene_socio' => (bool) $socio,
            'fecha_ingreso' => $socio?->fecha_ingreso?->format('Y-m-d'),
            'fecha_habilitacion_beneficios' => $socio?->fecha_habilitacion_beneficios?->format('Y-m-d'),
            'capacidades_m11' => $capacidades->resolver($user)->toArray(),
        ]);
    }

    public function cambiarContrasena(Request $request, M01CambioContrasenaService $cambio)
    {
        $this->limites->exigirDisponible();

        $data = $request->validate([
            'password_actual' => ['required', 'string'],
            'password_nueva' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();
        if ($user === null) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }

        $cambio->cambiarSesionValida(
            $user,
            $request,
            $data['password_actual'],
            $data['password_nueva'],
        );

        return response()->noContent();
    }

    private function assertLoginNoBloqueado(string $email, string $ip, ?Carbon $reloj): void
    {
        $ventana = (int) config('bienestar.m01.ventana_limites_corta_seg', 900);
        $par = $this->limites->estado(
            M01LimitesAccesoService::OP_LOGIN_PAR,
            mb_strtolower($email).'|'.$ip,
            (int) config('bienestar.m01.login_limite_par_15min', 5),
            $ventana,
            $reloj,
        );
        $porIp = $this->limites->estado(
            M01LimitesAccesoService::OP_LOGIN_IP,
            $ip,
            (int) config('bienestar.m01.login_limite_ip_15min', 30),
            $ventana,
            $reloj,
        );
        if ($par['bloqueado'] || $porIp['bloqueado']) {
            throw ValidationException::withMessages([
                'email' => ['Demasiados intentos. Intente nuevamente más tarde.'],
            ]);
        }
    }

    private function esFalloCredencial(ValidationException $e): bool
    {
        $mensajes = $e->errors()['email'] ?? [];

        return ($mensajes[0] ?? '') === M01CredencialesService::MENSAJE_PUBLICO;
    }

    private function registrarLoginFallido(string $email, string $ip, ?Carbon $reloj): void
    {
        try {
            $ventana = (int) config('bienestar.m01.ventana_limites_corta_seg', 900);
            $this->limites->intentar(
                M01LimitesAccesoService::OP_LOGIN_PAR,
                mb_strtolower($email).'|'.$ip,
                (int) config('bienestar.m01.login_limite_par_15min', 5),
                $ventana,
                $reloj,
            );
            $this->limites->intentar(
                M01LimitesAccesoService::OP_LOGIN_IP,
                $ip,
                (int) config('bienestar.m01.login_limite_ip_15min', 30),
                $ventana,
                $reloj,
            );
        } catch (M01LimitadorIndisponibleException) {
            // Sin registro si el almacén falló tras el intento de autenticación.
        }
    }

    private function esClienteLegado(Request $request): bool
    {
        if (! config('bienestar.m01.cliente_legado_habilitado', true)) {
            return false;
        }

        return strtolower((string) $request->header('X-M01-Cliente', '')) === 'legacy';
    }

    private function relojPrueba(Request $request): ?Carbon
    {
        $hdr = $request->header('X-M01-Reloj-Prueba');
        if ($hdr === null || $hdr === '') {
            return null;
        }

        return Carbon::parse($hdr, 'UTC');
    }
}