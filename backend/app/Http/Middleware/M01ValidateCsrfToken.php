<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

/**
 * CP07 M01: en local/testing se puede exigir CSRF en mutaciones web stateful.
 */
class M01ValidateCsrfToken extends ValidateCsrfToken
{
    protected $except = [
        'api/auth/activaciones/*',
        'api/auth/recuperaciones',
        'api/auth/recuperaciones/*',
        'api/auth/recuperacion-asistida/*',
    ];

    protected function runningUnitTests(): bool
    {
        if (config('bienestar.m01.validar_csrf_en_testing', false)) {
            return false;
        }

        return parent::runningUnitTests();
    }
}