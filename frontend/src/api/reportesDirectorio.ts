import { apiFetch } from './client'

export interface ReporteDirectorioEstado {
  reporte_id: string
  tipo: string
  estado: string
  estado_etiqueta?: string
  descarga_disponible?: boolean
  anio?: number
  socio_id?: number
}

export async function solicitarCartolaDirectorio(
  socioId: number,
  payload: {
    tipo: string
    anio: number
    secciones: string[]
    revision_cartola?: string
    revision_cartola_aportes?: string
    revision_cartola_ayudas?: string
    mes?: number
    bono_orden_id?: number
  },
  idempotencyKey: string,
): Promise<ReporteDirectorioEstado> {
  const res = await apiFetch<{ data: ReporteDirectorioEstado }>(
    `/directorio/socios/${socioId}/reportes/cartola`,
    {
      method: 'POST',
      body: JSON.stringify(payload),
      headers: { 'Idempotency-Key': idempotencyKey, 'Content-Type': 'application/json' },
    },
  )
  return res.data
}

export async function consultarReporteDirectorio(reporteId: string): Promise<ReporteDirectorioEstado> {
  const res = await apiFetch<{ data: ReporteDirectorioEstado }>(`/directorio/reportes/${reporteId}`)
  return res.data
}

export async function exportarCartolaDirectorioConEspera(
  socioId: number,
  payload: {
    tipo: string
    anio: number
    secciones: string[]
    revision_cartola?: string
    revision_cartola_aportes?: string
    revision_cartola_ayudas?: string
    mes?: number
    bono_orden_id?: number
  },
  idempotencyKey: string,
): Promise<string> {
  const creado = await solicitarCartolaDirectorio(socioId, payload, idempotencyKey)
  let reporteId = creado.reporte_id
  if (creado.estado !== 'LISTO' || !creado.descarga_disponible) {
    for (let i = 0; i < 30; i++) {
      const poll = await consultarReporteDirectorio(reporteId)
      if (poll.estado === 'LISTO' && poll.descarga_disponible) break
      await new Promise((r) => setTimeout(r, 200))
    }
    const final = await consultarReporteDirectorio(reporteId)
    if (final.estado !== 'LISTO' || !final.descarga_disponible) {
      throw new Error('El archivo aún no está listo.')
    }
  }
  await descargarReporteDirectorio(reporteId)
  return reporteId
}

export async function descargarReporteDirectorio(reporteId: string): Promise<void> {
  const token = localStorage.getItem('bienestar_token')
  const base = import.meta.env.VITE_API_BASE ?? '/api'
  const res = await fetch(`${base}/directorio/reportes/${reporteId}/descarga`, {
    headers: { Authorization: token ? `Bearer ${token}` : '' },
  })
  if (!res.ok) throw new Error(`descarga ${res.status}`)
  const blob = await res.blob()
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = `cartola-${reporteId}.xlsx`
  a.click()
  URL.revokeObjectURL(url)
}