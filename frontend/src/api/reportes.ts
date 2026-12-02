import { apiBase, apiFetch, ApiError, getToken } from './client'

export interface ReporteCartolaEstado {
  data: {
    reporte_id: string
    tipo: string
    estado: string
    estado_etiqueta: string
    resultado_codigo: string | null
    descarga_disponible: boolean
    anio?: number
    secciones?: string[]
  }
}

export async function solicitarCartolaSocio(payload: {
  anio: number
  secciones: string[]
  revision_cartola?: string
  revision_cartola_aportes?: string
  mes?: number
}, idempotencyKey: string): Promise<ReporteCartolaEstado> {
  return apiFetch<ReporteCartolaEstado>('/socio/reportes', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'Idempotency-Key': idempotencyKey,
    },
    body: JSON.stringify({
      tipo: 'CARTOLA_SOCIO',
      ...payload,
    }),
  })
}

export async function consultarReporteSocio(reporteId: string): Promise<ReporteCartolaEstado> {
  return apiFetch<ReporteCartolaEstado>(`/socio/reportes/${reporteId}`)
}

export async function descargarReporteSocio(reporteId: string, nombre: string): Promise<void> {
  const token = getToken()
  const res = await fetch(`${apiBase()}/socio/reportes/${reporteId}/descarga`, {
    headers: token ? { Authorization: `Bearer ${token}` } : {},
  })
  if (!res.ok) {
    let code: string | undefined
    try {
      const json = (await res.json()) as { code?: string; message?: string }
      code = json.code
      throw new ApiError(json.message ?? 'Error', res.status, code)
    } catch (e) {
      if (e instanceof ApiError) throw e
      throw new ApiError('Error al descargar', res.status)
    }
  }
  const blob = await res.blob()
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = nombre
  a.click()
  URL.revokeObjectURL(url)
}