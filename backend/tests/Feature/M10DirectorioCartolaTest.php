<?php

namespace Tests\Feature;

use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M10DirectorioCartolaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        $this->seed(M11CatalogoSeeder::class);
    }

    #[Test]
    public function directorio_consulta_cartola_autorizada(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 1, 'ADMIN_COMITE');
        foreach ([
            'cartola.cartola.consultar',
            'cartola.movimiento.consultar',
            'cartola.recepcion.consultar',
        ] as $permiso) {
            M11EscenarioSynth::concederRolPermiso($politicaId, 'ADMIN_COMITE', $permiso, 'COMITE');
        }
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        M11EscenarioSynth::ocuparCupo(1, $directorio->email, 'ADMIN_COMITE');

        $elena = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->firstOrFail();

        Sanctum::actingAs($directorio);
        $resumen = $this->getJson("/api/directorio/socios/{$elena->id}/cartola/resumen?anio=".now()->year)
            ->assertOk()
            ->json('data');

        $this->assertArrayHasKey('revision_cartola', $resumen);
        $this->assertSame('DISPONIBLE', $resumen['salud']['estado']);

        $mov = $this->getJson("/api/directorio/socios/{$elena->id}/cartola/movimientos?anio=".now()->year.'&seccion=salud')
            ->assertOk();
        $this->assertArrayHasKey('data', $mov->json());
    }

    #[Test]
    public function sin_permiso_403_y_socio_fuera_asignacion_404(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 7, 'FUNCIONAL_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'cartola.cartola.consultar', 'ASIGNADO');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'cartola.movimiento.consultar', 'ASIGNADO');

        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        M11EscenarioSynth::ocuparCupo(7, $directorio->email, 'FUNCIONAL_REF');

        $elena = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->firstOrFail();
        $camila = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'nuevo.socio@ejemplo.cl'))->firstOrFail();

        DB::table('m10_cartola_asignaciones')->insert([
            'directivo_user_id' => $directorio->id,
            'socio_id' => $elena->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($directorio);
        $this->getJson("/api/directorio/socios/{$elena->id}/cartola/resumen?anio=".now()->year)->assertOk();
        $this->getJson("/api/directorio/socios/{$camila->id}/cartola/resumen?anio=".now()->year)->assertNotFound();

        ['user' => $sinAsignacion] = M11EscenarioSynth::ocuparCupo(7, 'directivo.sin.asignacion@test', 'FUNCIONAL_REF');
        Sanctum::actingAs($sinAsignacion);
        $this->getJson("/api/directorio/socios/{$elena->id}/cartola/resumen?anio=".now()->year)->assertNotFound();

    }

    #[Test]
    public function sin_capacidad_m11_devuelve_403(): void
    {
        M11EscenarioSynth::activarPoliticaVigente();
        $elena = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->firstOrFail();
        $bloqueado = User::query()->create([
            'name' => 'Directivo sin M11',
            'email' => 'directivo.bloqueado.cartola@test',
            'password' => bcrypt('test'),
            'rol' => 'directorio',
        ]);
        Sanctum::actingAs($bloqueado);
        $this->getJson("/api/directorio/socios/{$elena->id}/cartola/resumen?anio=".now()->year)->assertForbidden();
    }

    #[Test]
    public function socio_propia_cartola_sin_cambios(): void
    {
        $elenaUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($elenaUser);
        $this->getJson('/api/socio/cartola/resumen?anio='.now()->year)->assertOk();
    }
}