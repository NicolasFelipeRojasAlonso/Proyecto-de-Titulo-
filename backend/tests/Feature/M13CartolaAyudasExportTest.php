<?php

namespace Tests\Feature;

use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\DemoAyudaAcreditadaSynth;
use Tests\Support\M11EscenarioSynth;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CartolaSocioXlsxAssert;
use Tests\TestCase;

class M13CartolaAyudasExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        $this->seed(M11CatalogoSeeder::class);
        Storage::fake('local');
    }

    #[Test]
    public function export_ayudas_xlsx_alineado_a_cartola(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        M11EscenarioSynth::evidenciaActoPolitica(100);
        M11EscenarioSynth::vincularRolCupo($politicaId, 2, 'FUNCIONAL_REF');
        foreach ([
            'socios.ficha.consultar',
            'cartola.cartola.consultar',
            'cartola.movimiento.consultar',
            'reportes.reporte.exportar',
        ] as $codigo) {
            M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', $codigo, 'COMITE');
        }
        $admin = M11EscenarioSynth::ocuparCupo(1, 'admin.pol@synth', 'ADMIN_COMITE')['user'];
        $directorio = M11EscenarioSynth::ocuparCupo(2, 'directorio@peralillo.demo', 'FUNCIONAL_REF')['user'];
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $socio = Socio::query()->where('user_id', $socioUser->id)->firstOrFail();
        $anio = (int) now()->year;
        $orden = DemoAyudaAcreditadaSynth::acreditarOrdenDemo($this, $admin, $socioUser, $socio, 80_000);
        $importe = (int) $orden->importe_clp;

        Sanctum::actingAs($directorio);
        $movUi = $this->getJson("/api/directorio/socios/{$socio->id}/cartola/movimientos?anio={$anio}&seccion=ayudas&per_page=50")
            ->assertOk()
            ->json('data');
        $this->assertCount(1, $movUi);
        $this->assertSame($importe, (int) $movUi[0]['importe_clp']);

        $rev = $this->getJson("/api/directorio/socios/{$socio->id}/cartola/resumen?anio={$anio}")
            ->json('data.ayudas.revision_cartola');

        $crear = $this->postJson("/api/directorio/socios/{$socio->id}/reportes/cartola", [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => $anio,
            'secciones' => ['ayudas'],
            'revision_cartola_ayudas' => $rev,
        ], ['Idempotency-Key' => 'exp-ayudas-m13'])->assertCreated();

        $id = $crear->json('data.reporte_id');
        $this->get('/api/directorio/reportes/'.$id.'/descarga')->assertOk();
        $ruta = Storage::disk('local')->path(
            \App\Models\ReporteSocioSolicitud::query()->where('public_id', $id)->value('archivo_ruta'),
        );
        $hoja = IOFactory::load($ruta)->getSheetByName('Ayudas y bonos');
        $this->assertNotNull($hoja);
        $this->assertSame($importe, (int) CartolaSocioXlsxAssert::valorEtiqueta($hoja, 'Suma de ayudas listadas en el año CLP'));
    }

    #[Test]
    public function export_ayudas_filtra_bono_orden_mismo_mes(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        M11EscenarioSynth::evidenciaActoPolitica(100);
        M11EscenarioSynth::vincularRolCupo($politicaId, 2, 'FUNCIONAL_REF');
        foreach ([
            'socios.ficha.consultar',
            'cartola.cartola.consultar',
            'cartola.movimiento.consultar',
            'reportes.reporte.exportar',
        ] as $codigo) {
            M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', $codigo, 'COMITE');
        }
        $admin = M11EscenarioSynth::ocuparCupo(1, 'admin.pol@synth', 'ADMIN_COMITE')['user'];
        $directorio = M11EscenarioSynth::ocuparCupo(2, 'directorio@peralillo.demo', 'FUNCIONAL_REF')['user'];
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $socio = Socio::query()->where('user_id', $socioUser->id)->firstOrFail();
        $anio = (int) now()->year;
        $mes = (int) now()->month;
        $fechaMes = now()->startOfMonth()->addDays(6)->toDateString();
        $ordenNac = DemoAyudaAcreditadaSynth::acreditarOrdenDemoApp($this->app, $admin, $socioUser, $socio, $fechaMes, 'f1');
        $ordenEsc = DemoAyudaAcreditadaSynth::acreditarEscolaridadOrdenDemoApp($this->app, $admin, $socioUser, $socio, $fechaMes, 'f2');
        $importeNac = (int) $ordenNac->importe_clp;

        Sanctum::actingAs($directorio);
        $movTodos = $this->getJson("/api/directorio/socios/{$socio->id}/cartola/movimientos?anio={$anio}&seccion=ayudas&mes={$mes}&per_page=50")
            ->assertOk()
            ->json('data');
        $this->assertCount(2, $movTodos);

        $movUno = $this->getJson("/api/directorio/socios/{$socio->id}/cartola/movimientos?anio={$anio}&seccion=ayudas&mes={$mes}&bono_orden_id={$ordenNac->id}&per_page=50")
            ->assertOk()
            ->json('data');
        $this->assertCount(1, $movUno);
        $this->assertSame($importeNac, (int) $movUno[0]['importe_clp']);

        $rev = $this->getJson("/api/directorio/socios/{$socio->id}/cartola/resumen?anio={$anio}")
            ->json('data.ayudas.revision_cartola');

        $crear = $this->postJson("/api/directorio/socios/{$socio->id}/reportes/cartola", [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => $anio,
            'secciones' => ['ayudas'],
            'revision_cartola_ayudas' => $rev,
            'mes' => $mes,
            'bono_orden_id' => $ordenNac->id,
        ], ['Idempotency-Key' => 'exp-ayudas-filtro-m13'])->assertCreated();

        $id = $crear->json('data.reporte_id');
        $this->get('/api/directorio/reportes/'.$id.'/descarga')->assertOk();
        $ruta = Storage::disk('local')->path(
            \App\Models\ReporteSocioSolicitud::query()->where('public_id', $id)->value('archivo_ruta'),
        );
        $hoja = IOFactory::load($ruta)->getSheetByName('Ayudas y bonos');
        $this->assertNotNull($hoja);
        $this->assertSame($importeNac, (int) CartolaSocioXlsxAssert::valorEtiqueta($hoja, 'Suma del bono seleccionado CLP'));
    }
}