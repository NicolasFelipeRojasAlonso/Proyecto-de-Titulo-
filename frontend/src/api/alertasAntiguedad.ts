import { apiFetch } from './client'

export interface FilaAntiguedad {
  tipo: string
  folio: string
  estado: string
  dias_pendientes: number | null
  antiguedad_disponible: boolean
  nivel: string | null
  nivel_texto: string
  destino: { ruta: string; ref: string; path: string }
}

export async function fetchBandejaAntiguedad(params: {
  tipo?: string
  estado?: string
  nivel?: string
  page?: number
}) {
  const q = new URLSearchParams()
  if (params.tipo) q.set('tipo', params.tipo)
  if (params.estado) q.set('estado', params.estado)
  if (params.nivel) q.set('nivel', params.nivel)
  if (params.page) q.set('page', String(params.page))
  return apiFetch<{ data: FilaAntiguedad[]; meta: { total_expedientes: number; politica_antiguedad_vigente: boolean } }>(
    `/directorio/alertas/antiguedad?${q.toString()}`,
  )
}