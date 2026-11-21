<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRolDirectorio
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->esDirectorio()) {
            return response()->json(['message' => 'Acceso restringido al directorio.'], 403);
        }

        return $next($request);
    }
}