import { apiFetch } from './client'

export type ReglaResumen = {
  regla_id: number
  codigo: string
  clase: string
  estado_efectivo: string
  borrador_version_id: number | null
  version_vigente_numero: number | null
  fecha_programada_desde: string | null
}

export type SimulacionRespuesta = {
  modo: string
  fecha_evaluacion: string
  calculo: {
    base_clp: number
    tasa_pct: string
    importe_exacto_clp: string
    importe_redondeado_clp: number
    code?: string
  } | null
  motivos: string[]
}

export async function fetchReglasConfiguracion(params?: { clase?: string; fecha_referencia?: string }) {
  const q = new URLSearchParams()
  if (params?.clase) q.set('clase', params.clase)
  if (params?.fecha_referencia) q.set('fecha_referencia', params.fecha_referencia)
  const s = q.toString()

  return apiFetch<{ data: ReglaResumen[]; meta: { fecha_referencia: string } }>(
    `/directorio/configuracion/reglas${s ? `?${s}` : ''}`,
  )
}

export async function crearReglaConfiguracion(body: { codigo: string; clase: string; esquema_codigo: string }) {
  return apiFetch<{ data: { regla_id: number } }>('/directorio/configuracion/reglas', {
    method: 'POST',
    body: JSON.stringify(body),
  })
}

export async function crearBorradorConfiguracion(reglaId: number) {
  return apiFetch<{
    data: { version_id: number; revision: number; datos: Record<string, unknown> }
  }>(`/directorio/configuracion/reglas/${reglaId}/versiones`, { method: 'POST', body: '{}' })
}

export async function simularConfiguracion(reglaId: number, versionId: number, fecha_evaluacion?: string) {
  return apiFetch<{ data: SimulacionRespuesta }>(
    `/directorio/configuracion/reglas/${reglaId}/versiones/${versionId}/simular`,
    {
      method: 'POST',
      body: JSON.stringify({ fecha_evaluacion }),
    },
  )
}

export async function programarCierreConfiguracion(
  reglaId: number,
  body: {
    revision_agenda_esperada: number
    fecha_desde: string
    causal: string
    evidencia_id?: number
  },
  idempotencyKey: string,
) {
  return apiFetch<{ data: { programacion_id: number; estado_efectivo: string; revision_agenda: number } }>(
    `/directorio/configuracion/reglas/${reglaId}/cierres`,
    {
      method: 'POST',
      headers: { 'Idempotency-Key': idempotencyKey },
      body: JSON.stringify(body),
    },
  )
}

export async function fetchReglaDetalle(reglaId: number, fecha_referencia?: string) {
  const q = fecha_referencia ? `?fecha_referencia=${encodeURIComponent(fecha_referencia)}` : ''

  return apiFetch<{
    data: ReglaResumen & { revision_agenda: number; programaciones: Array<{ programacion_id: number; tipo: string; fecha_desde: string }> }
  }>(`/directorio/configuracion/reglas/${reglaId}${q}`)
}

export async function publicarConfiguracion(
  reglaId: number,
  versionId: number,
  body: {
    revision_esperada: number
    revision_agenda_esperada: number
    fecha_desde: string
    fuente_ref: string
    motivo: string
    evidencia_id?: number
  },
  idempotencyKey: string,
) {
  return apiFetch<{ data: { estado_efectivo: string; programacion_id: number } }>(
    `/directorio/configuracion/reglas/${reglaId}/versiones/${versionId}/publicar`,
    {
      method: 'POST',
      headers: { 'Idempotency-Key': idempotencyKey },
      body: JSON.stringify(body),
    },
  )
}