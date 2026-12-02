<?php

namespace Tests\Feature;

use App\Enums\EstadoIncorporacion;
use App\Enums\RolUsuario;
use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use App\Services\Reembolso\ReglasReembolso;
use Carbon\Carbon;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IncorporacionFlujoTest extends TestCase
{
    use RefreshDatabase;

    private const RUN_POSTULANTE = '12.345.678-5';

    private const RUN_CARGA_A = '18.765.432-7';

    private const RUN_CARGA_B = '16.012.345-1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
    }

    private function postulante(string $email = 'pedro.postulante@ejemplo.cl'): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    private function directorio(): User
    {
        return User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
    }

    private function payloadIncorporacion(array $overrides = []): array
    {
        return array_merge([
            'nombre' => 'Pedro Lagos Muñoz',
            'run' => self::RUN_POSTULANTE,
            'grado' => 'Administrativo grado 12',
            'calidad_contractual' => 'planta',
            'acepta_descuento_4' => true,
            'cargas' => [],
        ], $overrides);
    }

    #[Test]
    public function usuario_no_autenticado_recibe_401(): void
    {
        $this->getJson('/api/socio/incorporacion')->assertUnauthorized();
        $this->getJson('/api/directorio/incorporaciones')->assertUnauthorized();
    }

    #[Test]
    public function socio_no_accede_bandeja_incorporaciones_directorio(): void
    {
        Sanctum::actingAs(User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail());

        $this->getJson('/api/directorio/incorporaciones')->assertForbidden();
    }

    #[Test]
    public function planta_puede_enviar_solicitud_pendiente_con_folio(): void
    {
        Sanctum::actingAs($this->postulante());

        $res = $this->postJson('/api/socio/incorporacion', $this->payloadIncorporacion())->assertCreated();

        $folio = $res->json('data.id');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $folio);

        $solicitud = SolicitudIncorporacion::query()->where('folio', $folio)->first();
        $this->assertSame(EstadoIncorporacion::Pendiente, $solicitud->estado);
    }

    #[Test]
    public function contrata_puede_enviar_solicitud(): void
    {
        Sanctum::actingAs($this->postulante('maria.rechazo@ejemplo.cl'));

        $this->postJson('/api/socio/incorporacion', $this->payloadIncorporacion([
            'calidad_contractual' => 'contrata',
            'run' => '11.111.111-1',
        ]))->assertCreated();
    }

    #[Test]
    public function calidad_contractual_invalida_falla(): void
    {
        Sanctum::actingAs($this->postulante());

        $this->postJson('/api/socio/incorporacion', $this->payloadIncorporacion([
            'calidad_contractual' => 'honorarios',
        ]))->assertStatus(422);
    }

    #[Test]
    public function sin_aceptar_cuatro_por_ciento_falla(): void
    {
        Sanctum::actingAs($this->postulante());

        $this->postJson('/api/socio/incorporacion', $this->payloadIncorporacion([
            'acepta_descuento_4' => false,
        ]))->assertStatus(422);
    }

    #[Test]
    public function incorporacion_sin_cargas_es_valida(): void
    {
        Sanctum::actingAs($this->postulante());

        $this->postJson('/api/socio/incorporacion', $this->payloadIncorporacion(['cargas' => []]))->assertCreated();
    }

    #[Test]
    public function cargas_familiares_se_persisten_y_validan(): void
    {
        Sanctum::actingAs($this->postulante());

        $res = $this->postJson('/api/socio/incorporacion', $this->payloadIncorporacion([
            'cargas' => [
                ['nombre' => 'Ana Lagos', 'run' => self::RUN_CARGA_A],
                ['nombre' => 'Luis Lagos', 'run' => self::RUN_CARGA_B],
            ],
        ]))->assertCreated();

        $folio = $res->json('data.id');
        $this->assertCount(2, SolicitudIncorporacion::query()->where('folio', $folio)->first()->cargas);

        Sanctum::actingAs($this->postulante('maria.rechazo@ejemplo.cl'));
        $this->postJson('/api/socio/incorporacion', $this->payloadIncorporacion([
            'run' => '11.111.111-1',
            'cargas' => [
                ['nombre' => 'Duplicada', 'run' => self::RUN_CARGA_A],
                ['nombre' => 'Otra', 'run' => self::RUN_CARGA_A],
            ],
        ]))->assertStatus(422);

        $this->postJson('/api/socio/incorporacion', $this->payloadIncorporacion([
            'run' => '11.111.111-1',
            'cargas' => [['nombre' => 'AB', 'run' => '']],
        ]))->assertStatus(422);
    }

    #[Test]
    public function directorio_lista_aprueba_y_rechaza_incorporaciones(): void
    {
        Sanctum::actingAs($this->postulante());
        $folioOk = $this->postJson('/api/socio/incorporacion', $this->payloadIncorporacion([
            'cargas' => [['nombre' => 'Ana Lagos', 'run' => self::RUN_CARGA_A]],
        ]))->json('data.id');

        Sanctum::actingAs($this->postulante('maria.rechazo@ejemplo.cl'));
        $folioRechazo = $this->postJson('/api/socio/incorporacion', $this->payloadIncorporacion([
            'run' => '11.111.111-1',
        ]))->json('data.id');

        Sanctum::actingAs($this->directorio());
        $lista = $this->getJson('/api/directorio/incorporaciones')->assertOk();
        $folios = collect($lista->json('data'))->pluck('id')->all();
        $this->assertContains($folioOk, $folios);
        $this->assertContains($folioRechazo, $folios);

        $this->getJson("/api/directorio/incorporaciones/{$folioOk}")->assertOk();

        $aprobar = $this->postJson("/api/directorio/incorporaciones/{$folioOk}/aprobar", [
            'observacion' => 'Documentación coherente con RR.HH.',
        ])->assertOk();

        $socioPayload = $aprobar->json('data.socio');
        $this->assertNotNull($socioPayload['fecha_habilitacion_beneficios']);
        $this->assertFalse($socioPayload['carencia_cumplida']);

        $socio = Socio::query()->where('user_id', $this->postulante()->id)->first();
        $this->assertNotNull($socio);
        $this->assertSame(
            ReglasReembolso::fechaHabilitacionBeneficios($socio->fecha_ingreso)->toDateString(),
            $socio->fecha_habilitacion_beneficios->toDateString(),
        );
        $this->assertCount(1, CargaFamiliar::query()->where('socio_id', $socio->id)->get());

        $cargaIdAntes = CargaFamiliar::query()->where('socio_id', $socio->id)->value('id');
        $this->postJson("/api/directorio/incorporaciones/{$folioOk}/aprobar")->assertOk();
        $this->assertSame($cargaIdAntes, CargaFamiliar::query()->where('socio_id', $socio->id)->value('id'));

        $this->postJson("/api/directorio/incorporaciones/{$folioRechazo}/rechazar", [
            'causal' => 'No cumple antigüedad mínima municipal',
        ])->assertOk();

        $this->postJson("/api/directorio/incorporaciones/{$folioRechazo}/rechazar", [
            'causal' => 'Motivo repetido inválido',
        ])->assertStatus(422);

        $this->assertNull(Socio::query()->where('user_id', $this->postulante('maria.rechazo@ejemplo.cl')->id)->first());
        $this->assertSame(
            EstadoIncorporacion::Rechazada,
            SolicitudIncorporacion::query()->where('folio', $folioRechazo)->first()->estado,
        );
    }

    #[Test]
    public function socio_aprobado_queda_con_carencia_y_luego_habilita_reembolso(): void
    {
        Carbon::setTestNow('2026-03-15');

        Sanctum::actingAs($this->postulante());
        $folio = $this->postJson('/api/socio/incorporacion', $this->payloadIncorporacion())->json('data.id');

        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/incorporaciones/{$folio}/aprobar")->assertOk();

        $postulante = $this->postulante()->fresh(['socio']);
        Sanctum::actingAs($postulante);

        $cupo = $this->getJson('/api/socio/cupo-salud')->assertOk();
        $this->assertFalse($cupo->json('carencia_cumplida'));

        $payloadReembolso = fn () => [
            'tipo_prestacion' => 'medicamentos',
            'fecha_prestacion' => now()->subDays(5)->toDateString(),
            'monto_solicitado' => 25000,
            'prevision' => 'fonasa',
            'documento_'.md5('Receta médica') => UploadedFile::fake()->create('receta.pdf', 100, 'application/pdf'),
            'documento_'.md5('Boleta') => UploadedFile::fake()->create('boleta.pdf', 100, 'application/pdf'),
        ];
        $this->postJson('/api/socio/solicitudes/reembolso', $payloadReembolso())->assertStatus(422);

        Carbon::setTestNow('2026-09-16');
        $this->postJson('/api/socio/solicitudes/reembolso', $payloadReembolso())->assertCreated();

        Carbon::setTestNow();
    }

    #[Test]
    public function socio_no_ve_solicitud_de_tercero(): void
    {
        Sanctum::actingAs($this->postulante());
        $folio = $this->postJson('/api/socio/incorporacion', $this->payloadIncorporacion())->json('data.id');

        Sanctum::actingAs(User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail());
        $this->getJson("/api/directorio/incorporaciones/{$folio}")->assertForbidden();
    }
}