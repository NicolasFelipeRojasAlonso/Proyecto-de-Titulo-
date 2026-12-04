<?php

namespace Tests\Feature;

use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M11SeguridadUsuariosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    #[Test]
    public function busqueda_usuarios_requiere_permiso_y_pagina(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        ['user' => $admin] = M11EscenarioSynth::ocuparCupo(1, 'admin.busqueda@synth', 'ADMIN_COMITE');

        Sanctum::actingAs($admin);
        $this->getJson('/api/directorio/seguridad/usuarios?q=elena')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonFragment(['email' => 'elena.vargas@ejemplo.cl']);
    }
}