<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DirectorioSeguridadCuentasController;
use App\Http\Controllers\Api\M01AuthEnlaceController;
use App\Http\Controllers\Api\M01AuthRecuperacionAsistidaController;
use App\Http\Controllers\Api\M01TransicionAccesoController;
use App\Http\Controllers\Api\M01AuthRecuperacionEnlaceController;
use App\Http\Middleware\EnsureM01SocioPostulanteLimitado;
use App\Http\Controllers\Api\DirectorioDocumentoAporteController;
use App\Http\Controllers\Api\DirectorioAportesImportacionController;
use App\Http\Controllers\Api\DirectorioAportesPeriodoController;
use App\Http\Controllers\Api\DirectorioAportesReversoController;
use App\Http\Controllers\Api\DirectorioAlertasAntiguedadController;
use App\Http\Controllers\Api\DirectorioNotificacionesController;
use App\Http\Controllers\Api\DirectorioAporteMunicipalController;
use App\Http\Controllers\Api\DirectorioIncorporacionController;
use App\Http\Controllers\Api\DirectorioSocioController;
use App\Http\Controllers\Api\DirectorioReportesController;
use App\Http\Controllers\Api\DirectorioSocioCartolaController;
use App\Http\Controllers\Api\DirectorioSeguridadCuposController;
use App\Http\Controllers\Api\DirectorioSeguridadDelegacionesController;
use App\Http\Controllers\Api\DirectorioAuditoriaController;
use App\Http\Controllers\Api\DirectorioBeneficiosController;
use App\Http\Controllers\Api\DirectorioCargaAltaController;
use App\Http\Controllers\Api\DirectorioCargaVigenciaController;
use App\Http\Controllers\Api\DirectorioFinanzasController;
use App\Http\Controllers\Api\DirectorioFinanzasRectificacionController;
use App\Http\Controllers\Api\DirectorioBonosMasivosController;
use App\Http\Controllers\Api\DirectorioConfiguracionController;
use App\Http\Controllers\Api\DirectorioSeguridadPoliticasController;
use App\Http\Controllers\Api\DirectorioSeguridadPresidenciaController;
use App\Http\Controllers\Api\DirectorioSeguridadUsuariosController;
use App\Http\Controllers\Api\DirectorioSolicitudController;
use App\Http\Controllers\Api\SocioCargaFamiliarController;
use App\Http\Controllers\Api\SocioFichaController;
use App\Http\Controllers\Api\SocioIncorporacionController;
use App\Http\Controllers\Api\SocioBeneficiosController;
use App\Http\Controllers\Api\SocioCartolaController;
use App\Http\Controllers\Api\SocioNotificacionesController;
use App\Http\Controllers\Api\SocioReportesController;
use App\Http\Controllers\Api\SocioReembolsoController;
use App\Http\Middleware\EnsureRolDirectorio;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/activaciones/previsualizar', [M01AuthEnlaceController::class, 'previsualizarActivacion']);
Route::post('/auth/activaciones/confirmar', [M01AuthEnlaceController::class, 'confirmarActivacion']);
Route::post('/auth/recuperaciones', [M01AuthRecuperacionEnlaceController::class, 'solicitar']);
Route::post('/auth/recuperaciones/previsualizar', [M01AuthRecuperacionEnlaceController::class, 'previsualizar']);
Route::post('/auth/recuperaciones/confirmar', [M01AuthRecuperacionEnlaceController::class, 'confirmar']);
Route::post('/auth/recuperacion-asistida/previsualizar', [M01AuthRecuperacionAsistidaController::class, 'previsualizar']);
Route::post('/auth/recuperacion-asistida/confirmar', [M01AuthRecuperacionAsistidaController::class, 'confirmar']);

if (app()->environment(['local', 'testing'])) {
    Route::get('/auth/transicion/inventario-sintetico', [M01TransicionAccesoController::class, 'inventarioSintetico']);
}

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/password', [AuthController::class, 'cambiarContrasena']);
    Route::get('/auth/me', [AuthController::class, 'me']);

    Route::middleware(EnsureRolDirectorio::class)->prefix('directorio')->group(function () {
        Route::get('/alertas/antiguedad', [DirectorioAlertasAntiguedadController::class, 'index']);
        Route::get('/notificaciones', [DirectorioNotificacionesController::class, 'index']);
        Route::get('/solicitudes', [DirectorioSolicitudController::class, 'index']);
        Route::get('/solicitudes/{folio}', [DirectorioSolicitudController::class, 'show']);
        Route::post('/solicitudes/{folio}/observar', [DirectorioSolicitudController::class, 'observar']);
        Route::post('/solicitudes/{folio}/rechazar', [DirectorioSolicitudController::class, 'rechazar']);
        Route::post('/solicitudes/{folio}/aprobar', [DirectorioSolicitudController::class, 'aprobar']);
        Route::post('/solicitudes/{folio}/pago', [DirectorioSolicitudController::class, 'registrarPago']);

        Route::get('/incorporaciones', [DirectorioIncorporacionController::class, 'index']);
        Route::get('/incorporaciones/{folio}', [DirectorioIncorporacionController::class, 'show']);
        Route::post('/incorporaciones/{folio}/aprobar', [DirectorioIncorporacionController::class, 'aprobar']);
        Route::post('/incorporaciones/{folio}/rechazar', [DirectorioIncorporacionController::class, 'rechazar']);

        Route::get('/socios', [DirectorioSocioController::class, 'index'])->name('directorio.socios.index');
        Route::get('/socios/{id}', [DirectorioSocioController::class, 'show'])->name('directorio.socios.show');
        Route::get('/socios/{id}/afiliacion-vigencia', [DirectorioSocioController::class, 'consultarAfiliacionVigencia'])
            ->whereNumber('id');
        Route::post('/socios/{id}/reingreso', [DirectorioSocioController::class, 'reingreso'])
            ->whereNumber('id');
        Route::post('/socios/{id}/entrega-rrhh', [DirectorioSocioController::class, 'entregaRrhhEnviar'])
            ->whereNumber('id');
        Route::post('/socios/{id}/entrega-rrhh/{entregaId}/confirmar', [DirectorioSocioController::class, 'entregaRrhhConfirmar'])
            ->whereNumber(['id', 'entregaId']);
        Route::get('/socios/{id}/entrega-rrhh/{entregaId}', [DirectorioSocioController::class, 'consultarEntregaRrhh'])
            ->whereNumber(['id', 'entregaId']);
        Route::get('/socios/{socioId}/cargas/{cargaId}/vigencia', [DirectorioCargaVigenciaController::class, 'consultar'])
            ->whereNumber(['socioId', 'cargaId']);
        Route::get('/socios/{socioId}/cargas/{cargaId}/historial-vigencia', [DirectorioCargaVigenciaController::class, 'historial'])
            ->whereNumber(['socioId', 'cargaId']);
        Route::post('/socios/{socioId}/cargas', [DirectorioCargaAltaController::class, 'store'])
            ->whereNumber('socioId');
        Route::post('/socios/{socioId}/cargas/{cargaId}/baja', [DirectorioCargaVigenciaController::class, 'baja'])
            ->whereNumber(['socioId', 'cargaId']);
        Route::post('/socios/{socioId}/cargas/{cargaId}/reactivacion', [DirectorioCargaVigenciaController::class, 'reactivacion'])
            ->whereNumber(['socioId', 'cargaId']);
        Route::post('/socios/{socioId}/cargas/{cargaId}/rechazar-cambio', [DirectorioCargaVigenciaController::class, 'rechazar'])
            ->whereNumber(['socioId', 'cargaId']);
        Route::post('/socios/{socioId}/cargas/{cargaId}/rectificar-run', [DirectorioCargaVigenciaController::class, 'rectificarRun'])
            ->whereNumber(['socioId', 'cargaId']);
        Route::post('/socios/{socioId}/reportes/cartola', [DirectorioReportesController::class, 'storeCartolaSocio'])
            ->whereNumber('socioId');
        Route::get('/reportes/{reporteId}', [DirectorioReportesController::class, 'show']);
        Route::get('/reportes/{reporteId}/descarga', [DirectorioReportesController::class, 'descarga']);

        Route::prefix('socios/{id}/cartola')->whereNumber('id')->group(function () {
            Route::get('/resumen', [DirectorioSocioCartolaController::class, 'resumen']);
            Route::get('/movimientos', [DirectorioSocioCartolaController::class, 'movimientos']);
            Route::get('/movimientos/{movimientoId}', [DirectorioSocioCartolaController::class, 'movimientoDetalle']);
            Route::get('/movimientos/{movimientoId}/recepcion', [DirectorioSocioCartolaController::class, 'recepcion']);
            Route::get('/movimientos/{movimientoId}/colilla', [DirectorioSocioCartolaController::class, 'colilla']);
            Route::get('/aportes', [DirectorioSocioCartolaController::class, 'aportes']);
        });

        Route::post('/documentos', [DirectorioDocumentoAporteController::class, 'store']);
        Route::get('/documentos/{id}/descarga', [DirectorioDocumentoAporteController::class, 'descarga'])
            ->whereNumber('id');

        Route::prefix('seguridad')->group(function () {
            Route::get('/cupos', [DirectorioSeguridadCuposController::class, 'index']);
            Route::post('/cupos/{numero}/asignar', [DirectorioSeguridadCuposController::class, 'asignar'])
                ->whereNumber('numero');
            Route::post('/cupos/{numero}/habilitar', [DirectorioSeguridadCuposController::class, 'habilitar'])
                ->whereNumber('numero');
            Route::post('/cupos/{numero}/suspender', [DirectorioSeguridadCuposController::class, 'suspender'])
                ->whereNumber('numero');
            Route::post('/cupos/{numero}/revocar', [DirectorioSeguridadCuposController::class, 'revocar'])
                ->whereNumber('numero');
            Route::get('/usuarios', [DirectorioSeguridadUsuariosController::class, 'index']);
            Route::get('/usuarios/{id}', [DirectorioSeguridadUsuariosController::class, 'show'])->whereNumber('id');
            Route::get('/usuarios/{id}/historial', [DirectorioSeguridadUsuariosController::class, 'historial'])
                ->whereNumber('id');
            Route::post('/cuentas', [DirectorioSeguridadCuentasController::class, 'store']);
            Route::post('/cuentas/{id}/invitaciones', [DirectorioSeguridadCuentasController::class, 'reemitirInvitacion'])
                ->whereNumber('id');
            Route::post('/cuentas/{id}/recuperacion-asistida', [DirectorioSeguridadCuentasController::class, 'abrirRecuperacionAsistida'])
                ->whereNumber('id');
            Route::post('/cuentas/{id}/recuperacion-asistida/{casoId}/resolver', [DirectorioSeguridadCuentasController::class, 'resolverRecuperacionAsistida'])
                ->whereNumber(['id', 'casoId']);
            Route::post('/presidencia/transferir', [DirectorioSeguridadPresidenciaController::class, 'transferir']);
            Route::get('/delegaciones/elegibles', [DirectorioSeguridadDelegacionesController::class, 'elegibles']);
            Route::get('/delegaciones', [DirectorioSeguridadDelegacionesController::class, 'index']);
            Route::post('/delegaciones', [DirectorioSeguridadDelegacionesController::class, 'store']);
            Route::post('/delegaciones/{id}/revocar', [DirectorioSeguridadDelegacionesController::class, 'revocar'])
                ->whereNumber('id');
            Route::get('/politicas', [DirectorioSeguridadPoliticasController::class, 'index']);
            Route::post('/politicas', [DirectorioSeguridadPoliticasController::class, 'store']);
            Route::get('/politicas/{id}', [DirectorioSeguridadPoliticasController::class, 'show'])->whereNumber('id');
            Route::get('/politicas/{id}/previsualizar', [DirectorioSeguridadPoliticasController::class, 'previsualizar'])
                ->whereNumber('id');
            Route::patch('/politicas/{id}', [DirectorioSeguridadPoliticasController::class, 'update'])->whereNumber('id');
            Route::post('/politicas/{id}/publicar', [DirectorioSeguridadPoliticasController::class, 'publicar'])
                ->whereNumber('id');
        });

        Route::prefix('auditoria')->group(function () {
            Route::get('/eventos', [DirectorioAuditoriaController::class, 'index']);
            Route::get('/eventos/{id}', [DirectorioAuditoriaController::class, 'show'])
                ->whereUuid('id');
        });

        Route::prefix('beneficios')->group(function () {
            Route::get('/solicitudes', [DirectorioBeneficiosController::class, 'indexSolicitudes']);
            Route::get('/solicitudes/{id}', [DirectorioBeneficiosController::class, 'showSolicitud'])->whereNumber('id');
            Route::post('/solicitudes/{id}/tomar', [DirectorioBeneficiosController::class, 'tomar'])->whereNumber('id');
            Route::post('/solicitudes/{id}/votar', [DirectorioBeneficiosController::class, 'votar'])->whereNumber('id');
            Route::post('/solicitudes/{id}/resolver', [DirectorioBeneficiosController::class, 'resolver'])->whereNumber('id');
            Route::get('/solicitudes/{id}/documentos/{documento}/descarga', [DirectorioBeneficiosController::class, 'descargarDocumento'])
                ->whereNumber(['id', 'documento']);
            Route::patch('/solicitudes/{id}/destinatario-pago', [DirectorioBeneficiosController::class, 'patchDestinatarioPago'])->whereNumber('id');
            Route::post('/registros-administrativos', [DirectorioBeneficiosController::class, 'storeRegistroAdministrativo']);
            Route::patch('/registros-administrativos/{id}', [DirectorioBeneficiosController::class, 'patchRegistroAdministrativo'])->whereNumber('id');
            Route::post('/registros-administrativos/{id}/documentos', [DirectorioBeneficiosController::class, 'storeRegistroAdministrativoDocumento'])->whereNumber('id');
            Route::post('/registros-administrativos/{id}/enviar', [DirectorioBeneficiosController::class, 'enviarRegistroAdministrativo'])->whereNumber('id');
            Route::post('/vacaciones/actos', [DirectorioBeneficiosController::class, 'confirmarVacacionesActo']);
        });

        Route::prefix('bonos-masivos')->group(function () {
            Route::get('/liquidaciones', [DirectorioBonosMasivosController::class, 'indexLiquidaciones']);
            Route::post('/liquidaciones', [DirectorioBonosMasivosController::class, 'storeLiquidacion']);
            Route::get('/liquidaciones/{id}', [DirectorioBonosMasivosController::class, 'showLiquidacion'])->whereNumber('id');
            Route::post('/liquidaciones/{id}/fuentes', [DirectorioBonosMasivosController::class, 'cargarFuentes'])->whereNumber('id');
            Route::post('/liquidaciones/{id}/importaciones', [DirectorioBonosMasivosController::class, 'importarLiquidacion'])->whereNumber('id');
            Route::get('/liquidaciones/{id}/importaciones', [DirectorioBonosMasivosController::class, 'historialImportaciones'])->whereNumber('id');
            Route::post('/liquidaciones/{id}/calcular', [DirectorioBonosMasivosController::class, 'calcular'])->whereNumber('id');
            Route::post('/liquidaciones/{id}/validar', [DirectorioBonosMasivosController::class, 'validar'])->whereNumber('id');
            Route::get('/liquidaciones/{id}/partidas', [DirectorioBonosMasivosController::class, 'partidas'])->whereNumber('id');
            Route::post('/liquidaciones/{id}/confirmar', [DirectorioBonosMasivosController::class, 'confirmar'])->whereNumber('id');
            Route::get('/liquidaciones/{id}/avance', [DirectorioBonosMasivosController::class, 'avance'])->whereNumber('id');
            Route::post('/liquidaciones/{id}/procesar', [DirectorioBonosMasivosController::class, 'procesar'])->whereNumber('id');
            Route::post('/liquidaciones/{id}/partidas/{partidaId}/cerrar-sin-pago', [DirectorioBonosMasivosController::class, 'cerrarPartidaSinPago'])
                ->whereNumber(['id', 'partidaId']);
            Route::get('/liquidaciones/{id}/exportacion-nomina', [DirectorioBonosMasivosController::class, 'exportarNomina'])->whereNumber('id');
            Route::get('/decretos-vacaciones/{documentoId}/metadatos', [DirectorioBonosMasivosController::class, 'metadatosDecretoVacaciones'])
                ->whereNumber('documentoId');
        });

        Route::prefix('finanzas')->group(function () {
            Route::get('/entregas/pendientes', [DirectorioFinanzasController::class, 'indexEntregasPendientes']);
            Route::post('/entregas/{entregaId}/recibir', [DirectorioFinanzasController::class, 'recibirEntrega'])->whereNumber('entregaId');
            Route::get('/ordenes', [DirectorioFinanzasController::class, 'indexOrdenes']);
            Route::get('/ordenes/{ordenId}', [DirectorioFinanzasController::class, 'showOrden'])->whereNumber('ordenId');
            Route::get('/ordenes/{ordenId}/pago-tercero-sintetico', [DirectorioFinanzasController::class, 'pagoTerceroSintetico'])->whereNumber('ordenId');
            Route::post('/ordenes/{ordenId}/visar', [DirectorioFinanzasController::class, 'visarOrden'])->whereNumber('ordenId');
            Route::post('/ordenes/{ordenId}/registrar', [DirectorioFinanzasController::class, 'registrarOrden'])->whereNumber('ordenId');
            Route::post('/ordenes/{ordenId}/invalidar-m06', [DirectorioFinanzasController::class, 'invalidarOrdenM06'])->whereNumber('ordenId');
            Route::get('/movimientos', [DirectorioFinanzasController::class, 'indexMovimientos']);
            Route::get('/movimientos/{id}', [DirectorioFinanzasController::class, 'showMovimiento'])->whereNumber('id');
            Route::post('/movimientos/{id}/rectificaciones', [DirectorioFinanzasRectificacionController::class, 'rectificarReembolsoSalud'])
                ->whereNumber('id');
        });

        Route::prefix('configuracion')->group(function () {
            Route::get('/reglas', [DirectorioConfiguracionController::class, 'indexReglas']);
            Route::post('/reglas', [DirectorioConfiguracionController::class, 'storeRegla']);
            Route::get('/reglas/{regla}', [DirectorioConfiguracionController::class, 'showRegla'])->whereNumber('regla');
            Route::post('/reglas/{regla}/versiones', [DirectorioConfiguracionController::class, 'storeVersion'])->whereNumber('regla');
            Route::patch('/reglas/{regla}/versiones/{version}', [DirectorioConfiguracionController::class, 'patchVersion'])
                ->whereNumber(['regla', 'version']);
            Route::post('/reglas/{regla}/versiones/{version}/descartar', [DirectorioConfiguracionController::class, 'descartarVersion'])
                ->whereNumber(['regla', 'version']);
            Route::post('/reglas/{regla}/versiones/{version}/simular', [DirectorioConfiguracionController::class, 'simular'])
                ->whereNumber(['regla', 'version']);
            Route::post('/reglas/{regla}/versiones/{version}/publicar', [DirectorioConfiguracionController::class, 'publicar'])
                ->whereNumber(['regla', 'version']);
            Route::get('/reglas/{regla}/programaciones', [DirectorioConfiguracionController::class, 'indexProgramaciones'])
                ->whereNumber('regla');
            Route::post('/reglas/{regla}/cierres', [DirectorioConfiguracionController::class, 'storeCierre'])
                ->whereNumber('regla');
            Route::post('/reglas/{regla}/programaciones/{hito}/cancelar', [DirectorioConfiguracionController::class, 'cancelarProgramacion'])
                ->whereNumber(['regla', 'hito']);
        });

        Route::prefix('aportes')->group(function () {
            Route::get('/periodos', [DirectorioAportesPeriodoController::class, 'index']);
            Route::get('/periodos/{mes}', [DirectorioAportesPeriodoController::class, 'show']);
            Route::post('/periodos/{mes}/bases', [DirectorioAportesPeriodoController::class, 'registrarBase']);
            Route::post('/periodos/{mes}/abonos', [DirectorioAportesPeriodoController::class, 'registrarAbono']);
            Route::post('/periodos/{mes}/regularizaciones', [DirectorioAportesPeriodoController::class, 'registrarRegularizacion']);
            Route::get('/periodos/{mes}/conciliaciones', [DirectorioAportesPeriodoController::class, 'historialConciliaciones']);
            Route::get('/periodos/{mes}/conciliaciones/{version}', [DirectorioAportesPeriodoController::class, 'detalleConciliacion'])
                ->whereNumber('version');
            Route::post('/periodos/{mes}/conciliaciones/previsualizar', [DirectorioAportesPeriodoController::class, 'previsualizarConciliacion']);
            Route::post('/periodos/{mes}/conciliaciones/confirmar', [DirectorioAportesPeriodoController::class, 'confirmarConciliacion']);
            Route::post('/importaciones', [DirectorioAportesImportacionController::class, 'store']);
            Route::post('/importaciones/{id}/validar', [DirectorioAportesImportacionController::class, 'validar']);
            Route::post('/importaciones/{id}/confirmar', [DirectorioAportesImportacionController::class, 'confirmar']);
            Route::post('/importaciones/{id}/descartar', [DirectorioAportesImportacionController::class, 'descartar']);
            Route::get('/importaciones/{id}', [DirectorioAportesImportacionController::class, 'show']);
            Route::post('/abonos/{id}/revertir', [DirectorioAportesReversoController::class, 'revertirAbono']);
            Route::post('/regularizaciones/{id}/revertir', [
                DirectorioAportesReversoController::class,
                'revertirRegularizacion',
            ]);
        });

        Route::get('/padrones-aporte/{anio}', [DirectorioAporteMunicipalController::class, 'showPadronPorAnio'])
            ->whereNumber('anio');
        Route::post('/padrones-aporte', [DirectorioAporteMunicipalController::class, 'storePadron']);
        Route::post('/padrones-aporte/{id}/confirmar', [DirectorioAporteMunicipalController::class, 'confirmarPadron'])
            ->whereNumber('id');
        Route::get('/aportes-municipales', [DirectorioAporteMunicipalController::class, 'indexAportes']);
        Route::get('/aportes-municipales/respaldos/{documentoId}/descarga', [DirectorioAporteMunicipalController::class, 'descargaRespaldoTransferencia'])
            ->whereNumber('documentoId');
        Route::post('/aportes-municipales', [DirectorioAporteMunicipalController::class, 'storeAporte']);
        Route::post('/aportes-municipales/calcular', [DirectorioAporteMunicipalController::class, 'calcular']);
        Route::get('/aportes-municipales/{id}', [DirectorioAporteMunicipalController::class, 'showAporte'])->whereNumber('id');
        Route::get('/aportes-municipales/{id}/historial', [DirectorioAporteMunicipalController::class, 'historialAporte'])->whereNumber('id');
        Route::post('/aportes-municipales/{id}/confirmar', [DirectorioAporteMunicipalController::class, 'confirmarAporte'])->whereNumber('id');
        Route::post('/aportes-municipales/{id}/transferencias', [DirectorioAporteMunicipalController::class, 'storeTransferencia'])->whereNumber('id');
    });

    Route::prefix('socio')->middleware(EnsureM01SocioPostulanteLimitado::class)->group(function () {
        Route::get('/incorporacion', [SocioIncorporacionController::class, 'show']);
        Route::post('/incorporacion', [SocioIncorporacionController::class, 'store']);
        Route::get('/ficha', [SocioFichaController::class, 'ficha']);
        Route::get('/comprobantes/incorporacion/{folio}', [SocioFichaController::class, 'comprobanteIncorporacion']);
        Route::get('/cargas-familiares', [SocioCargaFamiliarController::class, 'index']);

        Route::prefix('beneficios')->group(function () {
            Route::get('/catalogo', [SocioBeneficiosController::class, 'catalogo']);
            Route::get('/solicitudes', [SocioBeneficiosController::class, 'indexSolicitudes']);
            Route::post('/solicitudes', [SocioBeneficiosController::class, 'storeSolicitud']);
            Route::get('/solicitudes/{id}', [SocioBeneficiosController::class, 'showSolicitud'])->whereNumber('id');
            Route::patch('/solicitudes/{id}', [SocioBeneficiosController::class, 'patchSolicitud'])->whereNumber('id');
            Route::post('/solicitudes/{id}/documentos', [SocioBeneficiosController::class, 'storeDocumento'])->whereNumber('id');
            Route::post('/solicitudes/{id}/previsualizar', [SocioBeneficiosController::class, 'previsualizar'])->whereNumber('id');
            Route::post('/solicitudes/{id}/enviar', [SocioBeneficiosController::class, 'enviar'])->whereNumber('id');
            Route::get('/politica-subsanacion', [SocioBeneficiosController::class, 'politicaSubsanacion']);
            Route::post('/solicitudes/{id}/subsanacion/documentos', [SocioBeneficiosController::class, 'storeDocumentoSubsanacion'])->whereNumber('id');
            Route::post('/solicitudes/{id}/reenviar', [SocioBeneficiosController::class, 'reenviar'])->whereNumber('id');
        });
        Route::get('/cupo-salud', [SocioReembolsoController::class, 'cupo']);
        Route::post('/solicitudes/reembolso/previsualizar', [SocioReembolsoController::class, 'previsualizar']);
        Route::get('/solicitudes', [SocioReembolsoController::class, 'index']);
        Route::post('/solicitudes/reembolso', [SocioReembolsoController::class, 'store']);
        Route::get('/solicitudes/reembolso/politica-subsanacion', [SocioReembolsoController::class, 'politicaSubsanacion']);
        Route::post('/solicitudes/reembolso/{folio}/reenviar', [SocioReembolsoController::class, 'reenviar']);
        Route::get('/cartola', [SocioCartolaController::class, 'index']);
        Route::get('/cartola/resumen', [SocioCartolaController::class, 'resumen']);
        Route::get('/cartola/movimientos', [SocioCartolaController::class, 'movimientos']);
        Route::get('/cartola/movimientos/{movimientoId}', [SocioCartolaController::class, 'movimientoDetalle']);
        Route::get('/cartola/movimientos/{movimientoId}/recepcion', [SocioCartolaController::class, 'recepcion']);
        Route::get('/cartola/movimientos/{movimientoId}/colilla', [SocioCartolaController::class, 'colilla']);
        Route::get('/cartola/aportes', [SocioCartolaController::class, 'aportes']);

        Route::get('/notificaciones', [SocioNotificacionesController::class, 'index']);
        Route::patch('/notificaciones/{id}/lectura', [SocioNotificacionesController::class, 'marcarLectura']);
        Route::post('/notificaciones/lecturas', [SocioNotificacionesController::class, 'marcarLecturas']);

        Route::post('/reportes', [SocioReportesController::class, 'store']);
        Route::get('/reportes/{reporteId}', [SocioReportesController::class, 'show']);
        Route::get('/reportes/{reporteId}/descarga', [SocioReportesController::class, 'descarga']);
    });
});