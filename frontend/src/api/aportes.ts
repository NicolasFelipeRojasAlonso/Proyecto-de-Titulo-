import { apiFetch } from './client'

export const PERFIL_NOMINA_SYNTH = {
  codigo: 'PERALILLO_RRHH_SYNTH',
  version: 1,
} as const

export const MAX_NOMINA_BYTES = 5 * 1024 * 1024

export type EstadoImportacionNomina = 'CARGADA' | 'VALIDADA' | 'CONFIRMADA'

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
): Promise<ConfirmacionNominaResumen> {
  const res = await apiFetch<{ data: ConfirmacionNominaResumen }>(
    `/directorio/aportes/importaciones/${id}/confirmar`,
    {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Idempotency-Key': idempotencyKey,
      },
      body: JSON.stringify({ version_esperada: versionEsperada }),
    },
  )
  return res.data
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