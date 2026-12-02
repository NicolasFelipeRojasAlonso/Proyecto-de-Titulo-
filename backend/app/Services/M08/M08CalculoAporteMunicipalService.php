<?php

namespace App\Services\M08;

use App\Exceptions\M11ConflictoException;
use App\Models\User;
use App\Support\M08AporteMunicipalOperativo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M08CalculoAporteMunicipalService
{
    public function __construct(
        private readonly M08AccesoM11 $acceso,
        private readonly M08AuditoriaRegistro $auditoria,
    ) {}

    /**
     * @param  array{
     *   padron_id: int,
     *   mes_referencia_utm: string,
     *   valor_utm: numeric-string|int|float
     * }  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function calcular(User $actor, array $payload): array
    {
        $this->acceso->puedeCalcular($actor);

        $padronId = (int) $payload['padron_id'];
        $mes = (string) $payload['mes_referencia_utm'];
        if (! preg_match('/^\d{4}-\d{2}$/', $mes)) {
            throw new HttpException(422, 'mes_referencia_utm debe tener formato AAAA-MM.');
        }
        [$y, $m] = array_map('intval', explode('-', $mes));
        if ($m < 1 || $m > 12) {
            throw new HttpException(422, 'mes_referencia_utm no es un mes válido.');
        }
        if (! checkdate($m, 1, $y)) {
            throw new HttpException(422, 'mes_referencia_utm no es un mes válido.');
        }

        $valorUtmRaw = is_string($payload['valor_utm']) ? trim($payload['valor_utm']) : (string) $payload['valor_utm'];
        if (! is_numeric($valorUtmRaw)) {
            throw new HttpException(422, 'valor_utm debe ser numérico.');
        }
        if (bccomp($valorUtmRaw, '0', 2) <= 0) {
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
            throw new HttpException(422, 'El padrón no tiene socios.');
        }

        $factor = M08AporteMunicipalOperativo::factorUtm();
        $totalUtm = bcmul(bcmul((string) $socios, $factor, 2), '1', 2);
        $monto = bcmul($totalUtm, bcadd($valorUtmRaw, '0', 2), 2);
        $operacionId = (string) Str::uuid();

        $movsAntes = (int) DB::table('movimientos_financieros')->count();

        return DB::transaction(function () use (
            $actor,
            $padron,
            $padronId,
            $mes,
            $valorUtmRaw,
            $factor,
            $socios,
            $totalUtm,
            $monto,
            $operacionId,
            $movsAntes,
        ) {
            $calculoId = (int) DB::table('aportes_municipales_calculos')->insertGetId([
                'padron_id' => $padronId,
                'anio_presupuestario' => (int) $padron->anio_presupuestario,
                'mes_referencia_utm' => $mes,
                'valor_utm_clp' => $valorUtmRaw,
                'factor_utm' => $factor,
                'cantidad_socios' => $socios,
                'total_utm' => $totalUtm,
                'monto_calculado_clp' => $monto,
                'estado' => 'CALCULADO',
                'es_simulacion' => true,
                'utm_sintetica' => true,
                'actor_id' => $actor->id,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            $movsDespues = (int) DB::table('movimientos_financieros')->count();
            if ($movsDespues !== $movsAntes) {
                throw new HttpException(500, 'La simulación no debe alterar movimientos financieros.');
            }

            $body = [
                'data' => [
                    'calculo_id' => $calculoId,
                    'padron_id' => $padronId,
                    'anio_presupuestario' => (int) $padron->anio_presupuestario,
                    'fecha_corte' => $padron->fecha_corte,
                    'cantidad_socios' => $socios,
                    'factor_utm' => number_format((float) $factor, 2, '.', ''),
                    'valor_utm' => number_format((float) $valorUtmRaw, 2, '.', ''),
                    'total_utm' => number_format((float) $totalUtm, 2, '.', ''),
                    'monto_calculado' => number_format((float) $monto, 2, '.', ''),
                    'mes_referencia_utm' => $mes,
                    'estado' => 'CALCULADO',
                    'es_simulacion' => true,
                    'utm_sintetica' => true,
                    'etiqueta_sintetica' => 'UTM y padrón de demostración — sin efecto en caja',
                ],
            ];

            $this->auditoria->aporteCalculado($actor->id, $calculoId, [
                'padron_id' => $padronId,
                'cantidad_socios' => $socios,
                'monto_calculado' => $monto,
                'mes_referencia_utm' => $mes,
                'es_simulacion' => true,
            ], $operacionId);

            return ['status' => 200, 'body' => $body];
        });
    }
}