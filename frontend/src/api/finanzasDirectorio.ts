import { apiFetch } from './client'

export interface OrdenPagoItem {
  orden_id: number
  entrega_id: number
  folio_origen: string
  concepto: string
  importe_clp: number
  revision: number
  estado: string
  socio: { id: number; nombre?: string; run?: string }
}

export interface EntregaPendiente {
  entrega_id: number
  beneficio_solicitud_id: number
  importe_clp: number
  origen_folio: string | null
  estado: string
}

export async function listarEntregasPendientes(): Promise<{ data: EntregaPendiente[] }> {
  return apiFetch('/directorio/finanzas/entregas/pendientes')
}

export async function listarOrdenesPago(page = 1): Promise<{ data: OrdenPagoItem[]; meta: Record<string, unknown> }> {
  return apiFetch(`/directorio/finanzas/ordenes?page=${page}`)
}

export async function recibirEntregaBeneficio(entregaId: number, idempotencyKey: string): Promise<{ data: OrdenPagoItem }> {
  return apiFetch(`/directorio/finanzas/entregas/${entregaId}/recibir`, {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: '{}',
  })
}

export async function visarOrdenPago(ordenId: number, revisionEsperada: number, idempotencyKey: string): Promise<{ data: OrdenPagoItem }> {
  return apiFetch(`/directorio/finanzas/ordenes/${ordenId}/visar`, {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify({ revision_esperada: revisionEsperada }),
  })
}

export async function registrarOrdenPago(
  ordenId: number,
  payload: {
    revision_esperada: number
    cuenta_id: number
    referencia_pago: string
    fecha_pago_efectiva: string
    comprobante_documento_id: number
  },
  idempotencyKey: string,
): Promise<{ data: OrdenPagoItem }> {
  return apiFetch(`/directorio/finanzas/ordenes/${ordenId}/registrar`, {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(payload),
  })
}