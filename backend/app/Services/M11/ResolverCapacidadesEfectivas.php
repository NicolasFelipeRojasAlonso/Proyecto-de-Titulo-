<?php

namespace App\Services\M11;

use App\Enums\AlcanceM11;
use App\Enums\EstadoOcupacionDirectiva;
use App\Models\User;
use App\Services\M11\Dto\CapacidadesM11Resumen;
use App\Services\M11\Dto\PermisoEfectivo;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Resuelve permisos efectivos M11 por petición (sin cache entre requests).
 * users.rol=directorio no otorga capacidades; solo cupo habilitado + política vigente.
 */
final class ResolverCapacidadesEfectivas
{
    private const ROL_ADMIN = 'ADMIN_COMITE';

    public function __construct(
        private readonly EvaluadorAlcanceObjetoM11 $objeto,
    ) {}

    public function resolver(User $user, ?CarbonInterface $ahoraUtc = null): CapacidadesM11Resumen
    {
        $ahoraUtc ??= now('UTC');

        $control = DB::table('acceso_control')->where('id', 1)->first();
        if (! $control || $control->politica_vigente_id === null) {
            return new CapacidadesM11Resumen(null, null, null, []);
        }

        $politica = DB::table('politicas_acceso')
            ->where('id', $control->politica_vigente_id)
            ->where('estado', 'VIGENTE')
            ->first();
        if (! $politica) {
            return new CapacidadesM11Resumen(null, null, null, []);
        }

        $ocupacion = $this->ocupacionVigenteHabilitada($user->id, $ahoraUtc);
        if ($ocupacion === null) {
            return new CapacidadesM11Resumen((int) $politica->version, null, null, []);
        }

        if ($ocupacion->estado !== EstadoOcupacionDirectiva::Habilitado->value) {
            return new CapacidadesM11Resumen((int) $politica->version, (int) $ocupacion->id, (int) $ocupacion->cupo_numero, []);
        }

        $cupo = DB::table('cupos_directivos')->where('numero', $ocupacion->cupo_numero)->first();
        if (
            ! $cupo
            || (int) $cupo->ocupacion_vigente_id !== (int) $ocupacion->id
            || (int) $cupo->usuario_vigente_id !== (int) $user->id
        ) {
            return new CapacidadesM11Resumen((int) $politica->version, (int) $ocupacion->id, (int) $ocupacion->cupo_numero, []);
        }

        $rolesActivos = $this->rolesActivosEnOcupacion((int) $ocupacion->id, (int) $politica->id, (int) $ocupacion->cupo_numero);
        if ($rolesActivos->isEmpty()) {
            return new CapacidadesM11Resumen((int) $politica->version, (int) $ocupacion->id, (int) $ocupacion->cupo_numero, []);
        }

        $codigosPermiso = DB::table('permisos')->pluck('id', 'codigo');
        $permisosCatalogo = DB::table('permisos')->get()->keyBy('codigo');

        $concedidos = [];

        foreach ($this->permisosDirectos($politica, $rolesActivos) as $fila) {
            if (! isset($codigosPermiso[$fila->codigo])) {
                continue;
            }
            $catalogo = $permisosCatalogo[$fila->codigo];
            if (! $this->admiteReservado($catalogo, (int) $ocupacion->cupo_numero, $rolesActivos)) {
                continue;
            }
            if (! $this->admiteRolEnCupo($fila->rol_codigo, (int) $ocupacion->cupo_numero)) {
                continue;
            }
            $alcance = AlcanceM11::tryFromString($fila->alcance);
            if ($alcance === null) {
                continue;
            }
            $concedidos[] = new PermisoEfectivo($fila->codigo, $alcance, 'directo');
        }

        $directosPorOcupacion = $this->mapaDirectosPorOcupacion((int) $politica->id);

        foreach ($this->delegacionesVigentes((int) $politica->id, (int) $ocupacion->id, $ahoraUtc) as $delegacion) {
            $catalogo = $permisosCatalogo->get($delegacion->codigo);
            if ($catalogo === null || ! $catalogo->delegable) {
                continue;
            }
            if (! $this->ocupacionHabilitadaEnInstante((int) $delegacion->ocupacion_otorgante_id, $ahoraUtc)) {
                continue;
            }
            $alcanceDelegado = AlcanceM11::tryFromString($delegacion->alcance);
            if ($alcanceDelegado === null) {
                continue;
            }
            $directosOtorgante = $directosPorOcupacion[(int) $delegacion->ocupacion_otorgante_id] ?? [];
            if (! $this->otorganteCubreDelegacion($directosOtorgante, $delegacion->codigo, $alcanceDelegado)) {
                continue;
            }
            $concedidos[] = new PermisoEfectivo($delegacion->codigo, $alcanceDelegado, 'delegacion');
        }

        $concedidos = $this->deduplicar($concedidos);

        return new CapacidadesM11Resumen(
            (int) $politica->version,
            (int) $ocupacion->id,
            (int) $ocupacion->cupo_numero,
            $concedidos,
        );
    }

    /**
     * @param  array{socio_user_id?: int|null, titular_user_id?: int|null, existe?: bool}  $contexto
     */
    public function puede(User $user, string $codigoPermiso, array $contexto = [], ?CarbonInterface $ahoraUtc = null): bool
    {
        $resumen = $this->resolver($user, $ahoraUtc);
        $alcance = $resumen->mejorAlcance($codigoPermiso);
        if ($alcance === null) {
            return false;
        }

        $efectivo = new PermisoEfectivo($codigoPermiso, $alcance, 'evaluacion');

        return $this->objeto->autorizaObjeto($user, $efectivo, $contexto);
    }

    private function ocupacionVigenteHabilitada(int $usuarioId, CarbonInterface $ahoraUtc): ?object
    {
        $instante = $ahoraUtc->toDateTimeString();

        return DB::table('ocupaciones_directivas')
            ->where('usuario_id', $usuarioId)
            ->whereIn('estado', [
                EstadoOcupacionDirectiva::Habilitado->value,
                EstadoOcupacionDirectiva::Suspendido->value,
                EstadoOcupacionDirectiva::Reservado->value,
            ])
            ->where('desde_at', '<=', $instante)
            ->where(function ($q) use ($instante) {
                $q->whereNull('hasta_at')->orWhere('hasta_at', '>', $instante);
            })
            ->orderByDesc('desde_at')
            ->first();
    }

    private function ocupacionHabilitadaEnInstante(int $ocupacionId, CarbonInterface $ahoraUtc): bool
    {
        $instante = $ahoraUtc->toDateTimeString();
        $row = DB::table('ocupaciones_directivas')->where('id', $ocupacionId)->first();
        if (! $row || $row->estado !== EstadoOcupacionDirectiva::Habilitado->value) {
            return false;
        }
        if ($row->desde_at > $instante) {
            return false;
        }
        if ($row->hasta_at !== null && $row->hasta_at <= $instante) {
            return false;
        }

        return true;
    }

    /**
     * @return Collection<int, object>
     */
    private function rolesActivosEnOcupacion(int $ocupacionId, int $politicaId, int $cupoNumero): Collection
    {
        return DB::table('usuario_rol as ur')
            ->join('roles as r', 'r.id', '=', 'ur.rol_id')
            ->join('politica_cupo_rol as pcr', function ($join) use ($politicaId, $cupoNumero) {
                $join->on('pcr.rol_id', '=', 'r.id')
                    ->where('pcr.politica_id', '=', $politicaId)
                    ->where('pcr.numero_cupo', '=', $cupoNumero);
            })
            ->where('ur.ocupacion_id', $ocupacionId)
            ->whereNull('ur.revocado_at')
            ->where('r.activo', true)
            ->select('r.id', 'r.codigo', 'r.tipo')
            ->get();
    }

    /**
     * @param  Collection<int, object>  $rolesActivos
     * @return Collection<int, object>
     */
    private function permisosDirectos(object $politica, Collection $rolesActivos): Collection
    {
        $rolIds = $rolesActivos->pluck('id')->all();

        return DB::table('rol_permiso as rp')
            ->join('permisos as p', 'p.id', '=', 'rp.permiso_id')
            ->join('roles as r', 'r.id', '=', 'rp.rol_id')
            ->where('rp.politica_id', $politica->id)
            ->whereIn('rp.rol_id', $rolIds)
            ->select('p.codigo', 'rp.alcance', 'r.codigo as rol_codigo')
            ->get();
    }

    private function admiteReservado(object $catalogo, int $cupoNumero, Collection $rolesActivos): bool
    {
        if (! $catalogo->reservado) {
            return true;
        }
        if ($cupoNumero !== 1) {
            return false;
        }

        return $rolesActivos->contains(fn ($r) => $r->codigo === self::ROL_ADMIN);
    }

    private function admiteRolEnCupo(string $rolCodigo, int $cupoNumero): bool
    {
        if ($rolCodigo === self::ROL_ADMIN && $cupoNumero !== 1) {
            return false;
        }

        return true;
    }

    /**
     * @return array<int, list<object{codigo: string, alcance: AlcanceM11}>>
     */
    private function mapaDirectosPorOcupacion(int $politicaId): array
    {
        $mapa = [];
        $ocupaciones = DB::table('ocupaciones_directivas')
            ->where('estado', EstadoOcupacionDirectiva::Habilitado->value)
            ->get();
        foreach ($ocupaciones as $ocupacion) {
            $roles = $this->rolesActivosEnOcupacion((int) $ocupacion->id, $politicaId, (int) $ocupacion->cupo_numero);
            $politica = (object) ['id' => $politicaId];
            foreach ($this->permisosDirectos($politica, $roles) as $fila) {
                $alcance = AlcanceM11::tryFromString($fila->alcance);
                if ($alcance === null) {
                    continue;
                }
                $mapa[(int) $ocupacion->id][] = (object) ['codigo' => $fila->codigo, 'alcance' => $alcance];
            }
        }

        return $mapa;
    }

    /**
     * @return Collection<int, object>
     */
    private function delegacionesVigentes(int $politicaId, int $ocupacionDestinoId, CarbonInterface $ahoraUtc): Collection
    {
        $instante = $ahoraUtc->toDateTimeString();

        return DB::table('delegaciones_permiso as d')
            ->join('permisos as p', 'p.id', '=', 'd.permiso_id')
            ->where('d.politica_id', $politicaId)
            ->where('d.ocupacion_destino_id', $ocupacionDestinoId)
            ->whereNull('d.revocado_at')
            ->where('d.desde_at', '<=', $instante)
            ->where(function ($q) use ($instante) {
                $q->whereNull('d.hasta_at')->orWhere('d.hasta_at', '>', $instante);
            })
            ->select('d.*', 'p.codigo', 'p.delegable')
            ->get();
    }

    /**
     * @param  list<object{codigo: string, alcance: AlcanceM11}>  $directosOtorgante
     */
    private function otorganteCubreDelegacion(array $directosOtorgante, string $codigo, AlcanceM11 $alcanceDelegado): bool
    {
        foreach ($directosOtorgante as $directo) {
            if ($directo->codigo !== $codigo) {
                continue;
            }
            if ($directo->alcance->cubre($alcanceDelegado)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<PermisoEfectivo>  $permisos
     * @return list<PermisoEfectivo>
     */
    private function deduplicar(array $permisos): array
    {
        $mejores = [];
        foreach ($permisos as $permiso) {
            $clave = $permiso->codigo.'|'.$permiso->origen;
            if (! isset($mejores[$clave])) {
                $mejores[$clave] = $permiso;

                continue;
            }
            if ($permiso->alcance->peso() > $mejores[$clave]->alcance->peso()) {
                $mejores[$clave] = $permiso;
            }
        }

        return array_values($mejores);
    }
}