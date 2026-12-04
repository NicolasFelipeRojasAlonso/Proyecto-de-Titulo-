<?php

namespace App\Services\M08;

use App\Models\M12BitacoraEvento;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M08ConsultaAporteMunicipalService
{
    public function __construct(
        private readonly M08AccesoM11 $acceso,
        private readonly M08GuardarAporteMunicipalService $serializador,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function listar(User $actor, int $page = 1, int $perPage = 20): array
    {
        $this->acceso->puedeConsultar($actor);
        $page = max(1, $page);
        $perPage = min(max($perPage, 1), 50);

        $query = DB::table('aportes_municipales')->orderByDesc('anio_presupuestario');
        $total = (int) $query->count();
        $filas = $query->forPage($page, $perPage)->get();

        $data = $filas->map(function ($aporte) {
            $recibido = (int) DB::table('aporte_municipal_transferencias')
                ->where('aporte_municipal_id', $aporte->id)
                ->sum('monto_clp');

            return $this->serializador->serializar($aporte, $recibido);
        })->all();

        return [
            'status' => 200,
            'body' => [
                'data' => $data,
                'meta' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'last_page' => (int) max(1, ceil($total / $perPage)),
                ],
            ],
        ];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function detalle(User $actor, int $id): array
    {
        $this->acceso->puedeConsultar($actor);
        $aporte = DB::table('aportes_municipales')->where('id', $id)->first();
        if ($aporte === null) {
            throw new HttpException(404, 'Aporte municipal no encontrado.');
        }

        $transferencias = DB::table('aporte_municipal_transferencias')
            ->where('aporte_municipal_id', $id)
            ->orderBy('id')
            ->get();
        $totalRecibido = (int) $transferencias->sum('monto_clp');

        return [
            'status' => 200,
            'body' => [
                'data' => array_merge($this->serializador->serializar($aporte, $totalRecibido), [
                    'transferencias' => $transferencias->map(fn ($t) => [
                        'id' => (int) $t->id,
                        'fecha_transferencia' => $t->fecha_transferencia,
                        'monto_clp' => (int) $t->monto_clp,
                        'referencia' => $t->referencia,
                        'cuenta_id' => (int) $t->cuenta_id,
                        'medio' => $t->medio,
                        'movimiento_financiero_id' => (int) $t->movimiento_financiero_id,
                        'documento_id' => (int) $t->documento_id,
                    ])->all(),
                ]),
            ],
        ];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function historial(User $actor, int $id): array
    {
        $this->acceso->puedeConsultar($actor);
        if (! DB::table('aportes_municipales')->where('id', $id)->exists()) {
            throw new HttpException(404, 'Aporte municipal no encontrado.');
        }

        $transferenciaIds = DB::table('aporte_municipal_transferencias')
            ->where('aporte_municipal_id', $id)
            ->pluck('id')
            ->map(fn ($x) => (string) $x)
            ->all();

        $eventos = M12BitacoraEvento::query()
            ->where('modulo', 'M08')
            ->where(function ($q) use ($id, $transferenciaIds) {
                $q->where(fn ($q2) => $q2->where('entidad_id', (string) $id)->where('tipo_entidad', 'aporte_municipal'));
                if ($transferenciaIds !== []) {
                    $q->orWhereIn('entidad_id', $transferenciaIds);
                }
            })
            ->orderBy('id')
            ->get(['accion', 'entidad_id', 'tipo_entidad', 'created_at']);

        return [
            'status' => 200,
            'body' => [
                'data' => [
                    'aporte_id' => $id,
                    'eventos' => $eventos->map(fn ($e) => [
                        'accion' => $e->accion,
                        'entidad_id' => $e->entidad_id,
                        'tipo_entidad' => $e->tipo_entidad,
                        'registrado_at' => $e->created_at,
                    ])->all(),
                ],
            ],
        ];
    }
}