<?php

namespace App\Services\Aportes;

use App\Enums\EstadoImportacionDescuento;
use App\Models\ImportacionDescuento;
use App\Models\PeriodoAporte;
use App\Models\User;
use App\Support\AportesOperativo;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\M07\M07EventoAuditoriaRegistro;
use App\Services\M07\M07OperacionBitacora;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class CargarImportacionNominaService
{
    public function ejecutar(
        User $actor,
        string $periodo,
        string $perfilCodigo,
        int $perfilVersion,
        UploadedFile $archivo,
    ): ImportacionDescuento {
        if (! preg_match('/^\d{4}-\d{2}$/', $periodo)) {
            throw new \DomainException('El período debe tener formato AAAA-MM.');
        }

        if (! AportesOperativo::perfilPermitido($perfilCodigo)) {
            throw new \DomainException('El perfil de nómina no está habilitado en este entorno.');
        }

        PerfilNominaSintetico::resolver($perfilCodigo, $perfilVersion);

        $maxBytes = (int) config('bienestar.aportes.max_bytes', 5 * 1024 * 1024);
        $tamano = $archivo->getSize() ?? 0;
        if ($tamano > $maxBytes) {
            throw new \DomainException('El archivo supera el tamaño máximo permitido (5 MB).');
        }

        $extension = strtolower($archivo->getClientOriginalExtension() ?: '');
        if ($extension !== 'xlsx') {
            throw new \DomainException('Solo se admiten archivos XLSX.');
        }

        $mime = $archivo->getMimeType() ?? '';
        $mimesOk = [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/octet-stream',
        ];
        if (! in_array($mime, $mimesOk, true) && ! str_ends_with($archivo->getClientOriginalName(), '.xlsx')) {
            throw new \DomainException('Tipo de archivo no válido para nómina.');
        }

        $contenido = file_get_contents($archivo->getRealPath() ?: '');
        if ($contenido === false) {
            throw new \DomainException('No fue posible leer el archivo enviado.');
        }
        $sha256 = hash('sha256', $contenido);

        $rutaTemporal = $archivo->getRealPath();
        if ($rutaTemporal) {
            try {
                IOFactory::load($rutaTemporal);
            } catch (\Throwable) {
                throw new \DomainException('El archivo no es un libro Excel válido.');
            }
        }

        $fechaPeriodo = Carbon::createFromFormat('Y-m', $periodo)->startOfMonth()->toDateString();

        return DB::transaction(function () use (
            $actor,
            $archivo,
            $perfilCodigo,
            $perfilVersion,
            $sha256,
            $contenido,
            $fechaPeriodo,
            $tamano,
            $mime,
            $periodo,
        ) {
            $periodoModel = PeriodoAporte::query()->whereDate('periodo', $fechaPeriodo)->first();
            if (! $periodoModel) {
                try {
                    $periodoModel = PeriodoAporte::query()->create(['periodo' => $fechaPeriodo]);
                } catch (\Illuminate\Database\QueryException $e) {
                    if (str_contains($e->getMessage(), 'periodos_aporte.periodo')) {
                        $periodoModel = PeriodoAporte::query()->whereDate('periodo', $fechaPeriodo)->firstOrFail();
                    } else {
                        throw $e;
                    }
                }
            }

            $existe = ImportacionDescuento::query()
                ->where('periodo_aporte_id', $periodoModel->id)
                ->where('sha256_archivo', $sha256)
                ->exists();
            if ($existe) {
                throw new \DomainException('Ya existe una importación con el mismo archivo para este período.');
            }

            $nombreAlmacen = 'aportes/importaciones/'.Str::uuid().'.xlsx';
            Storage::disk('local')->put($nombreAlmacen, $contenido);

            try {
                $importacion = ImportacionDescuento::query()->create([
                    'periodo_aporte_id' => $periodoModel->id,
                    'perfil_codigo' => $perfilCodigo,
                    'perfil_version' => $perfilVersion,
                    'estado' => EstadoImportacionDescuento::Cargada,
                    'nombre_original' => $archivo->getClientOriginalName(),
                    'mime' => $mime ?: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'tamano_bytes' => $tamano,
                    'sha256_archivo' => $sha256,
                    'ruta_interna' => $nombreAlmacen,
                    'cargado_por' => $actor->id,
                    'contadores' => null,
                    'total_monto_clp' => null,
                ]);
                app(M07EventoAuditoriaRegistro::class)->registrar(
                    'IMPORTACION_CARGADA',
                    $actor->id,
                    (int) $periodoModel->id,
                    (int) $importacion->id,
                    [
                        'periodo' => $periodo,
                        'perfil_codigo' => $perfilCodigo,
                        'perfil_version' => $perfilVersion,
                        'estado' => EstadoImportacionDescuento::Cargada->value,
                        'tamano_bytes' => $tamano,
                    ],
                    'importacion_descuento',
                    (string) $importacion->id,
                    M07OperacionBitacora::desdeReferencia('IMPORTACION_CARGADA', (string) $importacion->id),
                    correlacionId: (string) $periodoModel->id,
                );

                return $importacion;
            } catch (\Illuminate\Database\QueryException $e) {
                Storage::disk('local')->delete($nombreAlmacen);
                if (str_contains($e->getMessage(), 'importaciones_descuento_periodo_aporte_id_sha256_archivo_unique')) {
                    throw new \DomainException('Ya existe una importación con el mismo archivo para este período.');
                }
                throw $e;
            }
        });
    }
}