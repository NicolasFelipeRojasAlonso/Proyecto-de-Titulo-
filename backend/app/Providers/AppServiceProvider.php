<?php

namespace App\Providers;

use App\Models\AbonoAporte;
use App\Models\ImportacionDescuento;
use App\Models\PeriodoAporte;
use App\Models\RegularizacionAporte;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Models\SolicitudIncorporacion;
use App\Policies\AbonoAportePolicy;
use App\Policies\ImportacionDescuentoPolicy;
use App\Policies\RegularizacionAportePolicy;
use App\Policies\PeriodoAportePolicy;
use App\Policies\IncorporacionPolicy;
use App\Policies\SocioPolicy;
use App\Policies\SolicitudPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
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
    }
}