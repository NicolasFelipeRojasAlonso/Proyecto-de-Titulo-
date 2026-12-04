import { apiFetch } from './client'

export interface SocioDirectorio {
  id: number
  nombre: string
  email?: string
  run: string
  estado: 'activo'
  grado?: string | null
  calidad_contractual?: string | null
  fecha_ingreso: string
  fecha_habilitacion_beneficios?: string | null
  unidad?: string | null
  prevision?: string | null
  cargas_count: number
  carencia_estado: 'vigente' | 'cumplida'
  carencia_cumplida: boolean
  incorporacion_folio?: string | null
  cargas?: { id?: number; nombre: string; run: string; estado: string; revision_identidad?: number }[]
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

export async function fetchSociosDirectorio(q?: string): Promise<SocioDirectorio[]> {
  const query = q?.trim() ? `?q=${encodeURIComponent(q.trim())}` : ''
  const res = await apiFetch<ResourceCollection<SocioDirectorio> | SocioDirectorio[]>(`/directorio/socios${query}`)
  return unwrapList(res)
}

export async function fetchSocioDirectorio(id: number): Promise<SocioDirectorio> {
  const res = await apiFetch<{ data: SocioDirectorio } | SocioDirectorio>(`/directorio/socios/${id}`)
  return unwrapOne(res)
}