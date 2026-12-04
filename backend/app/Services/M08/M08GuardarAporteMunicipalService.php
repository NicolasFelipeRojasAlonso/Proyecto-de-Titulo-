<?php

namespace App\Services\M08;

use App\Exceptions\M11ConflictoException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M08GuardarAporteMunicipalService
{
    public function __construct(
        private readonly M08AccesoM11 $acceso,
        private readonly M08AuditoriaRegistro $auditoria,
    ) {}

    /**
     * @param  array{padron_id: int, mes_referencia_utm: string, valor_utm: mixed}  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function guardar(User $actor, array $payload): array
    {
        $this->acceso->puedeGuardarCalculo($actor);
        [$padron, $mes, $valorUtm, $calc] = $this->validarEntrada($payload);

        if (DB::table('aportes_municipales')->where('anio_presupuestario', $padron->anio_presupuestario)->where('estado', 'CONFIRMADO')->exists()) {
            throw new M11ConflictoException('APORTE_YA_CONFIRMADO', 'Ya existe un cálculo confirmado para el año.');
        }

        $operacionId = (string) Str::uuid();

        return DB::transaction(function () use ($actor, $padron, $mes, $valorUtm, $calc, $operacionId) {
            $existente = DB::table('aportes_municipales')
                ->where('anio_presupuestario', $padron->anio_presupuestario)
                ->where('estado', 'GUARDADO')
                ->first();

            $version = $existente ? ((int) $existente->version + 1) : 1;
            $registro = [
                'padron_id' => (int) $padron->id,
                'anio_presupuestario' => (int) $padron->anio_presupuestario,
                'version' => $version,
                'estado' => 'GUARDADO',
                'mes_referencia_utm' => $mes,
                'valor_utm_clp' => $valorUtm,
                'factor_utm' => $calc['factor_utm'],
                'cantidad_socios' => (int) $padron->cantidad_socios,
                'padron_version_congelada' => (int) $padron->version,
                'fecha_corte_congelada' => $padron->fecha_corte,
                'total_utm' => $calc['total_utm'],
                'monto_calculado_clp' => $calc['monto_calculado_clp'],
                'utm_sintetica' => true,
                'es_sintetico' => true,
                'creado_por' => $actor->id,
                'updated_at' => now('UTC'),
            ];

            if ($existente) {
                DB::table('aportes_municipales')->where('id', $existente->id)->update($registro);
                $aporteId = (int) $existente->id;
            } else {
                $registro['created_at'] = now('UTC');
                $aporteId = (int) DB::table('aportes_municipales')->insertGetId($registro);
            }

            $aporte = DB::table('aportes_municipales')->where('id', $aporteId)->first();
            $body = ['data' => $this->serializar($aporte, 0)];

            $this->auditoria->aporteGuardado($actor->id, $aporteId, [
                'anio_presupuestario' => (int) $padron->anio_presupuestario,
                'monto_calculado' => $calc['monto_calculado_clp'],
                'version' => $version,
            ], $operacionId);

            return ['status' => $existente ? 200 : 201, 'body' => $body];
        });
    }

    /**
     * @param  array{padron_id: int, mes_referencia_utm: string, valor_utm: mixed}  $payload
     * @return array{0: object, 1: string, 2: string, 3: array<string, string>}
     */
    private function validarEntrada(array $payload): array
    {
        $padronId = (int) $payload['padron_id'];
        $mes = (string) $payload['mes_referencia_utm'];
        if (! preg_match('/^\d{4}-\d{2}$/', $mes)) {
            throw new HttpException(422, 'mes_referencia_utm inválido.');
        }
        $valorUtm = is_string($payload['valor_utm']) ? trim($payload['valor_utm']) : (string) $payload['valor_utm'];
        if (! is_numeric($valorUtm) || bccomp($valorUtm, '0', 2) <= 0) {
            throw new HttpException(422, 'valor_utm debe ser positivo.');
        }
        $padron = DB::table('padrones_aporte')->where('id', $padronId)->first();
        if ($padron === null) {
            throw new HttpException(404, 'Padrón no encontrado.');
        }
        if ($padron->estado !== 'CONGELADO') {
            throw new M11ConflictoException('PADRON_NO_CONGELADO', 'El cálculo requiere un padrón congelado.');
        }
        $socios = (int) $padron->cantidad_socios;
        if ($socios < 1) {
            throw new HttpException(422, 'Padrón sin socios.');
        }
        $calc = M08AporteCalculoMotor::calcular($socios, $valorUtm);

        return [$padron, $mes, $valorUtm, $calc];
    }

    /**
     * @param  object  $aporte
     * @return array<string, mixed>
     */
    public function serializar(object $aporte, int $totalRecibido): array
    {
        $monto = (int) bcmul((string) $aporte->monto_calculado_clp, '1', 0);

        return [
            'id' => (int) $aporte->id,
            'padron_id' => (int) $aporte->padron_id,
            'anio_presupuestario' => (int) $aporte->anio_presupuestario,
            'version' => (int) $aporte->version,
            'estado' => $aporte->estado,
            'mes_referencia_utm' => $aporte->mes_referencia_utm,
            'valor_utm' => number_format((float) $aporte->valor_utm_clp, 2, '.', ''),
            'factor_utm' => number_format((float) $aporte->factor_utm, 2, '.', ''),
            'cantidad_socios' => (int) $aporte->cantidad_socios,
            'padron_version_congelada' => (int) $aporte->padron_version_congelada,
            'fecha_corte' => $aporte->fecha_corte_congelada,
            'total_utm' => number_format((float) $aporte->total_utm, 2, '.', ''),
            'monto_calculado' => number_format((float) $aporte->monto_calculado_clp, 2, '.', ''),
            'monto_calculado_clp' => $monto,
            'utm_sintetica' => (bool) $aporte->utm_sintetica,
            'total_recibido_clp' => $totalRecibido,
            'diferencia_clp' => $monto - $totalRecibido,
            'diferencia_informativa' => true,
            'confirmado_at' => $aporte->confirmado_at,
        ];
    }
}