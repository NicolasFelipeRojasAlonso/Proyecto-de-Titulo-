<?php

namespace Tests\Feature;

use App\Models\M12BitacoraEvento;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class M01PrivacidadNavegadorCpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    #[Test]
    public function cp17_respuestas_auth_sin_cache(): void
    {
        $login = $this->postJson('/api/auth/login', [
            'email' => 'elena.vargas@ejemplo.cl',
            'password' => 'socio123',
            'sesion_web' => false,
        ])->assertOk();

        $login->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-store', (string) $login->headers->get('Cache-Control'));

        $rec = $this->postJson('/api/auth/recuperaciones', ['email' => 'elena.vargas@ejemplo.cl'])->assertAccepted();
        $this->assertStringContainsString('no-store', (string) $rec->headers->get('Cache-Control'));
    }

    #[Test]
    public function cp17_bitacora_y_logs_sin_credenciales(): void
    {
        $login = $this->postJson('/api/auth/login', [
            'email' => 'elena.vargas@ejemplo.cl',
            'password' => 'socio123',
            'sesion_web' => false,
        ])->assertOk();

        $token = (string) $login->json('token');
        $this->assertNotSame('', $token);

        $texto = M12BitacoraEvento::query()->orderByDesc('id')->pluck('cambio')->map(function ($c) {
            return is_string($c) ? $c : json_encode($c);
        })->implode("\n");
        $this->assertStringNotContainsString('socio123', $texto);
        $this->assertStringNotContainsString($token, $texto);
        $this->assertStringNotContainsString('password', mb_strtolower($texto));
    }
}