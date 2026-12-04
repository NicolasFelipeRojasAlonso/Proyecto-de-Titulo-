<?php

namespace App\Services\M15;

use App\Enums\AlcanceM11;
use App\Models\M15Notificacion;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M15DirectorioNotificacionesService
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
        private readonly M15DestinoDirectorioResolver $destinos,
    ) {}

    private function assertAcceso(User $user): void
    {
        if (! $this->autorizacion->autorizar($user, 'notificaciones.aviso.consultar', AlcanceM11::Comite)
            && ! $this->autorizacion->autorizar($user, 'notificaciones.aviso.consultar', AlcanceM11::Global)) {
            throw new HttpException(403);
        }
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function listar(User $user, int $page, int $perPage): array
    {
        $this->assertAcceso($user);
        $perPage = min(max($perPage, 1), 100);
        $q = M15Notificacion::query()
            ->where('destinatario_id', $user->id)
            ->where('contexto', 'directorio')
            ->whereNull('suprimida_at')
            ->orderByDesc('creada_at');
        $paginator = $q->paginate($perPage, ['*'], 'page', $page);
        $data = [];
        foreach ($paginator->items() as /** @var M15Notificacion $n */ $n) {
            if (! $this->visible($user, $n)) {
                continue;
            }
            $data[] = $this->proyectar($user, $n);
        }

        return [
            'status' => 200,
            'body' => [
                'data' => $data,
                'meta' => [
                    'sin_leer' => $this->contarSinLeer($user),
                    'per_page' => $perPage,
                    'current_page' => $paginator->currentPage(),
                    'total' => count($data),
                ],
            ],
        ];
    }

    public function contarSinLeer(User $user): int
    {
        $this->assertAcceso($user);
        $n = 0;
        foreach (M15Notificacion::query()
            ->where('destinatario_id', $user->id)
            ->where('contexto', 'directorio')
            ->whereNull('suprimida_at')
            ->whereNull('leida_at')
            ->cursor() as $item) {
            if ($this->visible($user, $item)) {
                $n++;
            }
        }

        return $n;
    }

    private function visible(User $user, M15Notificacion $n): bool
    {
        if ((int) $n->destinatario_id !== (int) $user->id) {
            return false;
        }
        $dest = $this->destinos->resolver($user, $n->destino_ruta, $n->destino_ref);

        return $dest['disponible'];
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectar(User $user, M15Notificacion $n): array
    {
        $dest = $this->destinos->resolver($user, $n->destino_ruta, $n->destino_ref);

        return [
            'id' => $n->public_id,
            'titulo' => $n->titulo,
            'codigo_evento' => $n->codigo_evento,
            'creada_at' => $n->creada_at?->toIso8601String(),
            'leida_at' => $n->leida_at?->toIso8601String(),
            'destino' => $dest,
        ];
    }
}