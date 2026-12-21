import { ApiError } from '../api/client'
import {
  registrarOrdenPago,
  type OrdenPagoItem,
} from '../api/finanzasDirectorio'
import {
  claveIdempotenciaCargaComprobante,
  MAX_COMPROBANTE_BYTES,
  reiniciarClaveIdempotenciaCargaComprobante,
  subirComprobanteFinanciero,
} from '../api/aportes'
import { CUENTA_OPERATIVA_ID } from './finanzasEtiquetas'

export type ResultadoLineaRegistro =
  | { orden_id: number; resultado: 'registrada'; orden: OrdenPagoItem }
  | { orden_id: number; resultado: 'repetida'; orden: OrdenPagoItem; mensaje: string }
  | { orden_id: number; resultado: 'fallida'; mensaje: string }
  | { orden_id: number; resultado: 'pendiente'; mensaje: string }

export interface PayloadRegistroOrden {
  revision_esperada: number
  cuenta_id: number
  referencia_pago: string
  fecha_pago_efectiva: string
  comprobante_documento_id: number
}

export function periodoDesdeFechaPago(fecha: string): string {
  return fecha.slice(0, 7)
}

export function extensionComprobantePermitida(nombre: string): boolean {
  const ext = nombre.split('.').pop()?.toLowerCase() ?? ''
  return ['pdf', 'jpg', 'jpeg', 'png'].includes(ext)
}

export async function cargarComprobantePago(
  fechaPago: string,
  archivo: File,
): Promise<{ documento_id: number; nombre: string }> {
  if (!extensionComprobantePermitida(archivo.name)) {
    throw new Error('Solo PDF, JPG o PNG.')
  }
  if (archivo.size > MAX_COMPROBANTE_BYTES) {
    throw new Error('El archivo supera 2 MiB.')
  }
  const periodo = periodoDesdeFechaPago(fechaPago)
  const idempotencyKey = claveIdempotenciaCargaComprobante(periodo, 'COMPROBANTE_ABONO', archivo)
  const subido = await subirComprobanteFinanciero(periodo, 'COMPROBANTE_ABONO', archivo, idempotencyKey)
  reiniciarClaveIdempotenciaCargaComprobante(periodo, 'COMPROBANTE_ABONO', archivo)
  return { documento_id: subido.documento_id, nombre: subido.nombre_original }
}

function claveRegistroOrden(ordenId: number): string {
  const almacen = `fin-reg-orden-${ordenId}`
  const prev = sessionStorage.getItem(almacen)
  if (prev) return prev
  const nuevo = `ui-reg-${ordenId}-${crypto.randomUUID()}`
  sessionStorage.setItem(almacen, nuevo)
  return nuevo
}

export function reiniciarClaveRegistroOrden(ordenId: number): void {
  sessionStorage.removeItem(`fin-reg-orden-${ordenId}`)
}

export async function ejecutarRegistroOrden(
  orden: OrdenPagoItem,
  payload: PayloadRegistroOrden,
): Promise<ResultadoLineaRegistro> {
  if (orden.estado === 'PAGADO_ACREDITADO') {
    return {
      orden_id: orden.orden_id,
      resultado: 'repetida',
      orden,
      mensaje: 'La orden ya estaba pagada y acreditada.',
    }
  }
  if (orden.estado !== 'LISTA_PAGO') {
    return {
      orden_id: orden.orden_id,
      resultado: 'fallida',
      mensaje: 'La orden no está lista para pago.',
    }
  }
  const referencia = payload.referencia_pago.trim()
  if (referencia.length < 3) {
    return { orden_id: orden.orden_id, resultado: 'pendiente', mensaje: 'Referencia mínimo 3 caracteres.' }
  }
  if (!payload.comprobante_documento_id) {
    return { orden_id: orden.orden_id, resultado: 'pendiente', mensaje: 'Adjunte comprobante de transferencia.' }
  }

  const clave = claveRegistroOrden(orden.orden_id)
  try {
    const res = await registrarOrdenPago(
      orden.orden_id,
      {
        revision_esperada: orden.revision,
        cuenta_id: payload.cuenta_id || CUENTA_OPERATIVA_ID,
        referencia_pago: referencia,
        fecha_pago_efectiva: payload.fecha_pago_efectiva,
        comprobante_documento_id: payload.comprobante_documento_id,
      },
      clave,
    )
    const actualizada = res.data
    reiniciarClaveRegistroOrden(orden.orden_id)
    const yaTeniaEgreso = orden.movimiento_financiero_id != null
    if (actualizada.estado === 'PAGADO_ACREDITADO' && yaTeniaEgreso) {
      return {
        orden_id: orden.orden_id,
        resultado: 'repetida',
        orden: actualizada,
        mensaje: 'Pago ya registrado (sin duplicar egreso).',
      }
    }
    return { orden_id: orden.orden_id, resultado: 'registrada', orden: actualizada }
  } catch (err) {
    if (err instanceof ApiError && err.status === 409) {
      reiniciarClaveRegistroOrden(orden.orden_id)
      return {
        orden_id: orden.orden_id,
        resultado: 'pendiente',
        mensaje: err.message || 'Conflicto de versión; actualice la bandeja e intente de nuevo.',
      }
    }
    const mensaje = err instanceof ApiError ? err.message : 'No se pudo registrar el pago.'
    return { orden_id: orden.orden_id, resultado: 'fallida', mensaje }
  }
}