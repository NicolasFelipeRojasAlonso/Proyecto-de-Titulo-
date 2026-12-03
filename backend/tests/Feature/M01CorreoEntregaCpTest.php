<?php

namespace Tests\Feature;

use App\Models\M01CorreoSim;
use App\Models\M01EnlaceAcceso;
use App\Models\M12BitacoraEvento;
use App\Models\User;
use App\Services\M01\M01CorreoSimService;
use App\Services\M01\M01EnlaceAccesoService;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class M01CorreoEntregaCpTest extends TestCase
{
    use RefreshDatabase;

    private User $elena;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('bienestar.m01.correo_sim_guardar_sello', true);
        Config::set('bienestar.m01.correo_sim_procesar_inline', false);
        Config::set('bienestar.m01.correo_sim_purgar_sello_al_finalizar', true);
        $this->seed(DemoBienestarSeeder::class);
        $this->elena = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->elena->forceFill(['email_verified_at' => now('UTC'), 'm01_estado_cuenta' => 'activa'])->save();
    }

    private function encolarRecuperacion(): M01CorreoSim
    {
        $emision = app(M01EnlaceAccesoService::class)->emitir(
            $this->elena,
            M01EnlaceAccesoService::PROPOSITO_RECUPERACION,
            revocarAnteriores: false,
        );

        return app(M01CorreoSimService::class)->encolar(
            $this->elena,
            M01EnlaceAccesoService::PROPOSITO_RECUPERACION,
            '/recuperar',
            $emision['token'],
            $emision['enlace'],
        );
    }

    #[Test]
    public function cp15_fallo_transitorio_reintenta_sin_nuevo_enlace(): void
    {
        Config::set('bienestar.m01.correo_simulacion_modo', 'fallo_transitorio');
        $entrega = $this->encolarRecuperacion();
        $enlaceId = $entrega->enlace_acceso_id;
        Artisan::call('m01:procesar-correo-sim');
        $entrega->refresh();
        $this->assertSame('REINTENTO', $entrega->estado);
        $this->assertSame(1, (int) $entrega->intentos);
        $this->assertSame(1, M01EnlaceAcceso::query()->where('proposito', M01EnlaceAccesoService::PROPOSITO_RECUPERACION)->count());

        Config::set('bienestar.m01.correo_simulacion_modo', 'aceptar');
        Artisan::call('m01:procesar-correo-sim');
        $entrega->refresh();
        $this->assertSame('ACEPTADA_PROVEEDOR', $entrega->estado);
        $this->assertSame($enlaceId, $entrega->enlace_acceso_id);
    }

    #[Test]
    public function cp15_respuesta_perdida_queda_incierta_sin_reenvio_automatico(): void
    {
        Config::set('bienestar.m01.correo_simulacion_modo', 'respuesta_perdida');
        $entrega = $this->encolarRecuperacion();
        Artisan::call('m01:procesar-correo-sim');
        $entrega->refresh();
        $this->assertSame('INCIERTA', $entrega->estado);
        $this->assertNotNull($entrega->proveedor_mensaje_id);
        Artisan::call('m01:procesar-correo-sim');
        $entrega->refresh();
        $this->assertSame('INCIERTA', $entrega->estado);
        $this->assertSame(1, (int) $entrega->intentos);
        $this->assertStringNotContainsString('m01-sim', (string) $entrega->ultimo_error);
    }

    #[Test]
    public function cp15_deduplicacion_proveedor_reconcilia_incierta(): void
    {
        Config::set('bienestar.m01.correo_simulacion_modo', 'respuesta_perdida');
        $entrega = $this->encolarRecuperacion();
        Artisan::call('m01:procesar-correo-sim');
        $entrega->refresh();
        $proveedorId = $entrega->proveedor_mensaje_id;
        $this->assertNotNull($proveedorId);

        M01CorreoSim::query()->create([
            'user_id' => $this->elena->id,
            'proposito' => 'OTRO',
            'destinatario' => 'otro@ejemplo.cl',
            'ruta_portal' => '/login',
            'estado' => 'ACEPTADA_PROVEEDOR',
            'proveedor_mensaje_id' => $proveedorId,
            'intentos' => 1,
            'enviada_at' => now('UTC'),
        ]);

        Artisan::call('m01:procesar-correo-sim');
        $entrega->refresh();
        $this->assertSame('ACEPTADA_PROVEEDOR', $entrega->estado);
        $this->assertNull($entrega->token_sello);
    }

    #[Test]
    public function cp15_tarea_vencida_cancela_y_purga_sello(): void
    {
        Config::set('bienestar.m01.correo_simulacion_modo', 'aceptar');
        $entrega = $this->encolarRecuperacion();
        $this->assertNotNull($entrega->token_sello);
        $entrega->forceFill(['vence_at' => Carbon::parse('2020-01-01', 'UTC')])->save();
        Carbon::setTestNow(Carbon::parse('2026-01-01', 'UTC'));
        Artisan::call('m01:procesar-correo-sim');
        $entrega->refresh();
        $this->assertSame('CANCELADA', $entrega->estado);
        $this->assertNotNull($entrega->cancelada_at);
        $this->assertNull($entrega->token_sello);
        Carbon::setTestNow();
    }

    #[Test]
    public function cp15_bitacora_sin_tokens_en_payload(): void
    {
        Config::set('bienestar.m01.correo_sim_procesar_inline', true);
        Config::set('bienestar.m01.correo_sim_purgar_sello_al_finalizar', false);
        Config::set('bienestar.m01.recuperacion_procesar_inline', true);
        $this->postJson('/api/auth/recuperaciones', ['email' => 'elena.vargas@ejemplo.cl'])->assertStatus(202);
        $token = app(M01CorreoSimService::class)->ultimoTokenParaDestinatario(
            'elena.vargas@ejemplo.cl',
            M01EnlaceAccesoService::PROPOSITO_RECUPERACION,
        );
        $this->assertNotEmpty($token);
        $this->postJson('/api/auth/recuperaciones/confirmar', [
            'token' => $token,
            'password' => 'CorreoSim9',
            'password_confirmation' => 'CorreoSim9',
        ])->assertNoContent();
        $ev = M12BitacoraEvento::query()->where('accion', 'CREDENCIAL_RESTAURADA')->first();
        $this->assertNotNull($ev);
        $json = json_encode($ev->cambio, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($token, $json);
        $this->assertStringNotContainsString('#t=', $json);
    }
}