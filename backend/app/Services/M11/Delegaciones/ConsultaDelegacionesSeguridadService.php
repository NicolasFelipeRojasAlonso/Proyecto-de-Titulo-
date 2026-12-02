<?php

namespace App\Services\M11\Delegaciones;

use App\Enums\AlcanceM11;
use App\Enums\EstadoOcupacionDirectiva;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M11\ResolverCapacidadesEfectivas;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class ConsultaDelegacionesSeguridadService
{
    private const PERMISO_CONSULTAR = 'seguridad.delegacion.consultar';

    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
        private readonly ResolverCapacidadesEfectivas $capacidades,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>, links: array<string, mixed>}
     */
    public function listar(
        User $actor,
        ?int $ocupacionId,
        string $vigencia,
        int $page,
        int $perPage,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $ahoraUtc ??= now('UTC');
        $this->assertConsultar($actor, $ahoraUtc);

        $perPage = min(max($perPage, 1), 100);
        $page = max($page, 1);
        $instante = $ahoraUtc->toDateTimeString();

        $politicaId = (int) DB::table('acceso_control')->where('id', 1)->value('politica_vigente_id');
        $query = DB::table('delegaciones_permiso as d')
            ->join('permisos as p', 'p.id', '=', 'd.permiso_id')
            ->join('ocupaciones_directivas as od', 'od.id', '=', 'd.ocupacion_destino_id')
            ->join('ocupaciones_directivas as oo', 'oo.id', '=', 'd.ocupacion_otorgante_id')
            ->join('users as ud', 'ud.id', '=', 'od.usuario_id')
            ->join('users as uo', 'uo.id', '=', 'oo.usuario_id')
            ->where('d.politica_id', $politicaId)
            ->select([
                'd.*',
                'p.codigo as permiso_codigo',
                'od.cupo_numero as cupo_destino',
                'od.usuario_id as usuario_destino_id',
                'ud.name as destino_nombre',
                'ud.email as destino_email',
                'oo.cupo_numero as cupo_otorgante',
                'oo.usuario_id as usuario_otorgante_id',
                'uo.name as otorgante_nombre',
            ]);

        if ($ocupacionId !== null) {
            $query->where(function ($q) use ($ocupacionId) {
                $q->where('d.ocupacion_destino_id', $ocupacionId)
                    ->orWhere('d.ocupacion_otorgante_id', $ocupacionId);
            });
        }

        match ($vigencia) {
            'vigente' => $query->whereNull('d.revocado_at')
                ->where('d.desde_at', '<=', $instante)
                ->where(function ($q) use ($instante) {
                    $q->whereNull('d.hasta_at')->orWhere('d.hasta_at', '>', $instante);
                }),
            'vencida' => $query->whereNull('d.revocado_at')
                ->whereNotNull('d.hasta_at')
                ->where('d.hasta_at', '<=', $instante),
            'revocado' => $query->whereNotNull('d.revocado_at'),
            default => null,
        };

        $total = (clone $query)->count();
        $filas = $query->orderByDesc('d.id')->forPage($page, $perPage)->get();

        $alcanceConsulta = $this->capacidades->resolver($actor, $ahoraUtc)->mejorAlcance(self::PERMISO_CONSULTAR);
        $ocupacionActor = $this->ocupacionHabilitadaActor($actor->id, $ahoraUtc);

        $data = [];
        foreach ($filas as $fila) {
            if (! $this->filaVisible($fila, $actor, $ocupacionActor, $alcanceConsulta)) {
                continue;
            }
            $data[] = $this->serializarFila($fila, $instante);
        }

        $version = (int) DB::table('acceso_control')->where('id', 1)->value('version');
        $lastPage = max((int) ceil($total / $perPage), 1);

        return [
            'data' => $data,
            'meta' => [
                'version_control' => $version,
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
                'evaluado_at_utc' => $instante,
            ],
            'links' => [
                'first' => null,
                'last' => null,
                'prev' => $page > 1 ? $page - 1 : null,
                'next' => $page < $lastPage ? $page + 1 : null,
            ],
        ];
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function elegibles(User $actor, int $ocupacionDestinoId, ?CarbonInterface $ahoraUtc = null): array
    {
        $ahoraUtc ??= now('UTC');
        if (! $this->autorizacion->autorizar($actor, 'seguridad.delegacion.otorgar', AlcanceM11::Global, [], $ahoraUtc)
            && ! $this->autorizacion->autorizar($actor, 'seguridad.delegacion.otorgar', AlcanceM11::Comite, [], $ahoraUtc)) {
            abort(403);
        }

        $politicaId = (int) DB::table('acceso_control')->where('id', 1)->value('politica_vigente_id');
        $destino = DB::table('ocupaciones_directivas')->where('id', $ocupacionDestinoId)->first();
        if ($destino === null
            || $destino->estado !== EstadoOcupacionDirectiva::Habilitado->value
            || (int) $destino->cupo_numero < 2
            || (int) $destino->cupo_numero > 7) {
            throw new \App\Exceptions\M11ConflictoException('ESTADO_INVALIDO', 'La ocupación destino no es delegable.');
        }

        $reglas = DB::table('politica_delegable as pd')
            ->join('permisos as p', 'p.id', '=', 'pd.permiso_id')
            ->where('pd.politica_id', $politicaId)
            ->where('pd.numero_cupo', $destino->cupo_numero)
            ->where('p.delegable', true)
            ->where('p.reservado', false)
            ->select('p.codigo', 'pd.alcance_maximo', 'p.alcances_admisibles')
            ->get();

        $directos = collect($this->capacidades->resolver($actor, $ahoraUtc)->permisos)
            ->filter(fn ($p) => $p->origen === 'directo')
            ->keyBy(fn ($p) => $p->codigo);

        $opciones = [];
        foreach ($reglas as $regla) {
            $directo = $directos->get($regla->codigo);
            if ($directo === null) {
                continue;
            }
            $max = AlcanceM11::tryFromString($regla->alcance_maximo);
            if ($max === null || ! $directo->alcance->cubre($max)) {
                continue;
            }
            $admisibles = json_decode((string) $regla->alcances_admisibles, true) ?: [];
            $alcances = [];
            foreach ($admisibles as $cod) {
                $alc = AlcanceM11::tryFromString((string) $cod);
                if ($alc !== null && $max->cubre($alc) && $directo->alcance->cubre($alc)) {
                    $alcances[] = $alc->value;
                }
            }
            if ($alcances !== []) {
                $opciones[] = [
                    'permiso_codigo' => $regla->codigo,
                    'alcances' => $alcances,
                    'alcance_maximo' => $max->value,
                ];
            }
        }

        return [
            'data' => $opciones,
            'meta' => [
                'ocupacion_destino_id' => $ocupacionDestinoId,
                'cupo_destino' => (int) $destino->cupo_numero,
            ],
        ];
    }

    private function assertConsultar(User $actor, ?CarbonInterface $ahoraUtc): void
    {
        if (! $this->autorizacion->autorizar($actor, self::PERMISO_CONSULTAR, AlcanceM11::Global, [], $ahoraUtc)
            && ! $this->autorizacion->autorizar($actor, self::PERMISO_CONSULTAR, AlcanceM11::Comite, [], $ahoraUtc)
            && ! $this->autorizacion->autorizar($actor, self::PERMISO_CONSULTAR, AlcanceM11::Asignado, [], $ahoraUtc)) {
            abort(403);
        }
    }

    private function ocupacionHabilitadaActor(int $userId, CarbonInterface $ahoraUtc): ?object
    {
        $instante = $ahoraUtc->toDateTimeString();

        return DB::table('ocupaciones_directivas')
            ->where('usuario_id', $userId)
            ->where('estado', EstadoOcupacionDirectiva::Habilitado->value)
            ->where('desde_at', '<=', $instante)
            ->where(function ($q) use ($instante) {
                $q->whereNull('hasta_at')->orWhere('hasta_at', '>', $instante);
            })
            ->orderByDesc('desde_at')
            ->first();
    }

    private function filaVisible(object $fila, User $actor, ?object $ocupacionActor, ?AlcanceM11 $alcanceConsulta): bool
    {
        if ($alcanceConsulta === AlcanceM11::Global) {
            return true;
        }
        if ($ocupacionActor !== null && (
            (int) $fila->ocupacion_destino_id === (int) $ocupacionActor->id
            || (int) $fila->ocupacion_otorgante_id === (int) $ocupacionActor->id
        )) {
            return true;
        }
        if ($alcanceConsulta === AlcanceM11::Comite) {
            $alc = AlcanceM11::tryFromString($fila->alcance);

            return $alc === AlcanceM11::Comite || $alc === AlcanceM11::Global;
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializarFila(object $fila, string $instante): array
    {
        $estado = 'VIGENTE';
        if ($fila->revocado_at !== null) {
            $estado = 'REVOCADO';
        } elseif ($fila->hasta_at !== null && $fila->hasta_at <= $instante) {
            $estado = 'VENCIDA';
        } elseif ($fila->desde_at > $instante) {
            $estado = 'FUTURA';
        }

        return [
            'id' => (int) $fila->id,
            'permiso_codigo' => $fila->permiso_codigo,
            'alcance' => $fila->alcance,
            'estado_vigencia' => $estado,
            'desde_at' => $fila->desde_at,
            'hasta_at' => $fila->hasta_at,
            'motivo' => $fila->motivo,
            'evidencia_id' => $fila->evidencia_id,
            'revocado_at' => $fila->revocado_at,
            'destinatario' => [
                'ocupacion_id' => (int) $fila->ocupacion_destino_id,
                'usuario_id' => (int) $fila->usuario_destino_id,
                'nombre' => $fila->destino_nombre,
                'email' => $fila->destino_email,
                'cupo' => (int) $fila->cupo_destino,
            ],
            'otorgante' => [
                'ocupacion_id' => (int) $fila->ocupacion_otorgante_id,
                'usuario_id' => (int) $fila->usuario_otorgante_id,
                'nombre' => $fila->otorgante_nombre,
                'cupo' => (int) $fila->cupo_otorgante,
            ],
        ];
    }
}