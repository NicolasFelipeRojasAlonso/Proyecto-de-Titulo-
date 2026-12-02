<?php

namespace App\Http\Controllers\Api;

use App\Enums\TipoComprobanteFinancieroM07;
use App\Http\Controllers\Controller;
use App\Models\PeriodoAporte;
use App\Services\M07\M07EventoAuditoriaRegistro;
use App\Services\M07\M07OperacionBitacora;
use App\Services\Aportes\AutorizarDescargaDocumentoAporteService;
use App\Services\Aportes\DocumentoPrivadoAporteResolver;
use App\Services\Aportes\TipoDocumentoAporteDescargable;
use App\Exceptions\AporteConflictoException;
use App\Services\Finanzas\CargarComprobanteFinancieroPrivadoService;
use App\Support\ComprobanteCargaOperativo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DirectorioDocumentoAporteController extends Controller
{
    public function store(Request $request, CargarComprobanteFinancieroPrivadoService $cargar)
    {
        $user = $request->user();
        if ($user === null) {
            abort(401);
        }

        if (! $user->esDirectorio()) {
            abort(403);
        }

        if (! ComprobanteCargaOperativo::disponible()) {
            return response()->json(['message' => 'La carga de comprobantes no está habilitada.'], 403);
        }

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        $data = $request->validate([
            'periodo' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'tipo' => ['required', 'string', 'in:'.implode(',', [
                TipoDocumentoAporteDescargable::COMPROBANTE_ABONO,
                TipoDocumentoAporteDescargable::COMPROBANTE_REGULARIZACION,
                TipoDocumentoAporteDescargable::COMPROBANTE_REVERSO,
            ])],
            'archivo' => ['required', 'file'],
        ]);

        if (! $this->mesCalendarioValido($data['periodo'])) {
            return response()->json(['message' => 'Período inválido.'], 422);
        }

        $tipoEnum = TipoComprobanteFinancieroM07::fromTipoDescarga($data['tipo']);
        if ($tipoEnum === null) {
            return response()->json(['message' => 'Tipo de comprobante inválido.'], 422);
        }

        $periodo = PeriodoAporte::query()
            ->whereDate('periodo', Carbon::createFromFormat('Y-m', $data['periodo'])->startOfMonth())
            ->first();
        if ($periodo === null) {
            return response()->json(['message' => 'Período no encontrado.'], 404);
        }

        $this->authorize('view', $periodo);

        try {
            $resultado = $cargar->ejecutar(
                $user,
                $periodo,
                $tipoEnum,
                $request->file('archivo'),
                trim($clave),
            );
        } catch (AporteConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $resultado], 201);
    }

    public function descarga(
        Request $request,
        int $id,
        DocumentoPrivadoAporteResolver $resolver,
        AutorizarDescargaDocumentoAporteService $autorizar,
    ) {
        $user = $request->user();
        if ($user === null) {
            abort(401);
        }

        if (! $user->esDirectorio()) {
            abort(403);
        }

        $tipo = $request->query('tipo');
        if (! is_string($tipo) || ! TipoDocumentoAporteDescargable::valido($tipo)) {
            abort(404);
        }

        $descriptor = $resolver->resolver($id, $tipo);
        if ($descriptor === null) {
            abort(404);
        }

        if (! $autorizar->puedeDescargar($user, $descriptor)) {
            abort(404);
        }

        $ruta = Storage::disk('local')->path($descriptor['ruta_interna']);
        if (! is_readable($ruta)) {
            abort(404);
        }

        $periodo = PeriodoAporte::query()->find($descriptor['periodo_aporte_id']);
        DB::transaction(function () use ($user, $id, $descriptor, $periodo) {
            app(M07EventoAuditoriaRegistro::class)->registrar(
                'DOCUMENTO_DESCARGADO',
                $user->id,
                $periodo?->id,
                $descriptor['importacion']?->id,
                [
                    'documento_id' => $id,
                    'tipo' => $descriptor['tipo'],
                    'periodo' => $periodo?->periodo?->format('Y-m'),
                ],
                'documento_aporte',
                (string) $id,
                M07OperacionBitacora::desdeReferencia('DOCUMENTO_DESCARGADO', $user->id.'|'.$id.'|'.$descriptor['tipo'].'|'.Str::uuid()),
                correlacionId: $periodo !== null ? (string) $periodo->id : null,
            );
        });

        return response()->download($ruta, $descriptor['nombre_descarga'], [
            'Content-Type' => $descriptor['mime'],
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function mesCalendarioValido(string $mes): bool
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $mes)) {
            return false;
        }
        [$y, $m] = array_map('intval', explode('-', $mes));

        return $m >= 1 && $m <= 12 && checkdate($m, 1, $y);
    }
}