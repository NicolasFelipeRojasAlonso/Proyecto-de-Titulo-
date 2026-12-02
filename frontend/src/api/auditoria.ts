import { apiFetch } from './client'

export interface EventoAuditoriaResumen {
  event_id: string
  modulo: string
  accion: string
  resultado: string
  actor_user_id: number | null
  registrado_at: string
  correlacion_id: string
}

export interface EventoAuditoriaDetalle extends EventoAuditoriaResumen {
  productor: string
  operacion_id: string
  secuencia: number
  tipo_entidad: string | null
  entidad_id: string | null
  cambio: Record<string, unknown>
  evento_m11_ref: string | null
}

export interface AuditoriaListadoResponse {
  data: EventoAuditoriaResumen[]
  meta: { per_page: number; next_cursor: string | null; zona_horaria_filtro: string }
}

export interface AuditoriaDetalleResponse {
  data: EventoAuditoriaDetalle
}

export async function fetchEventosAuditoria(params: {
  fecha_desde?: string
  fecha_hasta?: string
  modulo?: string
  accion?: string
  cursor?: string
  per_page?: number
}): Promise<AuditoriaListadoResponse> {
  const q = new URLSearchParams()
  if (params.fecha_desde) q.set('fecha_desde', params.fecha_desde)
  if (params.fecha_hasta) q.set('fecha_hasta', params.fecha_hasta)
  if (params.modulo) q.set('modulo', params.modulo)
  if (params.accion) q.set('accion', params.accion)
  if (params.cursor) q.set('cursor', params.cursor)
  if (params.per_page) q.set('per_page', String(params.per_page))
  return apiFetch<AuditoriaListadoResponse>(`/directorio/auditoria/eventos?${q}`)
}

export async function fetchEventoAuditoria(id: string): Promise<AuditoriaDetalleResponse> {
  return apiFetch<AuditoriaDetalleResponse>(`/directorio/auditoria/eventos/${id}`)
}