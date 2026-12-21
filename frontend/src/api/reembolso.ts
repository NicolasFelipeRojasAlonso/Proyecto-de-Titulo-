import { apiFetch } from './client'
import type { EstadoSolicitud, Solicitud } from '../types'
import { md5Hex } from '../utils/md5'

export interface CupoSalud {
  anual: number
  utilizado: number
  disponible: number
  reservado?: number
  carencia_cumplida: boolean
  fecha_ingreso: string
}

export interface PrevisualizacionReembolso {
  anio_cupo: number
  gasto_admisible_clp: number
  tope_clp: number
  consumo_neto_clp: number
  reservado_clp: number
  disponible_clp: number
  monto_reservable_clp: number
  requiere_confirmacion_recorte: boolean
  recorte_rn07_clp: number
}

export interface CartolaResponse {
  anio: number
  anual: number
  utilizado: number
  disponible: number
  reservado?: number
  movimientos: {
    movimiento_id?: string
    fecha: string
    tipo: string
    medio: string
    referencia?: string
    monto: number
    saldo: number | null
    saldo_historico_etiqueta?: string | null
    folio?: string
    recepcion?: string
  }[]
}

export interface CartolaResumenM10 {
  data: {
    anio: number
    revision_cartola: string
    consultada_at: string
    salud: {
      estado: string
      anio_cupo: number
      tope_clp: number
      reservado_clp: number
      consumo_neto_clp: number
      disponible_clp: number
    }
    aportes?: {
      estado: string
      revision_cartola: string | null
    }
    ayudas?: {
      estado: string
      total_acreditado_clp: number
      anio: number
      revision_cartola: string
    }
  }
}

export interface CartolaAporteFila {
  periodo: string
  estado_cartola: 'PUBLICADO' | 'EN_REVISION' | 'SIN_PUBLICACION'
  estado_etiqueta: string
  monto_propio_clp: number | null
  monto_ultimo_publicado_clp: number | null
  estado_individual: string | null
  version_publicada: number | null
  publicado_at: string | null
  en_revision: boolean
}

export interface CartolaAportesResponse {
  data: CartolaAporteFila[]
  meta: {
    current_page: number
    per_page: number
    total: number
    revision_cartola: string
    estado: 'DISPONIBLE' | 'INTEGRACION_DESHABILITADA'
  }
}

export interface PoliticaSubsanacionPv10 {
  habilitada: boolean
  productiva_pendiente: boolean
  dias_ventana: number
  evidencia_declaracion_id: number
  campos_editables: string[]
}

interface ApiSolicitud {
  id: string
  socio?: string
  tipo: string
  fecha: string
  monto: number
  monto_aprobado?: number | null
  revision_expediente?: number
  ultima_observacion?: string | null
  estado: string
  prevision?: string
  beneficiario?: string
  saldo_disponible?: number
  documentos?: { nombre: string; tipo: string; tipo_requisito?: string }[]
  timeline?: { titulo: string; fecha: string; detalle?: string }[]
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

function diasDesde(iso: string): number {
  const base = new Date(`${iso}T12:00:00`)
  const hoy = new Date()
  hoy.setHours(12, 0, 0, 0)
  return Math.max(0, Math.floor((hoy.getTime() - base.getTime()) / 86400000))
}

export function mapSolicitud(item: ApiSolicitud): Solicitud {
  const timeline = item.timeline ?? []
  const referenciaFecha = timeline[0]?.fecha ?? item.fecha
  const monto =
    item.estado === 'pago_pendiente' || item.estado === 'pagada'
      ? (item.monto_aprobado ?? item.monto)
      : item.monto

  return {
    id: item.id,
    socio: item.socio ?? '—',
    tipo: item.tipo,
    fecha: item.fecha,
    diasPendientes: diasDesde(referenciaFecha),
    monto,
    revisionExpediente: item.revision_expediente,
    ultimaObservacion: item.ultima_observacion,
    estado: item.estado as EstadoSolicitud,
    propia: true,
    saldoDisponible: item.saldo_disponible ?? 0,
    prevision: item.prevision ?? '—',
    beneficiario: item.beneficiario ?? 'Socio',
    documentos: (item.documentos ?? []).map((d) => ({
      nombre: d.nombre,
      tipo: d.tipo === 'imagen' ? 'imagen' : 'pdf',
    })),
    validaciones: [],
    timeline,
  }
}

export async function fetchCupoSalud(): Promise<CupoSalud> {
  return apiFetch<CupoSalud>('/socio/cupo-salud')
}

export async function previsualizarReembolso(
  fechaPrestacion: string,
  montoSolicitado: number,
): Promise<PrevisualizacionReembolso> {
  const res = await apiFetch<{ data: PrevisualizacionReembolso }>('/socio/solicitudes/reembolso/previsualizar', {
    method: 'POST',
    body: JSON.stringify({ fecha_prestacion: fechaPrestacion, monto_solicitado: montoSolicitado }),
  })
  return res.data
}

export async function fetchMisSolicitudes(): Promise<Solicitud[]> {
  const res = await apiFetch<ResourceCollection<ApiSolicitud> | ApiSolicitud[]>('/socio/solicitudes')
  return unwrapList(res).map(mapSolicitud)
}

export async function fetchPoliticaSubsanacion(): Promise<PoliticaSubsanacionPv10> {
  const res = await apiFetch<{ data: PoliticaSubsanacionPv10 }>('/socio/solicitudes/reembolso/politica-subsanacion')
  return res.data
}

export async function reenviarSolicitudReembolso(
  folio: string,
  datos: {
    monto_solicitado: number
    revision_expediente_esperada: number
    evidencia_declaracion_id: number
    declaracion_subsanacion: boolean
    confirmar_recorte?: boolean
    disponible_esperado_clp?: number
  },
  archivos: Record<string, File>,
  idempotencyKey: string,
): Promise<Solicitud> {
  const body = new FormData()
  body.append('monto_solicitado', String(datos.monto_solicitado))
  body.append('revision_expediente_esperada', String(datos.revision_expediente_esperada))
  body.append('evidencia_declaracion_id', String(datos.evidencia_declaracion_id))
  body.append('declaracion_subsanacion', datos.declaracion_subsanacion ? '1' : '0')
  if (datos.confirmar_recorte) body.append('confirmar_recorte', '1')
  if (datos.disponible_esperado_clp !== undefined) {
    body.append('disponible_esperado_clp', String(datos.disponible_esperado_clp))
  }
  Object.entries(archivos).forEach(([requisito, file]) => {
    body.append(`documento_${md5Hex(requisito)}`, file)
  })
  const res = await apiFetch<{ data: ApiSolicitud } | ApiSolicitud>(
    `/socio/solicitudes/reembolso/${encodeURIComponent(folio)}/reenviar`,
    {
      method: 'POST',
      body,
      headers: { 'Idempotency-Key': idempotencyKey },
    },
  )
  return mapSolicitud(unwrapOne(res))
}

export async function crearSolicitudReembolso(
  datos: {
    tipo_prestacion: string
    fecha_prestacion: string
    monto_solicitado: number
    prevision: string
  },
  archivos: Record<string, File>,
  opciones?: { confirmarRecorte?: boolean; disponibleEsperadoClp?: number },
): Promise<Solicitud> {
  const body = new FormData()
  body.append('tipo_prestacion', datos.tipo_prestacion)
  body.append('fecha_prestacion', datos.fecha_prestacion)
  body.append('monto_solicitado', String(datos.monto_solicitado))
  body.append('prevision', datos.prevision)
  if (opciones?.confirmarRecorte) {
    body.append('confirmar_recorte', '1')
  }
  if (opciones?.disponibleEsperadoClp !== undefined) {
    body.append('disponible_esperado_clp', String(opciones.disponibleEsperadoClp))
  }
  Object.entries(archivos).forEach(([requisito, file]) => {
    body.append(`documento_${md5Hex(requisito)}`, file)
  })
  const res = await apiFetch<{ data: ApiSolicitud } | ApiSolicitud>('/socio/solicitudes/reembolso', {
    method: 'POST',
    body,
  })
  return mapSolicitud(unwrapOne(res))
}

export async function fetchCartola(anio?: number): Promise<CartolaResponse> {
  const q = anio ? `?anio=${anio}` : ''
  return apiFetch<CartolaResponse>(`/socio/cartola${q}`)
}

export async function fetchCartolaResumen(anio?: number): Promise<CartolaResumenM10> {
  const q = anio ? `?anio=${anio}` : ''
  return apiFetch<CartolaResumenM10>(`/socio/cartola/resumen${q}`)
}

export interface CartolaAyudaFila {
  movimiento_id: string
  concepto: string
  importe_clp: number
  fecha_efectiva: string
  estado_etiqueta: string
  folio_origen: string
}

export async function fetchCartolaAyudas(anio: number, page = 1): Promise<{
  data: CartolaAyudaFila[]
  meta: { total: number }
}> {
  return apiFetch(`/socio/cartola/movimientos?seccion=ayudas&anio=${anio}&page=${page}`)
}

export async function fetchCartolaAportes(params: {
  anio?: number
  mes?: number
  estado?: string
  page?: number
  per_page?: number
  revision_cartola?: string
}): Promise<CartolaAportesResponse> {
  const q = new URLSearchParams()
  q.set('anio', String(params.anio ?? new Date().getFullYear()))
  if (params.mes != null) q.set('mes', String(params.mes))
  if (params.estado) q.set('estado', params.estado)
  if (params.page != null) q.set('page', String(params.page))
  if (params.per_page != null) q.set('per_page', String(params.per_page))
  if (params.revision_cartola) q.set('revision_cartola', params.revision_cartola)
  return apiFetch<CartolaAportesResponse>(`/socio/cartola/aportes?${q.toString()}`)
}

export async function fetchSolicitudesDirectorio(): Promise<Solicitud[]> {
  const res = await apiFetch<ResourceCollection<ApiSolicitud> | ApiSolicitud[]>('/directorio/solicitudes')
  return unwrapList(res).map(mapSolicitud)
}

export async function fetchSolicitudDirectorio(folio: string): Promise<Solicitud> {
  const res = await apiFetch<{ data: ApiSolicitud } | ApiSolicitud>(`/directorio/solicitudes/${folio}`)
  return mapSolicitud(unwrapOne(res))
}

export async function observarSolicitud(folio: string, observacion: string): Promise<Solicitud> {
  const res = await apiFetch<{ data: ApiSolicitud } | ApiSolicitud>(`/directorio/solicitudes/${folio}/observar`, {
    method: 'POST',
    body: JSON.stringify({ observacion }),
  })
  return mapSolicitud(unwrapOne(res))
}

export async function rechazarSolicitud(folio: string, motivo: string): Promise<Solicitud> {
  const res = await apiFetch<{ data: ApiSolicitud } | ApiSolicitud>(`/directorio/solicitudes/${folio}/rechazar`, {
    method: 'POST',
    body: JSON.stringify({ motivo }),
  })
  return mapSolicitud(unwrapOne(res))
}

export async function aprobarSolicitud(folio: string): Promise<Solicitud> {
  const res = await apiFetch<{ data: ApiSolicitud } | ApiSolicitud>(`/directorio/solicitudes/${folio}/aprobar`, {
    method: 'POST',
  })
  return mapSolicitud(unwrapOne(res))
}

export async function registrarPagoSolicitud(
  folio: string,
  payload: { medio: 'cheque' | 'transferencia'; referencia: string; fecha_pago: string; monto: number },
): Promise<Solicitud> {
  const res = await apiFetch<{ data: ApiSolicitud } | ApiSolicitud>(`/directorio/solicitudes/${folio}/pago`, {
    method: 'POST',
    body: JSON.stringify(payload),
  })
  return mapSolicitud(unwrapOne(res))
}

/** Requisitos documentales alineados con el backend (ReglasReembolso). */
export const documentosPorTipo: Record<string, string[]> = {
  medicamentos: ['Receta médica', 'Boleta'],
  consulta: ['Boleta de atención', 'Comprobante de pago'],
  examenes: ['Orden médica', 'Boleta'],
  programa: ['Programa o presupuesto', 'Boleta'],
  otros: ['Boleta', 'Documento de respaldo'],
}