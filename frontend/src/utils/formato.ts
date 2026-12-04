import type { EstadoAporte, EstadoSocio, EstadoSolicitud, Tono } from '../types'

export function clp(valor: number): string {
  return new Intl.NumberFormat('es-CL', {
    style: 'currency',
    currency: 'CLP',
    maximumFractionDigits: 0,
  }).format(valor)
}

export function fechaCorta(iso: string): string {
  const fecha = iso.includes('T') ? new Date(iso) : new Date(`${iso}T12:00:00`)
  return new Intl.DateTimeFormat('es-CL', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  }).format(fecha)
}

export function hoyISO(): string {
  const ahora = new Date()
  const mes = String(ahora.getMonth() + 1).padStart(2, '0')
  const dia = String(ahora.getDate()).padStart(2, '0')
  return `${ahora.getFullYear()}-${mes}-${dia}`
}

export function isoDiasAtras(dias: number): string {
  const fecha = new Date()
  fecha.setDate(fecha.getDate() - dias)
  const mes = String(fecha.getMonth() + 1).padStart(2, '0')
  const dia = String(fecha.getDate()).padStart(2, '0')
  return `${fecha.getFullYear()}-${mes}-${dia}`
}

const etiquetasSolicitud: Record<EstadoSolicitud, string> = {
  pendiente: 'Pendiente',
  en_revision: 'En revisión',
  observada: 'Observada',
  aprobada: 'Aprobada',
  pago_pendiente: 'Pago pendiente',
  pagada: 'Pagada',
  rechazada: 'Rechazada',
}

export function etiquetaSolicitud(estado: EstadoSolicitud): string {
  return etiquetasSolicitud[estado]
}

export function tonoSolicitud(estado: EstadoSolicitud): Tono {
  if (estado === 'pagada' || estado === 'aprobada') return 'agro'
  if (estado === 'pendiente' || estado === 'en_revision') return 'naturaleza'
  if (estado === 'observada' || estado === 'pago_pendiente') return 'energia'
  return 'tradicion'
}

export function etiquetaSocio(estado: EstadoSocio): string {
  if (estado === 'activo') return 'Activo'
  if (estado === 'pendiente') return 'Pendiente'
  return 'Inactivo'
}

export function tonoSocio(estado: EstadoSocio): Tono {
  if (estado === 'activo') return 'agro'
  if (estado === 'pendiente') return 'energia'
  return 'neutral'
}

export function etiquetaAporte(estado: EstadoAporte): string {
  if (estado === 'al_dia') return 'Al día'
  if (estado === 'pendiente') return 'Pendiente'
  return 'Atraso'
}

export function tonoAporte(estado: EstadoAporte): Tono {
  if (estado === 'al_dia') return 'agro'
  if (estado === 'pendiente') return 'naturaleza'
  return 'energia'
}

export type Urgencia = 'normal' | 'advertencia' | 'critico'

export function urgenciaDias(dias: number): Urgencia {
  if (dias >= 30) return 'critico'
  if (dias >= 16) return 'advertencia'
  return 'normal'
}

export function etiquetaUrgencia(dias: number): string {
  const nivel = urgenciaDias(dias)
  if (nivel === 'critico') return 'Crítico'
  if (nivel === 'advertencia') return 'Advertencia'
  return 'Normal'
}

export function solicitudAbierta(estado: EstadoSolicitud): boolean {
  return estado !== 'pagada' && estado !== 'rechazada'
}
