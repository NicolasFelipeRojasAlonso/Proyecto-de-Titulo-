<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SocioDirectorioResource;
use App\Models\Socio;
use Illuminate\Http\Request;

class DirectorioSocioController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Socio::class);

        $q = trim((string) $request->query('q', ''));

        $socios = Socio::query()
            ->with('user')
            ->withCount('cargasFamiliares')
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('run', 'like', $like)
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like));
                });
            })
            ->orderByDesc('fecha_ingreso')
            ->get();

        return SocioDirectorioResource::collection($socios);
    }

    public function show(int $id)
    {
        $socio = Socio::query()
            ->with(['user', 'cargasFamiliares'])
            ->withCount('cargasFamiliares')
            ->findOrFail($id);

        $this->authorize('view', $socio);

        return (new SocioDirectorioResource($socio))->additional(['meta' => []]);
    }
}