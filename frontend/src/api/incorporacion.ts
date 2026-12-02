import { apiFetch } from './client'

export type EstadoIncorporacion = 'pendiente' | 'aprobada' | 'rechazada'

export interface CargaIncorporacion {
  nombre: string
  run: string
}

export interface Incorporacion {
  id: string
  nombre: string
  run: string
  grado: string
  calidad_contractual: string
  acepta_descuento_4: boolean
  estado: EstadoIncorporacion
  fecha: string
  fecha_solicitud?: string
  fecha_resolucion_sesion?: string | null
  observacion_resolucion?: string | null
  cargas: CargaIncorporacion[]
  timeline: { titulo: string; fecha: string; detalle?: string }[]
  advertencia_periodo?: string | null
  socio?: {
    fecha_ingreso: string
    fecha_habilitacion_beneficios: string
    carencia_cumplida: boolean
  } | null
}

interface ResourceCollection<T> {
  data: T[]
}

function unwrapList<T>(payload: ResourceCollection<T> | T[]): T[] {
  if (Array.isArray(payload)) return payload
  return payload.data ?? []
}

function unwrapOne<T>(payload: { data: T } | T): T {
  if (payload && typeof payload === 'object' && 'data' in payload) {
    return (payload as { data: T }).data
  }
  return payload as T
}

export interface EstadoIncorporacionSocio {
  solicitud: Incorporacion | null
  puede_solicitar: boolean
  advertencia_periodo?: string | null
}

export async function fetchEstadoIncorporacion(): Promise<EstadoIncorporacionSocio> {
  return apiFetch<EstadoIncorporacionSocio>('/socio/incorporacion')
}

export async function enviarSolicitudIncorporacion(payload: {
  nombre: string
  run: string
  grado: string
  calidad_contractual: 'planta' | 'contrata'
  acepta_descuento_4: boolean
  cargas: CargaIncorporacion[]
}): Promise<Incorporacion> {
  const res = await apiFetch<{ data: Incorporacion } | Incorporacion>('/socio/incorporacion', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
  return unwrapOne(res)
}

export async function fetchIncorporacionesDirectorio(): Promise<Incorporacion[]> {
  const res = await apiFetch<ResourceCollection<Incorporacion> | Incorporacion[]>('/directorio/incorporaciones')
  return unwrapList(res)
}

export async function fetchIncorporacionDirectorio(folio: string): Promise<Incorporacion> {
  const res = await apiFetch<{ data: Incorporacion } | Incorporacion>(`/directorio/incorporaciones/${folio}`)
  return unwrapOne(res)
}

export async function aprobarIncorporacion(
  folio: string,
  payload?: { observacion?: string; fecha_efectiva?: string },
): Promise<Incorporacion> {
  const res = await apiFetch<{ data: Incorporacion } | Incorporacion>(`/directorio/incorporaciones/${folio}/aprobar`, {
    method: 'POST',
    body: JSON.stringify({
      observacion: payload?.observacion ?? null,
      fecha_efectiva: payload?.fecha_efectiva ?? null,
    }),
  })
  return unwrapOne(res)
}

export async function rechazarIncorporacion(folio: string, causal: string): Promise<Incorporacion> {
  const res = await apiFetch<{ data: Incorporacion } | Incorporacion>(`/directorio/incorporaciones/${folio}/rechazar`, {
    method: 'POST',
    body: JSON.stringify({ causal }),
  })
  return unwrapOne(res)
}

export interface CargaFamiliarSocio {
  nombre: string
  run: string
  estado: string
}

export async function fetchCargasFamiliares(): Promise<CargaFamiliarSocio[]> {
  const res = await apiFetch<{ cargas: CargaFamiliarSocio[] }>('/socio/cargas-familiares')
  return res.cargas
}