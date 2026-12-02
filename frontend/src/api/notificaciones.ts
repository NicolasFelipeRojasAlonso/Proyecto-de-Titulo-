import { apiFetch } from './client'

export interface NotificacionSocio {
  id: string
  titulo: string
  creada_at: string
  leida_at: string | null
  destino: {
    ruta: string
    ref: string
    path: string | null
    disponible: boolean
  }
}

export async function fetchNotificaciones(leida?: boolean) {
  const q = leida === undefined ? '' : `?leida=${leida ? 'true' : 'false'}`
  return apiFetch<{ data: NotificacionSocio[]; meta: { sin_leer: number } }>(`/socio/notificaciones${q}`)
}

export async function marcarNotificacionLeida(id: string) {
  return apiFetch<{ data: NotificacionSocio; meta: { sin_leer: number } }>(`/socio/notificaciones/${id}/lectura`, {
    method: 'PATCH',
  })
}

export async function marcarTodasNotificacionesLeidas(idempotencyKey: string) {
  return apiFetch<{ data: { marcadas: number }; meta: { sin_leer: number } }>('/socio/notificaciones/lecturas', {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
  })
}