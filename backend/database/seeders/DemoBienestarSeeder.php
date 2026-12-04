<?php

namespace Database\Seeders;

use App\Enums\RolUsuario;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoBienestarSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException(
                'DemoBienestarSeeder solo puede ejecutarse en entornos local o testing.',
            );
        }

        $directorio = User::query()->updateOrCreate(
            ['email' => 'directorio@peralillo.demo'],
            [
                'name' => 'Patricia Lagos',
                'password' => Hash::make('directorio123'),
                'rol' => RolUsuario::Directorio,
            ],
        );

        $socioOk = User::query()->updateOrCreate(
            ['email' => 'elena.vargas@ejemplo.cl'],
            [
                'name' => 'Elena Vargas',
                'password' => Hash::make('socio123'),
                'rol' => RolUsuario::Socio,
            ],
        );

        Socio::query()->updateOrCreate(
            ['user_id' => $socioOk->id],
            [
                'run' => '12.345.678-5',
                'fecha_ingreso' => now()->subMonths(8)->toDateString(),
                'unidad' => 'Administración Municipal',
                'prevision' => 'fonasa',
            ],
        );

        $socioCarencia = User::query()->updateOrCreate(
            ['email' => 'nuevo.socio@ejemplo.cl'],
            [
                'name' => 'Camila Prueba',
                'password' => Hash::make('socio123'),
                'rol' => RolUsuario::Socio,
            ],
        );

        Socio::query()->updateOrCreate(
            ['user_id' => $socioCarencia->id],
            [
                'run' => '21.XXX.XXX-3',
                'fecha_ingreso' => now()->subMonths(3)->toDateString(),
                'unidad' => 'Obras Municipales',
                'prevision' => 'fonasa',
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'pedro.postulante@ejemplo.cl'],
            [
                'name' => 'Pedro Lagos',
                'password' => Hash::make('socio123'),
                'rol' => RolUsuario::Socio,
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'maria.rechazo@ejemplo.cl'],
            [
                'name' => 'María Contreras',
                'password' => Hash::make('socio123'),
                'rol' => RolUsuario::Socio,
            ],
        );

        unset($directorio);
    }
}