import { apiFetch } from './client'

export type NotificacionDirectorio = {
  id: string
  titulo: string
  codigo_evento: string
  creada_at: string
  leida_at: string | null
  destino: { ruta: string; ref: string; path: string | null; disponible: boolean }
}

export function fetchNotificacionesDirectorio() {
  return apiFetch<{ data: NotificacionDirectorio[]; meta: { sin_leer: number } }>('/directorio/notificaciones')
}