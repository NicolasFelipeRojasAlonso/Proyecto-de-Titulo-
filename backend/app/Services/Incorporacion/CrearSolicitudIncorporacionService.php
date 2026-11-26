<?php

namespace App\Services\Incorporacion;

use App\Enums\EstadoIncorporacion;
use App\Models\IncorporacionCarga;
use App\Models\IncorporacionHistorial;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use App\Support\RunChileno;
use Illuminate\Support\Facades\DB;

class CrearSolicitudIncorporacionService
{
    /**
     * @param  list<array{nombre: string, run: string}>  $cargas
     */
    public function ejecutar(
        User $user,
        string $nombre,
        string $run,
        string $grado,
        string $calidadContractual,
        bool $aceptaDescuento4,
        array $cargas,
    ): SolicitudIncorporacion {
        if ($user->socio) {
            throw new \DomainException('Ya es socio del comité. No puede enviar una nueva solicitud de incorporación.');
        }

        $pendiente = SolicitudIncorporacion::query()
            ->where('user_id', $user->id)
            ->whereIn('estado', [EstadoIncorporacion::Pendiente, EstadoIncorporacion::Aprobada])
            ->exists();
        if ($pendiente) {
            throw new \DomainException('Ya existe una solicitud de incorporación activa o aprobada para su cuenta.');
        }

        $runNorm = RunChileno::normalizar($run);
        if (! RunChileno::valido($runNorm)) {
            throw new \DomainException('El RUN ingresado no es válido.');
        }

        if (! in_array($calidadContractual, ReglasIncorporacion::calidadesValidas(), true)) {
            throw new \DomainException('La calidad contractual debe ser Planta o Contrata.');
        }

        if (! $aceptaDescuento4) {
            throw new \DomainException('Debe aceptar el descuento mensual del 4% por planilla.');
        }

        ReglasIncorporacion::advertenciaPeriodo();

        $cargas = $this->validarCargas($cargas);

        return DB::transaction(function () use ($user, $nombre, $runNorm, $grado, $calidadContractual, $aceptaDescuento4, $cargas) {
            $solicitud = SolicitudIncorporacion::query()->create([
                'user_id' => $user->id,
                'folio' => 'TMP',
                'nombre' => trim($nombre),
                'run' => $runNorm,
                'grado' => trim($grado),
                'calidad_contractual' => $calidadContractual,
                'acepta_descuento_4' => true,
                'estado' => EstadoIncorporacion::Pendiente,
            ]);
            $solicitud->folio = str_pad((string) $solicitud->id, 6, '0', STR_PAD_LEFT);
            $solicitud->save();

            foreach ($cargas as $carga) {
                IncorporacionCarga::query()->create([
                    'solicitud_incorporacion_id' => $solicitud->id,
                    'nombre' => trim($carga['nombre']),
                    'run' => RunChileno::normalizar($carga['run']),
                ]);
            }

            IncorporacionHistorial::query()->create([
                'solicitud_incorporacion_id' => $solicitud->id,
                'user_id' => $user->id,
                'accion' => 'creada',
                'detalle' => 'Solicitud de incorporación ingresada',
                'created_at' => now(),
            ]);

            return $solicitud->fresh(['cargas', 'historial', 'user']);
        });
    }

    /**
     * @param  list<array{nombre?: string, run?: string}>  $cargas
     */
    /**
     * @param  list<array{nombre?: string, run?: string}>  $cargas
     * @return list<array{nombre: string, run: string}>
     */
    private function validarCargas(array $cargas): array
    {
        $runs = [];
        $normalizadas = [];
        foreach ($cargas as $carga) {
            $nombre = trim((string) ($carga['nombre'] ?? ''));
            $run = RunChileno::normalizar((string) ($carga['run'] ?? ''));
            if ($nombre === '' || strlen($nombre) < 3) {
                throw new \DomainException('Cada carga familiar debe indicar un nombre completo válido.');
            }
            if (! RunChileno::valido($run)) {
                throw new \DomainException('Cada carga familiar debe tener un RUN válido.');
            }
            if (in_array($run, $runs, true)) {
                throw new \DomainException('No puede repetir el mismo RUN en cargas familiares de la solicitud.');
            }
            $runs[] = $run;
            $normalizadas[] = ['nombre' => $nombre, 'run' => $run];
        }

        return $normalizadas;
    }
}