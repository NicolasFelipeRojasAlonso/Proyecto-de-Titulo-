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