import { apiFetch, ApiError } from './client'

export { ApiError }

export interface OrdenPagoItem {
  orden_id: number
  entrega_id: number
  folio_origen: string
  concepto: string
  importe_clp: number
  revision: number
  estado: string
  liquidacion_partida_id?: number | null
  liquidacion_id?: number | null
  movimiento_financiero_id?: number | null
  socio: { id: number; nombre?: string; run?: string }
}

export interface EntregaPendiente {
  entrega_id: number
  beneficio_solicitud_id: number | null
  liquidacion_partida_id?: number | null
  origen_modulo?: string | null
  importe_clp: number
  origen_folio: string | null
  estado: string
}

export async function listarEntregasPendientes(): Promise<{ data: EntregaPendiente[] }> {
  return apiFetch('/directorio/finanzas/entregas/pendientes')
}

export async function listarOrdenesPago(
  page = 1,
  perPage = 50,
): Promise<{ data: OrdenPagoItem[]; meta: Record<string, unknown> }> {
  return apiFetch(`/directorio/finanzas/ordenes?page=${page}&per_page=${perPage}`)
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

export interface FinanzasMovimientoSaludFila {
  movimiento_id: number
  fecha_efectiva: string
  referencia: string
  importe_clp: number
  socio_nombre?: string
  solicitud_folio?: string
  estado_rectificacion: string
  puede_rectificar: boolean
}

export interface FinanzasMovimientoSaludDetalle {
  movimiento: {
    movimiento_id: number
    fecha_efectiva: string
    referencia: string
    importe_clp: number
    estado_rectificacion: string
  }
  pago_original: {
    folio: string
    socio_nombre?: string
    fecha_pago: string
    referencia: string
    importe_clp: number
  } | null
  versiones: {
    revision_expediente: number
    revision_financiera: number
    solicitud_folio: string
    estado_solicitud: string
  } | null
  contramovimiento: {
    movimiento_id: number
    fecha_efectiva: string
    referencia: string
    importe_clp: number
    movimiento_original_id: number
  } | null
  rectificacion: {
    causal: string
    motivo: string
    fecha_efectiva: string
    restituyo_cupo: boolean
  } | null
  efecto_esperado: {
    anio_cupo: number | null
    caja_ingreso_clp: number
    consumo_neto_actual_clp: number | null
    disponible_actual_clp: number | null
    por_causal: {
      causal: string
      etiqueta: string
      restituye_cupo: boolean
      consumo_neto_tras_clp: number | null
      disponible_tras_clp: number | null
    }[]
  }
  documentos_respaldo: { documento_id: number; etiqueta: string }[]
  acciones: { rectificar: boolean }
}

export async function listarMovimientosFinanzas(page = 1): Promise<{
  data: FinanzasMovimientoSaludFila[]
  meta: { page: number; per_page: number; total: number }
}> {
  return apiFetch(`/directorio/finanzas/movimientos?page=${page}`)
}

export async function detalleMovimientoFinanzas(movimientoId: number): Promise<{ data: FinanzasMovimientoSaludDetalle }> {
  return apiFetch(`/directorio/finanzas/movimientos/${movimientoId}`)
}

export async function rectificarReembolsoSalud(
  movimientoId: number,
  payload: {
    solicitud_folio: string
    version_expediente_esperada: number
    version_financiera_esperada: number
    causal: string
    motivo: string
    documento_id: number
    fecha_efectiva: string
  },
  idempotencyKey: string,
): Promise<{ data: Record<string, unknown> }> {
  return apiFetch(`/directorio/finanzas/movimientos/${movimientoId}/rectificaciones`, {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(payload),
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