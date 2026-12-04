<?php

namespace App\Services\M11\Cupos;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ConsultaUsuariosSeguridadService
{
    public function buscar(string $consulta = '', int $page = 1, int $perPage = 20): LengthAwarePaginator
    {
        $perPage = min(max($perPage, 1), 100);
        $q = trim($consulta);

        $query = User::query()->orderBy('name');
        if ($q !== '') {
            $needle = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function ($builder) use ($needle) {
                $builder->where('name', 'like', $needle)
                    ->orWhere('email', 'like', $needle);
            });
        }

        return $query->paginate($perPage, ['id', 'name', 'email'], 'page', $page);
    }
}