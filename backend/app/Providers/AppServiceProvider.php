<?php

namespace App\Providers;

use App\Models\AbonoAporte;
use App\Models\ImportacionDescuento;
use App\Models\PeriodoAporte;
use App\Models\RegularizacionAporte;
use App\Models\Socio;
use App\Models\MovimientoFinanciero;
use App\Models\Solicitud;
use App\Models\SolicitudIncorporacion;
use App\Policies\AbonoAportePolicy;
use App\Policies\ImportacionDescuentoPolicy;
use App\Policies\MovimientoFinancieroPolicy;
use App\Policies\RegularizacionAportePolicy;
use App\Policies\PeriodoAportePolicy;
use App\Policies\IncorporacionPolicy;
use App\Policies\SocioPolicy;
use App\Policies\SolicitudPolicy;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M11\Cupos\ConsultaCuposDirectivosService;
use App\Services\M11\Cupos\ConsultaUsuariosSeguridadService;
use App\Services\M11\Cupos\CupoOcupacionCicloService;
use App\Services\M11\Cupos\PresidenciaTransferenciaService;
use App\Services\M11\Delegaciones\ConsultaDelegacionesSeguridadService;
use App\Services\M11\Delegaciones\DelegacionPermisoService;
use App\Services\M12\ConsultaBitacoraM12Service;
use App\Services\M12\M12BitacoraEscritor;
use App\Services\Aportes\AportesAccesoM11;
use App\Services\M04\M04BitacoraCambioSanitizer;
use App\Services\M07\AporteIndividualCartolaProyeccionService;
use App\Services\M07\M07BitacoraCambioSanitizer;
use App\Services\M07\M07EventoAuditoriaRegistro;
use App\Services\M09\M09BitacoraCambioSanitizer;
use App\Services\Finanzas\RegistrarEgresoReembolsoSaludService;
use App\Services\M04\SaludCupoProyeccionService;
use App\Services\M09\SaludPagoProyeccionService;
use App\Services\M10\CartolaSaludConsultaService;
use App\Services\M10\EntregarColillaPagoSaludService;
use App\Services\M10\M10EventoAuditoriaRegistro;
use App\Services\Reembolso\ReembolsoAccesoM11;
use App\Services\Reembolso\ReembolsoPagoBitacoraRegistro;
use App\Services\M11\Cupos\M11EventoAuditoriaRegistro;
use App\Services\M11\Cupos\ReconciliarOcupacionesVencidasService;
use App\Services\M11\EvaluadorAlcanceObjetoM11;
use App\Services\M11\ResolverCapacidadesEfectivas;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(EvaluadorAlcanceObjetoM11::class);
        $this->app->singleton(ResolverCapacidadesEfectivas::class);
        $this->app->singleton(AutorizacionCapacidadM11::class);
        $this->app->singleton(ReconciliarOcupacionesVencidasService::class);
        $this->app->singleton(M12BitacoraEscritor::class);
        $this->app->singleton(ConsultaBitacoraM12Service::class);
        $this->app->singleton(M11EventoAuditoriaRegistro::class);
        $this->app->singleton(M07BitacoraCambioSanitizer::class);
        $this->app->singleton(M07EventoAuditoriaRegistro::class);
        $this->app->singleton(AporteIndividualCartolaProyeccionService::class);
        $this->app->singleton(AportesAccesoM11::class);
        $this->app->singleton(ReembolsoAccesoM11::class);
        $this->app->singleton(M09BitacoraCambioSanitizer::class);
        $this->app->singleton(M04BitacoraCambioSanitizer::class);
        $this->app->singleton(ReembolsoPagoBitacoraRegistro::class);
        $this->app->singleton(RegistrarEgresoReembolsoSaludService::class);
        $this->app->singleton(SaludCupoProyeccionService::class);
        $this->app->singleton(SaludPagoProyeccionService::class);
        $this->app->singleton(CartolaSaludConsultaService::class);
        $this->app->singleton(M10EventoAuditoriaRegistro::class);
        $this->app->singleton(EntregarColillaPagoSaludService::class);
        $this->app->singleton(ConsultaCuposDirectivosService::class);
        $this->app->singleton(ConsultaUsuariosSeguridadService::class);
        $this->app->singleton(CupoOcupacionCicloService::class);
        $this->app->singleton(PresidenciaTransferenciaService::class);
        $this->app->singleton(ConsultaDelegacionesSeguridadService::class);
        $this->app->singleton(DelegacionPermisoService::class);
    }

    public function boot(): void
    {
        Gate::policy(Solicitud::class, SolicitudPolicy::class);
        Gate::policy(SolicitudIncorporacion::class, IncorporacionPolicy::class);
        Gate::policy(Socio::class, SocioPolicy::class);
        Gate::policy(ImportacionDescuento::class, ImportacionDescuentoPolicy::class);
        Gate::policy(PeriodoAporte::class, PeriodoAportePolicy::class);
        Gate::policy(AbonoAporte::class, AbonoAportePolicy::class);
        Gate::policy(RegularizacionAporte::class, RegularizacionAportePolicy::class);
        Gate::policy(MovimientoFinanciero::class, MovimientoFinancieroPolicy::class);
    }
}