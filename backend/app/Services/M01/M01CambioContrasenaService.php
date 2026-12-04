<?php

namespace App\Services\M01;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class M01CambioContrasenaService
{
    public function __construct(
        private readonly M01SesionWebService $sesionWeb,
        private readonly M01RevocacionCredencialService $revocacion,
        private readonly M01InvalidarSesionesWebService $sesionesWeb,
    ) {}

    public function cambiarSesionValida(User $user, Request $request, string $actual, string $nueva): void
    {
        if (! Hash::check($actual, $user->password)) {
            throw ValidationException::withMessages([
                'password_actual' => ['Contraseña actual incorrecta.'],
            ]);
        }

        DB::transaction(function () use ($user, $nueva): void {
            $this->revocacion->aplicarNuevaContrasena($user, $nueva);
            $this->revocacion->invalidarEnlacesPendientes($user);
            $this->sesionesWeb->revocarReferenciasWeb($user);
        });
    }
}