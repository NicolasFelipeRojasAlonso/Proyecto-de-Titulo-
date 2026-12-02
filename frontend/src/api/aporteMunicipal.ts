import { apiFetch } from './client'

export interface PadronAporte {
  id: number
  anio_presupuestario: number
  fecha_corte: string
  estado: string
  version: number
  fuente_tipo: string | null
  fuente_ref: string | null
  cantidad_socios: number
  requiere_fuente_demostracion: boolean
  evidencia_m02_completa: boolean
  es_sintetico: boolean
  formula_referencia: string
  miembros?: Array<{
    socio_id: number
    identificacion_historica: string
    fecha_ingreso_ref: string
    fecha_cese_ref: string | null
  }>
}

export interface SimulacionAporte {
  calculo_id: number
  padron_id: number
  anio_presupuestario: number
  fecha_corte: string
  cantidad_socios: number
  factor_utm: string
  valor_utm: string
  total_utm: string
  monto_calculado: string
  mes_referencia_utm: string
  estado: string
  es_simulacion: boolean
  utm_sintetica: boolean
  etiqueta_sintetica: string
}

export const ANIO_DEMO_M08 = 2027
export const EVIDENCIA_PADRON_M08 = 100
export const FUENTE_DEMOSTRACION_M08 = 8100
export const IMPORTE_DEMO_CLP = 15_120_000

export async function fetchPadronAporte(anio: number) {
  return apiFetch<{ data: PadronAporte | null; meta?: { fecha_corte_esperada: string } }>(
    `/directorio/padrones-aporte/${anio}`,
  )
}

export async function generarPadronAporte(anio: number) {
  return apiFetch<{ data: PadronAporte }>('/directorio/padrones-aporte', {
    method: 'POST',
    body: JSON.stringify({ anio_presupuestario: anio }),
  })
}

export async function confirmarPadronAporte(
  padronId: number,
  evidenciaActaId: number,
  idempotencyKey: string,
  fuenteDemostracionId?: number,
) {
  return apiFetch<{ data: PadronAporte }>(`/directorio/padrones-aporte/${padronId}/confirmar`, {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify({
      evidencia_acta_id: evidenciaActaId,
      fuente_certificada_demostracion_id: fuenteDemostracionId,
    }),
  })
}

export async function simularAporteMunicipal(padronId: number, mes: string, valorUtm: string) {
  return apiFetch<{ data: SimulacionAporte }>('/directorio/aportes-municipales/calcular', {
    method: 'POST',
    body: JSON.stringify({
      padron_id: padronId,
      mes_referencia_utm: mes,
      valor_utm: valorUtm,
    }),
  })
}