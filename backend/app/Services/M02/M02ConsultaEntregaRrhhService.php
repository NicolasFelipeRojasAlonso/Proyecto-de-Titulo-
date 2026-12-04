<?php

namespace App\Services\M02;

use App\Models\Socio;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class M02ConsultaEntregaRrhhService
{
  /**
   * @return array<string, mixed>
   */
    public function consultar(User $actor, Socio $socio, int $entregaId): array
    {
        $row = DB::table('m02_entrega_rrhh')
            ->where('id', $entregaId)
            ->where('socio_id', $socio->id)
            ->first();

        if ($row === null) {
            throw new NotFoundHttpException;
        }

        $socio->loadMissing('user');
        $completo = [
            'id' => (int) $row->id,
            'socio_id' => (int) $row->socio_id,
            'intervalo_vigencia_id' => $row->intervalo_vigencia_id ? (int) $row->intervalo_vigencia_id : null,
            'clave_canonica' => $row->clave_canonica,
            'vigencia_version' => (int) $row->vigencia_version,
            'fecha_alta_efectiva' => $row->fecha_alta_efectiva,
            'estado' => $row->estado,
            'canal' => $row->canal,
            'enviado_at' => $row->enviado_at,
            'acuse_at' => $row->acuse_at,
            'acuse_ref' => $row->acuse_ref,
            'run' => $socio->run,
            'nombre' => $socio->user?->name,
            'grado' => $socio->grado,
            'calidad_contractual' => $socio->calidad_contractual,
            'email' => $socio->user?->email,
            'historial_incorporacion' => null,
        ];

        $permitidos = Config::get('bienestar.m02.entrega_rrhh_campos_autorizados', []);
        $filtrado = [];
        foreach ($permitidos as $clave) {
            if (array_key_exists($clave, $completo)) {
                $filtrado[$clave] = $completo[$clave];
            }
        }

        $filtrado['id'] = $completo['id'];
        $filtrado['vista'] = 'M02_ENTREGA_RRHH_LIMITADA';

        unset($actor);

        return $filtrado;
    }
}