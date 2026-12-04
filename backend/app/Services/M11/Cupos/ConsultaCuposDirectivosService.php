<?php

namespace App\Services\M11\Cupos;

use App\Enums\EstadoOcupacionDirectiva;
use App\Models\User;
use App\Services\M11\ResolverCapacidadesEfectivas;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class ConsultaCuposDirectivosService
{
    public function __construct(
        private readonly ResolverCapacidadesEfectivas $capacidades,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listar(User $actor, ?CarbonInterface $ahoraUtc = null): array
    {
        $ahoraUtc ??= now('UTC');
        $instante = $ahoraUtc->toDateTimeString();

        $control = DB::table('acceso_control')->where('id', 1)->first();
        $versionControl = (int) ($control->version ?? 0);

        $contadores = [
            'vacantes' => 0,
            'reservados' => 0,
            'habilitados' => 0,
            'suspendidos' => 0,
            'cerrados_visibles' => 0,
        ];

        $politicaId = $control?->politica_vigente_id;

        $filas = [];
        $cupos = DB::table('cupos_directivos')->orderBy('numero')->get();

        foreach ($cupos as $cupo) {
            $ocupacion = null;
            if ($cupo->ocupacion_vigente_id) {
                $ocupacion = DB::table('ocupaciones_directivas')->where('id', $cupo->ocupacion_vigente_id)->first();
            }

            $estadoVisible = 'VACANTE';
            $vigenteEnTiempo = false;
            if ($ocupacion) {
                $vigenteEnTiempo = $ocupacion->desde_at <= $instante
                    && ($ocupacion->hasta_at === null || $ocupacion->hasta_at > $instante);
                if ($vigenteEnTiempo) {
                    $estadoVisible = $ocupacion->estado;
                    match ($ocupacion->estado) {
                        EstadoOcupacionDirectiva::Reservado->value => $contadores['reservados']++,
                        EstadoOcupacionDirectiva::Habilitado->value => $contadores['habilitados']++,
                        EstadoOcupacionDirectiva::Suspendido->value => $contadores['suspendidos']++,
                        default => null,
                    };
                } else {
                    $estadoVisible = 'EXPIRADO';
                    $contadores['cerrados_visibles']++;
                }
            } else {
                $contadores['vacantes']++;
            }

            $usuario = $cupo->usuario_vigente_id
                ? User::query()->find($cupo->usuario_vigente_id)
                : null;

            $permisosEfectivos = [];
            if ($usuario && $ocupacion && $vigenteEnTiempo && $ocupacion->estado === EstadoOcupacionDirectiva::Habilitado->value) {
                $permisosEfectivos = $this->capacidades->resolver($usuario, $ahoraUtc)->toArray()['permisos'];
            }

            $rolesActivos = [];
            if ($ocupacion && $vigenteEnTiempo) {
                $rolesActivos = DB::table('usuario_rol as ur')
                    ->join('roles as r', 'r.id', '=', 'ur.rol_id')
                    ->where('ur.ocupacion_id', $ocupacion->id)
                    ->whereNull('ur.revocado_at')
                    ->pluck('r.codigo')
                    ->all();
            }

            $rolesAdmitidos = [];
            if ($politicaId) {
                $rolesAdmitidos = DB::table('politica_cupo_rol as pcr')
                    ->join('roles as r', 'r.id', '=', 'pcr.rol_id')
                    ->where('pcr.politica_id', $politicaId)
                    ->where('pcr.numero_cupo', $cupo->numero)
                    ->where('r.activo', true)
                    ->orderBy('r.codigo')
                    ->pluck('r.codigo')
                    ->all();
            }

            $filas[] = [
                'cupo' => (int) $cupo->numero,
                'reservado_admin' => (int) $cupo->numero === 1,
                'estado_visible' => $estadoVisible,
                'ocupacion_id' => $ocupacion ? (int) $ocupacion->id : null,
                'usuario_id' => $cupo->usuario_vigente_id ? (int) $cupo->usuario_vigente_id : null,
                'usuario_nombre' => $usuario?->name,
                'usuario_email' => $usuario?->email,
                'roles_activos' => $rolesActivos,
                'roles_admitidos' => $rolesAdmitidos,
                'desde_at' => $ocupacion?->desde_at,
                'hasta_at' => $ocupacion?->hasta_at,
                'permisos_efectivos' => $permisosEfectivos,
            ];
        }

        return [
            'data' => $filas,
            'meta' => [
                'version_control' => $versionControl,
                'contadores' => $contadores,
                'evaluado_at_utc' => $instante,
                'politica_vigente' => (bool) $politicaId,
            ],
        ];
    }
}