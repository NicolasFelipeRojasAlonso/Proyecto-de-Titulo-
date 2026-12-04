<?php

namespace App\Services\M07;

final class M07BitacoraCambioSanitizer
{
    /** @var array<string, list<string>> */
    private const CAMPOS_PERMITIDOS = [
        'IMPORTACION_CARGADA' => ['periodo', 'importacion_id', 'perfil_codigo', 'perfil_version', 'estado', 'tamano_bytes'],
        'IMPORTACION_VALIDADA' => ['periodo', 'importacion_id', 'estado', 'contadores', 'total_nomina_clp'],
        'IMPORTACION_CONFIRMADA' => ['periodo', 'importacion_id', 'version_periodo', 'descuentos', 'total_nomina_clp'],
        'IMPORTACION_SUSTITUIDA' => ['periodo', 'importacion_id', 'version_periodo', 'reemplaza_importacion_id', 'motivo', 'total_nomina_clp'],
        'IMPORTACION_DESCARTADA' => ['periodo', 'importacion_id', 'motivo'],
        'BASE_REGISTRADA' => ['periodo', 'base_periodo_id', 'base_version', 'version_periodo', 'fuente_ref', 'documento_id', 'estado', 'socios_registrados'],
        'ABONO_REGISTRADO' => ['periodo', 'abono_id', 'movimiento_financiero_id', 'monto_clp', 'version_periodo'],
        'REGULARIZACION_REGISTRADA' => ['periodo', 'regularizacion_id', 'movimiento_financiero_id', 'monto_clp', 'version_periodo', 'tipo'],
        'CONCILIACION_CONFIRMADA' => ['periodo', 'version', 'estado', 'diferencia_global_clp', 'version_periodo', 'huella'],
        'REVERSO_REGISTRADO' => ['periodo', 'tipo', 'monto_clp', 'version_periodo', 'abono_id', 'regularizacion_id', 'movimiento_financiero_id'],
        'DOCUMENTO_DESCARGADO' => ['periodo', 'documento_id', 'tipo'],
    ];

    /**
     * @param  array<string, mixed>  $detalle
     * @return array<string, mixed>
     */
    public function paraBitacora(string $codigo, array $detalle): array
    {
        $permitidos = self::CAMPOS_PERMITIDOS[$codigo] ?? [];
        $base = [];
        foreach ($permitidos as $clave) {
            if (array_key_exists($clave, $detalle)) {
                $base[$clave] = $detalle[$clave];
            }
        }
        if (isset($detalle['socios']) && is_int($detalle['socios'])) {
            $base['socios_registrados'] = $detalle['socios'];
        }

        return $this->purgarSensibles($base);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function purgarSensibles(array $datos): array
    {
        foreach (['run', 'RUN', 'ip', 'IP', 'ruta_interna', 'sha256', 'sha256_archivo', 'cuenta', 'cuenta_id', 'archivo', 'contenido', 'password', 'token', 'nombre_original'] as $clave) {
            unset($datos[$clave]);
        }

        array_walk_recursive($datos, function (&$valor, $clave) {
            if (is_string($clave) && preg_match('/(run|sueldo|ip|ruta|cuenta|iban|token)/i', $clave)) {
                $valor = '[omitido]';
            }
        });

        if (isset($datos['contadores']) && is_array($datos['contadores'])) {
            unset($datos['contadores']['filas'], $datos['contadores']['incidencias']);
        }

        return $datos;
    }
}