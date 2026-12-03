<?php

namespace Tests\Feature\Support;

use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

trait M01SesionWebTestkit
{
    protected function headersStatefulWeb(): array
    {
        return [
            'Origin' => 'http://localhost',
            'Referer' => 'http://localhost',
            'X-Bienestar-Sesion' => 'web',
        ];
    }

    protected function obtenerCsrf(TestCase $test): string
    {
        $test->withCredentials()->withHeaders($this->headersStatefulWeb());
        $test->get('/sanctum/csrf-cookie')->assertNoContent();

        return (string) $test->app['session.store']->token();
    }

    protected function loginWeb(
        TestCase $test,
        string $email,
        string $password,
        bool $emitirBearer = true,
    ): TestResponse {
        $csrf = $this->obtenerCsrf($test);

        $headers = array_merge($this->headersStatefulWeb(), ['X-CSRF-TOKEN' => $csrf]);
        $def = $test->defaultHeaders ?? [];
        if (! empty($def['X-M01-Reloj-Prueba'][0] ?? $def['X-M01-Reloj-Prueba'] ?? null)) {
            $headers['X-M01-Reloj-Prueba'] = is_array($def['X-M01-Reloj-Prueba'])
                ? $def['X-M01-Reloj-Prueba'][0]
                : $def['X-M01-Reloj-Prueba'];
        }

        return $test->withCredentials()
            ->withHeaders($headers)
            ->postJson('/api/auth/login', [
                'email' => $email,
                'password' => $password,
                'sesion_web' => true,
                'emitir_bearer' => $emitirBearer,
            ]);
    }

    protected function conRelojPrueba(TestCase $test, string $isoUtc): void
    {
        Carbon::setTestNow(Carbon::parse($isoUtc, 'UTC'));
        $test->withHeader('X-M01-Reloj-Prueba', $isoUtc);
    }

    protected function reiniciarClienteSesionWeb(TestCase $test): void
    {
        $test->flushSession();
        $ref = new \ReflectionClass($test);
        foreach (['defaultCookies', 'unencryptedCookies'] as $propName) {
            if (! $ref->hasProperty($propName)) {
                continue;
            }
            $prop = $ref->getProperty($propName);
            $prop->setAccessible(true);
            $prop->setValue($test, []);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    protected function getJsonSoloBearer(TestCase $test, string $uri, string $bearer, array $headers = []): TestResponse
    {
        $ref = new \ReflectionClass($test);
        $prop = $ref->getProperty('withCredentials');
        $prop->setAccessible(true);
        $prev = $prop->getValue($test);
        $prop->setValue($test, false);
        $cookies = $ref->getProperty('defaultCookies');
        $cookies->setAccessible(true);
        $prevCookies = $cookies->getValue($test);
        $cookies->setValue($test, []);
        $test->flushHeaders();
        try {
            return $test->withToken($bearer)->withHeaders($headers)->getJson($uri);
        } finally {
            $prop->setValue($test, $prev);
            $cookies->setValue($test, $prevCookies);
            $test->flushHeaders();
        }
    }

    protected function postJsonSoloBearer(
        TestCase $test,
        string $uri,
        array $data,
        string $bearer,
        array $headers = [],
    ): TestResponse {
        $ref = new \ReflectionClass($test);
        $prop = $ref->getProperty('withCredentials');
        $prop->setAccessible(true);
        $prev = $prop->getValue($test);
        $prop->setValue($test, false);
        $cookies = $ref->getProperty('defaultCookies');
        $cookies->setAccessible(true);
        $prevCookies = $cookies->getValue($test);
        $cookies->setValue($test, []);
        $test->flushHeaders();
        try {
            return $test->withToken($bearer)->withHeaders($headers)->postJson($uri, $data);
        } finally {
            $prop->setValue($test, $prev);
            $cookies->setValue($test, $prevCookies);
            $test->flushHeaders();
        }
    }
}