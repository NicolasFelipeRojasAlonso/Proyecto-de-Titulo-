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

export interface AporteMunicipal {
  id: number
  padron_id: number
  anio_presupuestario: number
  version: number
  estado: string
  monto_calculado_clp: number
  total_recibido_clp: number
  diferencia_clp: number
  diferencia_informativa: boolean
  mes_referencia_utm?: string
  valor_utm?: string
  transferencias?: Array<{
    id: number
    monto_clp: number
    referencia: string
    fecha_transferencia: string
  }>
}

export const DOC_TRANSFERENCIA_1 = 8201
export const DOC_TRANSFERENCIA_2 = 8202
export const CUENTA_DEMO_ID = 1

export async function listarAportesMunicipales(page = 1) {
  return apiFetch<{ data: AporteMunicipal[]; meta: { total: number } }>(
    `/directorio/aportes-municipales?page=${page}`,
  )
}

export async function fetchAporteMunicipal(id: number) {
  return apiFetch<{ data: AporteMunicipal }>(`/directorio/aportes-municipales/${id}`)
}

export async function guardarAporteMunicipal(padronId: number, mes: string, valorUtm: string) {
  return apiFetch<{ data: AporteMunicipal }>('/directorio/aportes-municipales', {
    method: 'POST',
    body: JSON.stringify({
      padron_id: padronId,
      mes_referencia_utm: mes,
      valor_utm: valorUtm,
    }),
  })
}

export async function confirmarAporteMunicipal(
  aporteId: number,
  version: number,
  evidenciaActaId: number,
  idempotencyKey: string,
) {
  return apiFetch<{ data: AporteMunicipal }>(`/directorio/aportes-municipales/${aporteId}/confirmar`, {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify({ evidencia_acta_id: evidenciaActaId, version }),
  })
}

export async function registrarTransferenciaMunicipal(
  aporteId: number,
  payload: {
    cuenta_id: number
    medio: string
    fecha_efectiva: string
    monto_clp: number
    referencia: string
    documento_id: number
  },
  idempotencyKey: string,
) {
  return apiFetch<{ data: { total_recibido_clp: number; monto_calculado_clp: number } }>(
    `/directorio/aportes-municipales/${aporteId}/transferencias`,
    {
      method: 'POST',
      headers: { 'Idempotency-Key': idempotencyKey },
      body: JSON.stringify(payload),
    },
  )
}