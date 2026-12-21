import { apiFetch } from './client'
import type { CartolaAportesResponse, CartolaResumenM10 } from './reembolso'

export async function fetchCartolaDirectorioResumen(socioId: number, anio: number): Promise<CartolaResumenM10['data']> {
  const res = await apiFetch<CartolaResumenM10>(`/directorio/socios/${socioId}/cartola/resumen?anio=${anio}`)
  return res.data
}

export async function fetchCartolaDirectorioMovimientos(
  socioId: number,
  params: {
    anio: number
    seccion?: 'salud' | 'ayudas'
    mes?: number
    bono_orden_id?: number
    page?: number
    per_page?: number
  },
) {
  const q = new URLSearchParams()
  q.set('anio', String(params.anio))
  q.set('seccion', params.seccion ?? 'salud')
  if (params.mes != null) q.set('mes', String(params.mes))
  if (params.bono_orden_id != null) q.set('bono_orden_id', String(params.bono_orden_id))
  if (params.page != null) q.set('page', String(params.page))
  if (params.per_page != null) q.set('per_page', String(params.per_page))
  return apiFetch<{ data: unknown[]; meta: { total: number } }>(
    `/directorio/socios/${socioId}/cartola/movimientos?${q.toString()}`,
  )
}

export async function fetchCartolaDirectorioAportes(
  socioId: number,
  params: { anio: number; mes?: number; revision_cartola?: string; page?: number },
): Promise<CartolaAportesResponse> {
  const q = new URLSearchParams()
  q.set('anio', String(params.anio))
  if (params.mes != null) q.set('mes', String(params.mes))
  if (params.revision_cartola) q.set('revision_cartola', params.revision_cartola)
  if (params.page != null) q.set('page', String(params.page))
  return apiFetch<CartolaAportesResponse>(`/directorio/socios/${socioId}/cartola/aportes?${q.toString()}`)
}