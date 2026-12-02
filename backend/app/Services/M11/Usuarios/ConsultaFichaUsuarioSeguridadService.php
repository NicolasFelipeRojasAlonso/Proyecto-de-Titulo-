<?php

namespace App\Services\M11\Usuarios;

use App\Enums\AlcanceM11;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M11\ResolverCapacidadesEfectivas;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class ConsultaFichaUsuarioSeguridadService
{
    private const PERMISO_FICHA = 'seguridad.usuario.consultar';

    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
        private readonly ResolverCapacidadesEfectivas $resolver,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function validarAccesoFicha(User $actor, int $usuarioId, ?CarbonInterface $ahoraUtc = null): void
    {
        $this->assertAlcanceSobreUsuario($actor, $usuarioId, self::PERMISO_FICHA, $ahoraUtc);
    }

    /**
     * @return array<string, mixed>
     */
    public function ficha(User $actor, int $usuarioId, ?CarbonInterface $ahoraUtc = null): array
    {
        $this->validarAccesoFicha($actor, $usuarioId, $ahoraUtc);

        $usuario = User::query()->find($usuarioId);
        if (! $usuario) {
            abort(404);
        }

        $ahoraUtc ??= now('UTC');
        $instante = $ahoraUtc->toDateTimeString();
        $ocupacion = DB::table('ocupaciones_directivas')
            ->where('usuario_id', $usuarioId)
            ->where('desde_at', '<=', $instante)
            ->where(function ($q) use ($instante) {
                $q->whereNull('hasta_at')->orWhere('hasta_at', '>', $instante);
            })
            ->orderByDesc('desde_at')
            ->first();

        $roles = [];
        if ($ocupacion) {
            $roles = DB::table('usuario_rol as ur')
                ->join('roles as r', 'r.id', '=', 'ur.rol_id')
                ->where('ur.ocupacion_id', $ocupacion->id)
                ->whereNull('ur.revocado_at')
                ->pluck('r.codigo')
                ->all();
        }

        $capacidades = $this->resolver->resolver($usuario, $ahoraUtc);

        return [
            'data' => [
                'usuario' => [
                    'id' => $usuario->id,
                    'nombre' => $usuario->name,
                    'email' => $usuario->email,
                ],
                'ocupacion' => $ocupacion ? [
                    'id' => (int) $ocupacion->id,
                    'cupo' => (int) $ocupacion->cupo_numero,
                    'estado' => $ocupacion->estado,
                    'desde_at' => $ocupacion->desde_at,
                    'hasta_at' => $ocupacion->hasta_at,
                    'roles' => $roles,
                ] : null,
                'capacidades_efectivas' => array_map(
                    fn ($p) => ['codigo' => $p->codigo, 'alcance' => $p->alcance->value, 'origen' => $p->origen],
                    $capacidades->permisos,
                ),
                'politica_version' => $capacidades->politica_version,
            ],
            'meta' => ['version_control' => (int) DB::table('acceso_control')->where('id', 1)->value('version')],
        ];
    }

    private function assertAlcanceSobreUsuario(
        User $actor,
        int $usuarioObjetivoId,
        string $permiso,
        ?CarbonInterface $ahoraUtc,
    ): void {
        if ($actor->id === $usuarioObjetivoId) {
            if ($this->autorizacion->autorizar($actor, $permiso, AlcanceM11::Global, [], $ahoraUtc)
                || $this->autorizacion->autorizar($actor, $permiso, AlcanceM11::Comite, [], $ahoraUtc)) {
                return;
            }
        }

        if ($this->autorizacion->autorizar($actor, $permiso, AlcanceM11::Global, [], $ahoraUtc)) {
            return;
        }

        if ($this->autorizacion->autorizar($actor, $permiso, AlcanceM11::Comite, [], $ahoraUtc)) {
            $perteneceComite = DB::table('ocupaciones_directivas')
                ->where('usuario_id', $usuarioObjetivoId)
                ->whereIn('estado', ['HABILITADO', 'SUSPENDIDO', 'RESERVADO'])
                ->exists();
            if ($perteneceComite) {
                return;
            }
        }

        abort(403);
    }
}