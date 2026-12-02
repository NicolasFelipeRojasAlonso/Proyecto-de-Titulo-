<?php

namespace App\Services\M11\Politicas;

use App\Enums\AlcanceM11;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class ConsultaPoliticasAccesoService
{
    private const PERMISO_CONSULTAR = 'seguridad.politica.consultar';

    private const PERMISO_EDITAR = 'seguridad.politica.editar';

    private const PERMISO_PUBLICAR = 'seguridad.politica.publicar';

    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function listar(User $actor, ?CarbonInterface $ahoraUtc = null): array
    {
        $this->assertConsultar($actor, $ahoraUtc);

        $vigenteId = DB::table('acceso_control')->where('id', 1)->value('politica_vigente_id');

        $filas = DB::table('politicas_acceso')
            ->orderByDesc('version')
            ->get()
            ->map(fn ($p) => $this->resumenPolitica($p, (int) $vigenteId));

        return [
            'data' => $filas,
            'meta' => [
                'version_control' => (int) DB::table('acceso_control')->where('id', 1)->value('version'),
                'politica_vigente_id' => $vigenteId ? (int) $vigenteId : null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detalle(User $actor, int $politicaId, ?CarbonInterface $ahoraUtc = null): array
    {
        $politica = $this->obligarPolitica($politicaId);
        $this->assertPuedeVer($actor, $politica->estado, $ahoraUtc);

        return [
            'data' => array_merge(
                (array) $this->resumenPolitica($politica, (int) (DB::table('acceso_control')->where('id', 1)->value('politica_vigente_id') ?? 0)),
                $this->cargarMatriz((int) $politica->id),
            ),
            'meta' => ['version_control' => (int) DB::table('acceso_control')->where('id', 1)->value('version')],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function previsualizarPublicacion(User $actor, int $borradorId, ?CarbonInterface $ahoraUtc = null): array
    {
        $borrador = $this->obligarPolitica($borradorId);
        if ($borrador->estado !== 'BORRADOR') {
            abort(409, 'Solo se puede previsualizar un borrador.');
        }
        if (! $this->autorizacion->autorizar($actor, self::PERMISO_PUBLICAR, AlcanceM11::Global, [], $ahoraUtc)
            && ! $this->autorizacion->autorizar($actor, self::PERMISO_EDITAR, AlcanceM11::Global, [], $ahoraUtc)) {
            abort(403);
        }

        $vigenteId = $this->obligarPoliticaVigenteId();
        $diff = $this->diffMatrices($vigenteId, (int) $borrador->id);

        return [
            'data' => [
                'borrador_id' => (int) $borrador->id,
                'politica_vigente_id' => $vigenteId,
                'revision' => (int) $borrador->revision,
                'diferencias' => $diff,
                'delegaciones_que_dejan_aplicar' => $this->delegacionesQueDejanAplicar($vigenteId),
            ],
            'meta' => ['version_control' => (int) DB::table('acceso_control')->where('id', 1)->value('version')],
        ];
    }

    private function assertConsultar(User $actor, ?CarbonInterface $ahoraUtc): void
    {
        if (! $this->autorizacion->autorizar($actor, self::PERMISO_CONSULTAR, AlcanceM11::Global, [], $ahoraUtc)) {
            abort(403);
        }
    }

    private function assertPuedeVer(User $actor, string $estado, ?CarbonInterface $ahoraUtc): void
    {
        if ($this->autorizacion->autorizar($actor, self::PERMISO_CONSULTAR, AlcanceM11::Global, [], $ahoraUtc)) {
            return;
        }
        if ($estado === 'BORRADOR' && $this->autorizacion->autorizar($actor, self::PERMISO_EDITAR, AlcanceM11::Global, [], $ahoraUtc)) {
            return;
        }
        abort(403);
    }

    private function obligarPolitica(int $id): object
    {
        $p = DB::table('politicas_acceso')->where('id', $id)->first();
        if (! $p) {
            abort(404);
        }

        return $p;
    }

    private function obligarPoliticaVigenteId(): int
    {
        $id = DB::table('acceso_control')->where('id', 1)->value('politica_vigente_id');
        if (! $id) {
            abort(409, 'No hay política vigente.');
        }

        return (int) $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function resumenPolitica(object $p, int $vigenteId): array
    {
        return [
            'id' => (int) $p->id,
            'version' => (int) $p->version,
            'estado' => $p->estado,
            'revision' => (int) $p->revision,
            'es_vigente' => (int) $p->id === $vigenteId && $p->estado === 'VIGENTE',
            'publicado_at' => $p->publicado_at,
            'publicado_por' => $p->publicado_por ? (int) $p->publicado_por : null,
            'motivo' => $p->motivo,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function cargarMatriz(int $politicaId): array
    {
        $roles = DB::table('roles')->pluck('codigo', 'id');
        $permisos = DB::table('permisos')->pluck('codigo', 'id');

        $cupoRoles = DB::table('politica_cupo_rol')
            ->where('politica_id', $politicaId)
            ->get()
            ->map(fn ($r) => [
                'cupo' => (int) $r->numero_cupo,
                'rol_codigo' => $roles[(int) $r->rol_id] ?? '?',
            ])->values()->all();

        $rolPermisos = DB::table('rol_permiso')
            ->where('politica_id', $politicaId)
            ->get()
            ->map(fn ($r) => [
                'rol_codigo' => $roles[(int) $r->rol_id] ?? '?',
                'permiso_codigo' => $permisos[(int) $r->permiso_id] ?? '?',
                'alcance' => $r->alcance,
            ])->values()->all();

        $delegables = DB::table('politica_delegable')
            ->where('politica_id', $politicaId)
            ->get()
            ->map(fn ($r) => [
                'cupo' => (int) $r->numero_cupo,
                'permiso_codigo' => $permisos[(int) $r->permiso_id] ?? '?',
                'alcance_maximo' => $r->alcance_maximo,
            ])->values()->all();

        return [
            'politica_cupo_rol' => $cupoRoles,
            'rol_permisos' => $rolPermisos,
            'politica_delegable' => $delegables,
        ];
    }

    /**
     * @return array{agregados: list<array<string, string>>, quitados: list<array<string, string>>, cambios_alcance: list<array<string, string>>}
     */
    private function diffMatrices(int $vigenteId, int $borradorId): array
    {
        $vig = $this->firmaRolPermisos($vigenteId);
        $bor = $this->firmaRolPermisos($borradorId);

        $agregados = [];
        $quitados = [];
        $cambios = [];

        foreach ($bor as $clave => $alcance) {
            if (! isset($vig[$clave])) {
                [$rol, $perm] = explode('|', $clave, 2);
                $agregados[] = ['rol_codigo' => $rol, 'permiso_codigo' => $perm, 'alcance' => $alcance];
            } elseif ($vig[$clave] !== $alcance) {
                [$rol, $perm] = explode('|', $clave, 2);
                $cambios[] = [
                    'rol_codigo' => $rol,
                    'permiso_codigo' => $perm,
                    'alcance_anterior' => $vig[$clave],
                    'alcance_nuevo' => $alcance,
                ];
            }
        }
        foreach ($vig as $clave => $alcance) {
            if (! isset($bor[$clave])) {
                [$rol, $perm] = explode('|', $clave, 2);
                $quitados[] = ['rol_codigo' => $rol, 'permiso_codigo' => $perm, 'alcance' => $alcance];
            }
        }

        return ['agregados' => $agregados, 'quitados' => $quitados, 'cambios_alcance' => $cambios];
    }

    /**
     * @return array<string, string>
     */
    private function firmaRolPermisos(int $politicaId): array
    {
        $roles = DB::table('roles')->pluck('codigo', 'id');
        $permisos = DB::table('permisos')->pluck('codigo', 'id');
        $mapa = [];
        foreach (DB::table('rol_permiso')->where('politica_id', $politicaId)->get() as $r) {
            $clave = ($roles[(int) $r->rol_id] ?? '?').'|'.($permisos[(int) $r->permiso_id] ?? '?');
            $mapa[$clave] = $r->alcance;
        }

        return $mapa;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function delegacionesQueDejanAplicar(int $politicaVigenteId): array
    {
        $ahora = now('UTC')->toDateTimeString();
        $permisos = DB::table('permisos')->pluck('codigo', 'id');

        return DB::table('delegaciones_permiso as d')
            ->join('ocupaciones_directivas as dest', 'dest.id', '=', 'd.ocupacion_destino_id')
            ->join('users as u', 'u.id', '=', 'dest.usuario_id')
            ->where('d.politica_id', $politicaVigenteId)
            ->whereNull('d.revocado_at')
            ->where('d.desde_at', '<=', $ahora)
            ->where(function ($q) use ($ahora) {
                $q->whereNull('d.hasta_at')->orWhere('d.hasta_at', '>', $ahora);
            })
            ->select('d.id', 'd.permiso_id', 'd.alcance', 'dest.cupo_numero', 'u.name', 'u.email')
            ->get()
            ->map(fn ($d) => [
                'delegacion_id' => (int) $d->id,
                'permiso_codigo' => $permisos[(int) $d->permiso_id] ?? '?',
                'alcance' => $d->alcance,
                'cupo_destino' => (int) $d->cupo_numero,
                'destinatario' => $d->name,
                'email' => $d->email,
            ])->values()->all();
    }
}