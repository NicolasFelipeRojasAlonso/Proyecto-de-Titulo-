<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class M11MigracionAditivaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    #[Test]
    public function esquema_m11_y_catalogo_sin_concesiones_efectivas(): void
    {
        $this->assertSame(1, (int) DB::table('acceso_control')->where('id', 1)->value('id'));
        $this->assertNull(DB::table('acceso_control')->where('id', 1)->value('politica_vigente_id'));

        $numeros = DB::table('cupos_directivos')->orderBy('numero')->pluck('numero')->all();
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], $numeros);

        foreach (DB::table('cupos_directivos')->get() as $cupo) {
            $this->assertNull($cupo->ocupacion_vigente_id);
            $this->assertNull($cupo->usuario_vigente_id);
        }

        $this->assertSame(0, DB::table('ocupaciones_directivas')->count());
        $this->assertSame(0, DB::table('usuario_rol')->count());
        $this->assertSame(0, DB::table('rol_permiso')->count());
        $this->assertSame(0, DB::table('delegaciones_permiso')->count());
        $this->assertSame(0, DB::table('politicas_acceso')->where('estado', 'VIGENTE')->count());

        $this->assertTrue(DB::table('roles')->where('codigo', 'ADMIN_COMITE')->exists());
        $this->assertGreaterThan(30, DB::table('permisos')->count());

        $this->assertLlavesForaneasSqlite();
    }

    #[Test]
    public function login_y_portal_socio_permanecen_tras_migracion(): void
    {
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        $this->assertTrue($directorio->esDirectorio());
        $this->assertSame(0, DB::table('ocupaciones_directivas')->where('usuario_id', $directorio->id)->count());

        $socio = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($socio);

        $this->getJson('/api/socio/cartola')->assertOk();

        $this->postJson('/api/auth/login', [
            'email' => 'directorio@peralillo.demo',
            'password' => 'directorio123',
        ])->assertOk()->assertJsonPath('user.rol', 'directorio');

        Sanctum::actingAs($directorio);
        $this->getJson('/api/directorio/socios')->assertOk();
    }

  private function assertLlavesForaneasSqlite(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Verificación PRAGMA foreign_key_check solo en SQLite de pruebas.');
        }

        $violaciones = DB::select('PRAGMA foreign_key_check');
        $this->assertSame([], $violaciones, 'FK inconsistentes: '.json_encode($violaciones));
    }
}