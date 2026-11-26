<?php

namespace Tests\Feature;

use App\Models\Socio;
use App\Services\Reembolso\ReglasReembolso;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SociosDirectorioTest extends TestCase
{
    use RefreshDatabase;

    private const RUN_POSTULANTE = '12.345.678-5';

    private const RUN_CARGA_A = '18.765.432-7';

    private const RUN_CARGA_B = '16.012.345-1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    private function incorporarConDosCargas(): Socio
    {
        $postulante = \App\Models\User::query()->where('email', 'pedro.postulante@ejemplo.cl')->firstOrFail();
        $directorio = \App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();

        Sanctum::actingAs($postulante);
        $folio = $this->postJson('/api/socio/incorporacion', [
            'nombre' => 'Pedro Lagos Muñoz',
            'run' => self::RUN_POSTULANTE,
            'grado' => 'Administrativo grado 12',
            'calidad_contractual' => 'planta',
            'acepta_descuento_4' => true,
            'cargas' => [
                ['nombre' => 'Ana Lagos', 'run' => self::RUN_CARGA_A],
                ['nombre' => 'Luis Lagos', 'run' => self::RUN_CARGA_B],
            ],
        ])->json('data.id');

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/incorporaciones/{$folio}/aprobar")->assertOk();

        return Socio::query()->where('user_id', $postulante->id)->firstOrFail();
    }

    #[Test]
    public function socio_aprobado_aparece_en_listado_con_cargas_y_carencia(): void
    {
        $socio = $this->incorporarConDosCargas();
        $directorio = \App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($directorio);

        $lista = $this->getJson('/api/directorio/socios')->assertOk();
        $ids = collect($lista->json('data'))->pluck('id');
        $this->assertContains($socio->id, $ids->all());

        $fila = collect($lista->json('data'))->firstWhere('id', $socio->id);
        $this->assertSame(2, $fila['cargas_count']);
        $this->assertFalse($fila['carencia_cumplida']);
        $this->assertSame('vigente', $fila['carencia_estado']);
        $this->assertSame('planta', $fila['calidad_contractual']);
    }

    #[Test]
    public function ficha_socio_contiene_datos_reales_y_cargas_sin_duplicar(): void
    {
        $socio = $this->incorporarConDosCargas();
        Sanctum::actingAs(\App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail());

        $ficha = $this->getJson("/api/directorio/socios/{$socio->id}")->assertOk()->json('data');

        $this->assertSame('Pedro Lagos', $ficha['nombre']);
        $this->assertCount(2, $ficha['cargas']);
        $runs = collect($ficha['cargas'])->pluck('run')->map(fn ($r) => strtoupper(str_replace('.', '', $r)))->all();
        $this->assertContains('187654327', $runs);
        $this->assertContains('160123451', $runs);
        $this->assertNotEmpty($ficha['incorporacion_folio']);
        $this->assertSame(
            ReglasReembolso::fechaHabilitacionBeneficios($socio->fecha_ingreso)->toDateString(),
            $ficha['fecha_habilitacion_beneficios'],
        );
    }

    #[Test]
    public function rechazado_no_genera_socio_en_listado(): void
    {
        $postulante = \App\Models\User::query()->where('email', 'maria.rechazo@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($postulante);
        $folio = $this->postJson('/api/socio/incorporacion', [
            'nombre' => 'María Contreras',
            'run' => '11.111.111-1',
            'grado' => 'Técnico',
            'calidad_contractual' => 'contrata',
            'acepta_descuento_4' => true,
            'cargas' => [],
        ])->json('data.id');

        Sanctum::actingAs(\App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail());
        $this->postJson("/api/directorio/incorporaciones/{$folio}/rechazar", [
            'causal' => 'No cumple requisitos documentales',
        ])->assertOk();

        $this->assertNull(Socio::query()->where('user_id', $postulante->id)->first());
    }

    #[Test]
    public function seguridad_rutas_socios_directorio(): void
    {
        $socio = Socio::query()->firstOrFail();

        $this->getJson('/api/directorio/socios')->assertUnauthorized();

        Sanctum::actingAs(\App\Models\User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail());
        $this->getJson('/api/directorio/socios')->assertForbidden();
        $this->getJson("/api/directorio/socios/{$socio->id}")->assertForbidden();

        Sanctum::actingAs(\App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail());
        $this->getJson('/api/directorio/socios')->assertOk();
        $this->getJson("/api/directorio/socios/{$socio->id}")->assertOk();
    }
}