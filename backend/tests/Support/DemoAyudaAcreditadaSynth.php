<?php

namespace Tests\Support;

use App\Models\M09OrdenPago;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/** Acredita ayudas/bonos demo para cartola y export M13 (entorno local/testing). */
final class DemoAyudaAcreditadaSynth
{
    public static function acreditarOrdenDemoApp(
        Application $app,
        User $admin,
        User $socioUser,
        Socio $socio,
        string $fechaPagoEfectiva,
        string $sufijo = 'nac',
    ): M09OrdenPago {
        $harness = InProcessApiHarness::using($app);

        return self::acreditarNacimiento($harness, $admin, $socioUser, $socio, $fechaPagoEfectiva, $sufijo);
    }

    public static function acreditarEscolaridadOrdenDemoApp(
        Application $app,
        User $admin,
        User $socioUser,
        Socio $socio,
        string $fechaPagoEfectiva,
        string $sufijo = 'esc',
    ): M09OrdenPago {
        $harness = InProcessApiHarness::using($app);

        return self::acreditarEscolaridad($harness, $admin, $socioUser, $socio, $fechaPagoEfectiva, $sufijo);
    }

    public static function acreditarOrdenDemo(BaseTestCase $test, User $admin, User $socioUser, Socio $socio, int $importeEsperado = 80_000): M09OrdenPago
    {
        return self::acreditarNacimiento($test, $admin, $socioUser, $socio, now()->subDays(2)->toDateString(), 'm13');
    }

    private static function acreditarNacimiento(
        BaseTestCase $test,
        User $admin,
        User $socioUser,
        Socio $socio,
        string $fechaPagoEfectiva,
        string $sufijo,
    ): M09OrdenPago {
        Storage::fake('local');
        self::prepararSocio($socio);
        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($test, $admin, $socioUser, $socio);

        return self::aprobarYAcreditar($test, $admin, $ctx['solicitud_id'], $ctx['revision_expediente'], $fechaPagoEfectiva, $sufijo, 'TR-DEMO-NAC-'.$sufijo);
    }

    private static function acreditarEscolaridad(
        BaseTestCase $test,
        User $admin,
        User $socioUser,
        Socio $socio,
        string $fechaPagoEfectiva,
        string $sufijo,
    ): M09OrdenPago {
        Storage::fake('local');
        self::prepararSocio($socio);
        $ctx = M05EscolaridadEscenario::publicarReglasYEnviarSolicitud($test, $admin, $socioUser, $socio);

        return self::aprobarYAcreditar($test, $admin, $ctx['solicitud_id'], $ctx['revision_expediente'], $fechaPagoEfectiva, $sufijo, 'TR-DEMO-ESC-'.$sufijo);
    }

    private static function prepararSocio(Socio $socio): void
    {
        $socio->update(['fecha_habilitacion_beneficios' => now()->subYear()->toDateString()]);
        if ($socio->cargasFamiliares()->count() === 0) {
            $socio->cargasFamiliares()->create([
                'nombre' => 'Carga demo',
                'run' => '22.222.222-2',
                'estado' => 'vigente',
            ]);
        }
    }

    /**
     * @return M09OrdenPago
     */
    private static function aprobarYAcreditar(
        BaseTestCase $test,
        User $admin,
        int $solicitudId,
        int $revisionExpediente,
        string $fechaPagoEfectiva,
        string $sufijo,
        string $referenciaPago,
    ): M09OrdenPago {
        Sanctum::actingAs($admin);
        $test->postJson("/api/directorio/beneficios/solicitudes/{$solicitudId}/tomar", [
            'revision_expediente_esperada' => $revisionExpediente,
        ]);
        $test->postJson("/api/directorio/beneficios/solicitudes/{$solicitudId}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => $revisionExpediente,
            'causal' => 'Acta demo municipal',
            'mensaje_socio' => 'Beneficio aprobado demo.',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'demo-ayuda-apr-'.$sufijo]);

        $entregaId = (int) \App\Models\M09EntregaBeneficio::query()
            ->where('beneficio_solicitud_id', $solicitudId)
            ->value('id');
        $test->postJson("/api/directorio/finanzas/entregas/{$entregaId}/recibir", [], ['Idempotency-Key' => 'rec-demo-'.$sufijo]);
        $ordenId = (int) M09OrdenPago::query()->where('beneficio_solicitud_id', $solicitudId)->value('id');
        $test->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/visar", ['revision_esperada' => 1], ['Idempotency-Key' => 'vis-demo-'.$sufijo]);
        ComprobantePrivadoFactory::guardar(9101);
        $test->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => $referenciaPago,
            'fecha_pago_efectiva' => $fechaPagoEfectiva,
            'comprobante_documento_id' => 9101,
        ], ['Idempotency-Key' => 'reg-demo-'.$sufijo])->assertOk();

        return M09OrdenPago::query()->findOrFail($ordenId);
    }
}