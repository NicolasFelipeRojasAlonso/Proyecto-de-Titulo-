<?php

namespace Tests\Feature;

use App\Models\SolicitudIncorporacion;
use App\Models\User;
use App\Services\Incorporacion\ReglasIncorporacion;
use Carbon\Carbon;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class M02IncorporacionInc0506Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    private function postulante(): User
    {
        return User::query()->where('email', 'maria.rechazo@ejemplo.cl')->firstOrFail();
    }

    private function payload(): array
    {
        return [
            'nombre' => 'María Contreras',
            'run' => '15.678.901-1',
            'grado' => 'Administrativo grado 10',
            'calidad_contractual' => 'contrata',
            'acepta_descuento_4' => true,
            'cargas' => [],
        ];
    }

    #[Test]
    public function inc05_medianoche_santiago_junio_vs_julio_aviso_y_bloqueo_sintetico(): void
    {
        Config::set('bienestar.incorporacion.periodo_incorporacion_bloqueante', false);

        Carbon::setTestNow(Carbon::parse('2026-06-30 23:59:00', 'America/Santiago'));
        $this->assertFalse(ReglasIncorporacion::fueraPeriodoOrdinario());

        Sanctum::actingAs($this->postulante());
        $this->postJson('/api/socio/incorporacion', $this->payload(), [
            'Idempotency-Key' => 'inc05-junio',
        ])->assertCreated();
        SolicitudIncorporacion::query()->where('user_id', $this->postulante()->id)->delete();
        DB::table('incorporacion_envio_idempotencia')->delete();

        Carbon::setTestNow(Carbon::parse('2026-07-01 00:00:01', 'America/Santiago'));
        $this->assertTrue(ReglasIncorporacion::fueraPeriodoOrdinario());

        $estado = $this->getJson('/api/socio/incorporacion')->assertOk();
        $this->assertNotNull($estado->json('advertencia_periodo'));

        $this->postJson('/api/socio/incorporacion', $this->payload(), [
            'Idempotency-Key' => 'inc05-julio-aviso',
        ])->assertCreated();

        SolicitudIncorporacion::query()->where('user_id', $this->postulante()->id)->delete();
        DB::table('incorporacion_envio_idempotencia')->delete();

        Config::set('bienestar.incorporacion.periodo_incorporacion_bloqueante', true);
        $this->postJson('/api/socio/incorporacion', $this->payload(), [
            'Idempotency-Key' => 'inc05-julio-bloqueo',
        ])->assertStatus(422);

        Carbon::setTestNow();
    }

    #[Test]
    public function inc06_misma_clave_mismo_folio_y_clave_distinta_sin_segundo_pendiente(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15 10:00:00', 'America/Santiago'));
        Sanctum::actingAs($this->postulante());

        $a = $this->postJson('/api/socio/incorporacion', $this->payload(), [
            'Idempotency-Key' => 'inc06-clave-a',
        ])->assertCreated();
        $folio = $a->json('data.id');

        $b = $this->postJson('/api/socio/incorporacion', $this->payload(), [
            'Idempotency-Key' => 'inc06-clave-a',
        ])->assertOk()->assertJsonPath('meta.idempotente', true);
        $this->assertSame($folio, $b->json('data.id'));
        $this->assertSame(1, SolicitudIncorporacion::query()->where('user_id', $this->postulante()->id)->count());

        $this->postJson('/api/socio/incorporacion', $this->payload(), [
            'Idempotency-Key' => 'inc06-clave-b',
        ])->assertStatus(409);

        Carbon::setTestNow();
    }
}