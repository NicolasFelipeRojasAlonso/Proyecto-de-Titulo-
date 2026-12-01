import { apiBase, ApiError, apiFetch, getToken } from './client'

export const PERFIL_NOMINA_SYNTH = {
  codigo: 'PERALILLO_RRHH_SYNTH',
  version: 1,
} as const

export const MAX_NOMINA_BYTES = 5 * 1024 * 1024

export type EstadoImportacionNomina = 'CARGADA' | 'VALIDADA' | 'CONFIRMADA' | 'DESCARTADA'

export interface IncidenciaNomina {
  codigo: string
  campo: string
  columna: string
  hoja: string
  fila: number
  motivo: string
  bloqueante: boolean
}

export interface ConteosNomina {
  total: number
  validas: number
  excluidas: number
  errores: number
  bloqueantes: number
}

export interface FilaNomina {
  id: number
  hoja: string
  numero_fila: number
  codigo_movimiento: string | null
  nombre: string | null
  apellido: string | null
  run: string | null
  monto_clp: number | null
  fecha_pago: string | null
  estado_fila: string
  socio_id: number | null
  incidencias: IncidenciaNomina[]
}

export interface PaginacionNomina {
  current_page: number
  per_page: number
  total: number
  last_page: number
}

export interface ImportacionNominaResumen {
  id: number
  periodo: string
  estado: EstadoImportacionNomina
  perfil_codigo: string
  perfil_version: number
  nombre_original: string
  sha256_archivo?: string
  conteos: ConteosNomina
  totales: { monto_clp: number | null }
  validada_at: string | null
  confirmado_at?: string | null
  periodo_version_vigente?: number
  etiqueta_estado?: string
  motivo_descarte?: string | null
  reemplaza_importacion_id?: number | null
  motivo_reemplazo?: string | null
}

export interface ConfirmacionNominaResumen {
  id: number
  periodo: string
  estado: EstadoImportacionNomina
  periodo_version_vigente: number
  conciliacion_estado: string
  totales: { monto_clp: number | null; filas_validas: number }
  confirmado_at: string | null
}

export interface ImportacionNominaDetalle extends ImportacionNominaResumen {
  filas?: {
    data: FilaNomina[]
    meta: PaginacionNomina
  }
}

export async function cargarImportacionNomina(
  periodo: string,
  archivo: File,
): Promise<ImportacionNominaResumen> {
  const body = new FormData()
  body.append('periodo', periodo)
  body.append('perfil_codigo', PERFIL_NOMINA_SYNTH.codigo)
  body.append('perfil_version', String(PERFIL_NOMINA_SYNTH.version))
  body.append('archivo', archivo)
  const res = await apiFetch<{ data: ImportacionNominaResumen }>('/directorio/aportes/importaciones', {
    method: 'POST',
    body,
  })
  return res.data
}

export async function validarImportacionNomina(id: number): Promise<ImportacionNominaResumen> {
  const res = await apiFetch<{ data: ImportacionNominaResumen }>(
    `/directorio/aportes/importaciones/${id}/validar`,
    { method: 'POST' },
  )
  return res.data
}

export async function confirmarImportacionNomina(
  id: number,
  versionEsperada: number,
  idempotencyKey: string,
  opciones?: { reemplaza_importacion_id?: number; motivo?: string },
): Promise<ConfirmacionNominaResumen> {
  const body: Record<string, unknown> = { version_esperada: versionEsperada }
  if (opciones?.reemplaza_importacion_id != null) {
    body.reemplaza_importacion_id = opciones.reemplaza_importacion_id
    body.motivo = opciones.motivo ?? ''
  }
  const res = await apiFetch<{ data: ConfirmacionNominaResumen }>(
    `/directorio/aportes/importaciones/${id}/confirmar`,
    {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Idempotency-Key': idempotencyKey,
      },
      body: JSON.stringify(body),
    },
  )
  return res.data
}

export async function descartarImportacionNomina(
  id: number,
  motivo: string,
  idempotencyKey: string,
): Promise<ImportacionNominaResumen> {
  const res = await apiFetch<{ data: ImportacionNominaResumen }>(
    `/directorio/aportes/importaciones/${id}/descartar`,
    {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Idempotency-Key': idempotencyKey,
      },
      body: JSON.stringify({ motivo }),
    },
  )
  return res.data
}

export function claveIdempotenciaDescartar(importacionId: number): string {
  const storageKey = `aportes-descartar-${importacionId}`
  const previa = sessionStorage.getItem(storageKey)
  if (previa) return previa
  const nueva = crypto.randomUUID()
  sessionStorage.setItem(storageKey, nueva)
  return nueva
}

export function claveIdempotenciaConfirmar(importacionId: number): string {
  const storageKey = `aportes-confirm-${importacionId}`
  const previa = sessionStorage.getItem(storageKey)
  if (previa) return previa
  const nueva = crypto.randomUUID()
  sessionStorage.setItem(storageKey, nueva)
  return nueva
}

export interface PeriodoAporteEstado {
  periodo: string
  periodo_version_vigente: number
  importacion_vigente_id?: number
  conciliacion_estado?: string
  total_nomina_clp?: number
  total_abono_clp?: number
  base_vigente?: unknown
  abonos?: unknown[]
}

export interface ConciliacionPrevisualizacion {
  periodo: string
  version_origen: number
  total_nomina_clp: number
  total_abono_clp: number
  diferencia_global_clp: number | null
  resultado_propuesto: string
  socios_con_brecha: number
  huella: string
  socios: Array<{
    socio_id: number
    run?: string
    estado: string
    etiqueta: string
    esperado_clp: number | null
    retenido_clp: number
    brecha_clp: number | null
  }>
}

export async function fetchPeriodoAporte(mes: string): Promise<PeriodoAporteEstado> {
  const res = await apiFetch<{ data: PeriodoAporteEstado }>(`/directorio/aportes/periodos/${mes}`)
  return res.data
}

export interface PeriodoAporteListadoFila {
  periodo: string
  version_vigente: number | null
  snapshot_disponible: boolean
  estado: string | null
  total_nomina_clp: number | null
  total_abono_clp: number | null
  total_directos_clp: number | null
  diferencia_global_clp: number | null
  ultima_actividad: { codigo: string; registrado_at: string | null } | null
}

export interface PaginaPeriodosAporte {
  data: PeriodoAporteListadoFila[]
  meta: PaginacionNomina
}

export type FiltroEstadoConciliacion =
  | ''
  | 'PENDIENTE'
  | 'CONCILIADA'
  | 'CON_DIFERENCIAS'
  | 'REGULARIZADA'

export async function fetchListadoPeriodosAporte(params: {
  periodo_desde?: string
  periodo_hasta?: string
  estado?: FiltroEstadoConciliacion
  page?: number
  per_page?: number
}): Promise<PaginaPeriodosAporte> {
  const q = new URLSearchParams()
  if (params.periodo_desde) q.set('periodo_desde', params.periodo_desde)
  if (params.periodo_hasta) q.set('periodo_hasta', params.periodo_hasta)
  if (params.estado) q.set('estado', params.estado)
  q.set('page', String(params.page ?? 1))
  q.set('per_page', String(params.per_page ?? 20))
  return apiFetch<PaginaPeriodosAporte>(`/directorio/aportes/periodos?${q}`)
}

export async function previsualizarConciliacionAporte(
  mes: string,
  versionEsperada: number,
): Promise<ConciliacionPrevisualizacion> {
  const res = await apiFetch<{ data: ConciliacionPrevisualizacion }>(
    `/directorio/aportes/periodos/${mes}/conciliaciones/previsualizar`,
    {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ version_esperada: versionEsperada }),
    },
  )
  return res.data
}

export async function confirmarConciliacionAporte(
  mes: string,
  versionEsperada: number,
  huella: string,
  idempotencyKey: string,
): Promise<ConciliacionPrevisualizacion & { version: number; estado: string }> {
  const res = await apiFetch<{
    data: ConciliacionPrevisualizacion & { version: number; estado: string }
  }>(`/directorio/aportes/periodos/${mes}/conciliaciones/confirmar`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'Idempotency-Key': idempotencyKey,
    },
    body: JSON.stringify({ version_esperada: versionEsperada, huella }),
  })
  return res.data
}

export function claveIdempotenciaConciliar(mes: string): string {
  const storageKey = `aportes-conciliar-${mes}`
  const previa = sessionStorage.getItem(storageKey)
  if (previa) return previa
  const nueva = crypto.randomUUID()
  sessionStorage.setItem(storageKey, nueva)
  return nueva
}

export interface ConciliacionHistorialFila {
  periodo: string
  version: number
  version_anterior: number | null
  es_vigente: boolean
  estado: string
  total_nomina_clp: number
  total_abono_clp: number
  total_directos_clp: number
  diferencia_global_clp: number | null
  registrado_at: string | null
  revisado_at: string | null
  evaluacion_individual: 'persistida' | 'pendiente'
  actor: { id: number; nombre: string } | null
  evento: { codigo: string; motivo: string | null; registrado_at: string | null } | null
}

export interface ConciliacionHistorialDetalle extends ConciliacionHistorialFila {
  huella: string | null
  socios: Array<{
    socio_id: number
    run?: string
    nombre?: string
    esperado_clp: number | null
    retenido_clp: number
    pago_directo_neto_clp: number
    brecha_clp: number | null
    estado: string
  }>
  abonos: Array<{
    id: number
    tipo: string
    signo: number
    monto_clp: number
    corrige_id: number | null
    motivo: string | null
  }>
  regularizaciones: Array<{
    id: number
    socio_id: number
    run?: string
    tipo: string
    signo: number
    monto_clp: number
    corrige_id: number | null
    motivo: string | null
  }>
  eventos: Array<{ codigo: string; motivo: string | null; registrado_at: string | null }>
  respaldo_nomina: { documento_id: number; tipo: string; nombre: string } | null
  respaldos_financieros: Array<{
    documento_id: number
    tipo: string
    abono_id?: number
    regularizacion_id?: number
  }>
}

export interface PaginaHistorialConciliacion {
  data: ConciliacionHistorialFila[]
  meta: { current_page: number; per_page: number; total: number; last_page: number }
}

export async function fetchHistorialConciliaciones(
  mes: string,
  page = 1,
  perPage = 10,
): Promise<PaginaHistorialConciliacion> {
  const q = new URLSearchParams({ page: String(page), per_page: String(perPage) })
  return apiFetch<PaginaHistorialConciliacion>(`/directorio/aportes/periodos/${mes}/conciliaciones?${q}`)
}

export async function fetchDetalleConciliacion(
  mes: string,
  version: number,
): Promise<ConciliacionHistorialDetalle> {
  const res = await apiFetch<{ data: ConciliacionHistorialDetalle }>(
    `/directorio/aportes/periodos/${mes}/conciliaciones/${version}`,
  )
  return res.data
}

export async function descargarDocumentoAporte(documentoId: number, tipo: string): Promise<void> {
  const headers = new Headers({ Accept: 'application/octet-stream' })
  const token = getToken()
  if (token) headers.set('Authorization', `Bearer ${token}`)
  const q = new URLSearchParams({ tipo })
  const res = await fetch(`${apiBase()}/directorio/documentos/${documentoId}/descarga?${q}`, { headers })
  if (res.status === 401) {
    throw new ApiError('No autenticado', 401)
  }
  if (!res.ok) {
    let mensaje = `No se pudo descargar el respaldo (${res.status}).`
    try {
      const data = (await res.json()) as { message?: string }
      if (data.message) mensaje = data.message
    } catch {
      /* cuerpo no JSON */
    }
    throw new ApiError(mensaje, res.status)
  }
  const blob = await res.blob()
  const dispo = res.headers.get('Content-Disposition') ?? ''
  const match = /filename\*?=(?:UTF-8''|")?([^";]+)/i.exec(dispo)
  const nombre = match ? decodeURIComponent(match[1].replace(/"/g, '')) : `respaldo-${documentoId}`
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = nombre
  a.click()
  URL.revokeObjectURL(url)
}

export async function fetchImportacionNomina(
  id: number,
  page = 1,
  perPage = 25,
): Promise<ImportacionNominaDetalle> {
  const q = new URLSearchParams({ page: String(page), per_page: String(perPage) })
  const res = await apiFetch<{ data: ImportacionNominaDetalle }>(
    `/directorio/aportes/importaciones/${id}?${q}`,
  )
  return res.data
}