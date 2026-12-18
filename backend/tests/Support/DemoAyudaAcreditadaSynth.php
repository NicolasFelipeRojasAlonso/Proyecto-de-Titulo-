<?php

namespace Tests\Support;

use App\Models\M09OrdenPago;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/** Acredita una ayuda/bono demo para cartola y export M13 (entorno local/testing). */
final class DemoAyudaAcreditadaSynth
{
    public static function acreditarOrdenDemoApp(Application $app, User $admin, User $socioUser, Socio $socio): M09OrdenPago
    {
        return self::acreditarOrdenDemo(InProcessApiHarness::using($app), $admin, $socioUser, $socio);
    }

    public static function acreditarOrdenDemo(BaseTestCase $test, User $admin, User $socioUser, Socio $socio): M09OrdenPago
    {
        Storage::fake('local');
        $socio->update(['fecha_habilitacion_beneficios' => now()->subYear()->toDateString()]);
        if ($socio->cargasFamiliares()->count() === 0) {
            $socio->cargasFamiliares()->create([
                'nombre' => 'Carga demo',
                'run' => '22.222.222-2',
                'estado' => 'vigente',
            ]);
        }

        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($test, $admin, $socioUser, $socio);
        Sanctum::actingAs($admin);
        $test->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/tomar", [
            'revision_expediente_esperada' => $ctx['revision_expediente'],
        ]);
        $test->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => $ctx['revision_expediente'],
            'causal' => 'Acta demo municipal',
            'mensaje_socio' => 'Beneficio aprobado demo.',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'demo-ayuda-'.uniqid()]);

        $entregaId = (int) \App\Models\M09EntregaBeneficio::query()
            ->where('beneficio_solicitud_id', $ctx['solicitud_id'])
            ->value('id');
        $test->postJson("/api/directorio/finanzas/entregas/{$entregaId}/recibir", [], ['Idempotency-Key' => 'rec-demo-ayuda']);
        $ordenId = (int) M09OrdenPago::query()->value('id');
        $test->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/visar", ['revision_esperada' => 1], ['Idempotency-Key' => 'vis-demo-ayuda']);
        ComprobantePrivadoFactory::guardar(9101);
        $test->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-DEMO-AYUDA',
            'fecha_pago_efectiva' => now()->subDays(2)->toDateString(),
            'comprobante_documento_id' => 9101,
        ], ['Idempotency-Key' => 'reg-demo-ayuda'])->assertOk();

        return M09OrdenPago::query()->findOrFail($ordenId);
    }
}