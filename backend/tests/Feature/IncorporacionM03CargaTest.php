<?php

namespace Tests\Feature;

use App\Enums\EstadoIncorporacion;
use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use App\Services\M03\ConsultaVigenciaCargaFamiliarService;
use Carbon\Carbon;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IncorporacionM03CargaTest extends TestCase
{
    use RefreshDatabase;

    private const RUN_CARGA = '18.765.432-7';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    private function postulante(): User
    {
        return User::query()->where('email', 'pedro.postulante@ejemplo.cl')->firstOrFail();
    }

    private function directorio(): User
    {
        return User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
    }

    #[Test]
    public function car01_aprobacion_sin_filas_carga_deja_cero_carga_familiar(): void
    {
        Sanctum::actingAs($this->postulante());
        $folio = $this->postJson('/api/socio/incorporacion', [
            'nombre' => 'Pedro Lagos Muñoz',
            'run' => '12.345.678-5',
            'grado' => 'Administrativo grado 12',
            'calidad_contractual' => 'planta',
            'acepta_descuento_4' => true,
            'cargas' => [],
        ], ['Idempotency-Key' => 'car01-sin-filas'])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/incorporaciones/{$folio}/aprobar")->assertOk();

        $socio = Socio::query()->where('user_id', $this->postulante()->id)->firstOrFail();
        $this->assertSame(EstadoIncorporacion::Aprobada, SolicitudIncorporacion::query()->where('folio', $folio)->first()->estado);
        $this->assertSame(0, CargaFamiliar::query()->where('socio_id', $socio->id)->count());
        $this->assertSame(0, DB::table('carga_familiar_vigencias')->count());
    }

    #[Test]
    public function car09_reintento_aprobacion_conserva_carga_id_e_intervalo(): void
    {
        Sanctum::actingAs($this->postulante());
        $folio = $this->postJson('/api/socio/incorporacion', [
            'nombre' => 'Pedro Lagos Muñoz',
            'run' => '12.345.678-5',
            'grado' => 'Administrativo grado 12',
            'calidad_contractual' => 'planta',
            'acepta_descuento_4' => true,
            'cargas' => [['nombre' => 'Ana E2E', 'run' => self::RUN_CARGA]],
        ])->json('data.id');

        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/incorporaciones/{$folio}/aprobar")->assertOk();
        $socio = Socio::query()->where('user_id', $this->postulante()->id)->firstOrFail();
        $cargaId = (int) CargaFamiliar::query()->where('socio_id', $socio->id)->value('id');
        $intervalos = DB::table('carga_familiar_vigencias')->where('carga_id', $cargaId)->count();

        $this->postJson("/api/directorio/incorporaciones/{$folio}/aprobar")->assertOk();
        $this->assertSame($cargaId, (int) CargaFamiliar::query()->where('socio_id', $socio->id)->value('id'));
        $this->assertSame($intervalos, DB::table('carga_familiar_vigencias')->where('carga_id', $cargaId)->count());
        $this->assertSame(EstadoIncorporacion::Aprobada, SolicitudIncorporacion::query()->where('folio', $folio)->first()->estado);
    }

    #[Test]
    public function car10_fallo_materializacion_carga_revierte_afiliacion(): void
    {
        Config::set('bienestar.incorporacion.simular_fallo_materializacion_carga', true);
        Sanctum::actingAs($this->postulante());
        $folio = $this->postJson('/api/socio/incorporacion', [
            'nombre' => 'Pedro Lagos Muñoz',
            'run' => '12.345.678-5',
            'grado' => 'Administrativo grado 12',
            'calidad_contractual' => 'planta',
            'acepta_descuento_4' => true,
            'cargas' => [['nombre' => 'Ana E2E', 'run' => self::RUN_CARGA]],
        ])->json('data.id');

        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/incorporaciones/{$folio}/aprobar")->assertStatus(500);
        $this->assertNull(Socio::query()->where('user_id', $this->postulante()->id)->first());
        $this->assertSame(
            EstadoIncorporacion::Pendiente,
            SolicitudIncorporacion::query()->where('folio', $folio)->first()->estado,
        );
        Config::set('bienestar.incorporacion.simular_fallo_materializacion_carga', false);
    }

    #[Test]
    public function vig01_fecha_efectiva_futura_programada_y_vigente_desde_dia(): void
    {
        Carbon::setTestNow('2026-06-01');
        Sanctum::actingAs($this->postulante());
        $folio = $this->postJson('/api/socio/incorporacion', [
            'nombre' => 'Pedro Lagos Muñoz',
            'run' => '12.345.678-5',
            'grado' => 'Administrativo grado 12',
            'calidad_contractual' => 'planta',
            'acepta_descuento_4' => true,
            'cargas' => [['nombre' => 'Ana Futura', 'run' => self::RUN_CARGA]],
        ])->json('data.id');

        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/incorporaciones/{$folio}/aprobar", [
            'fecha_efectiva' => '2026-09-15',
        ])->assertOk();

        $socio = Socio::query()->where('user_id', $this->postulante()->id)->firstOrFail();
        $carga = CargaFamiliar::query()->where('socio_id', $socio->id)->firstOrFail();
        $this->assertSame('programada', $carga->estado);
        $this->assertSame('2026-09-15', $socio->fecha_ingreso->toDateString());

        $consulta = app(ConsultaVigenciaCargaFamiliarService::class);
        $this->assertFalse($consulta->vigenciaEnFecha($carga, '2026-09-14')['acreditada']);
        $this->assertTrue($consulta->vigenciaEnFecha($carga, '2026-09-15')['acreditada']);

        Carbon::setTestNow();
    }
}