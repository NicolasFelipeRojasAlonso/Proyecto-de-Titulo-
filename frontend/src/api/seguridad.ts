import { apiFetch, ApiError } from './client'

export const EVIDENCIA_DEMO_ID = 91001
export const EVIDENCIA_PRESIDENCIA_ID = 91002
export const EVIDENCIA_DELEGACION_ID = 91003

export interface DelegacionFila {
  id: number
  permiso_codigo: string
  alcance: string
  estado_vigencia: string
  desde_at: string
  hasta_at: string | null
  destinatario: { ocupacion_id: number; nombre: string; email: string; cupo: number }
}

export interface DelegacionesListadoResponse {
  data: DelegacionFila[]
  meta: { version_control: number; current_page: number; per_page: number; total: number }
}

export interface DelegacionElegiblesResponse {
  data: { permiso_codigo: string; alcances: string[]; alcance_maximo: string }[]
  meta: { ocupacion_destino_id: number; cupo_destino: number }
}

export interface CupoDirectivo {
  cupo: number
  reservado_admin: boolean
  estado_visible: string
  ocupacion_id: number | null
  usuario_id: number | null
  usuario_nombre: string | null
  usuario_email: string | null
  roles_activos: string[]
  roles_admitidos: string[]
  desde_at: string | null
  hasta_at: string | null
}

export interface CuposListadoResponse {
  data: CupoDirectivo[]
  meta: {
    version_control: number
    contadores: Record<string, number>
    evaluado_at_utc: string
    politica_vigente: boolean
  }
}

export interface UsuarioBusqueda {
  id: number
  nombre: string
  email: string
}

export interface UsuariosBusquedaResponse {
  data: UsuarioBusqueda[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

function idempotencyHeaders(clave: string): HeadersInit {
  return { 'Idempotency-Key': clave }
}

export async function fetchCuposDirectivos(): Promise<CuposListadoResponse> {
  return apiFetch<CuposListadoResponse>('/directorio/seguridad/cupos')
}

export async function buscarUsuariosSeguridad(q: string): Promise<UsuariosBusquedaResponse> {
  const params = new URLSearchParams()
  if (q.trim()) params.set('q', q.trim())
  params.set('per_page', '20')
  return apiFetch<UsuariosBusquedaResponse>(`/directorio/seguridad/usuarios?${params}`)
}

export async function asignarCupo(
  numero: number,
  body: {
    version_control: number
    usuario_id: number
    desde_at: string
    hasta_at?: string | null
    evidencia_id?: number | null
    motivo: string
  },
  claveIdempotencia: string,
) {
  return apiFetch<{ data: Record<string, unknown> }>(`/directorio/seguridad/cupos/${numero}/asignar`, {
    method: 'POST',
    body: JSON.stringify(body),
    headers: idempotencyHeaders(claveIdempotencia),
  })
}

export async function habilitarCupo(
  numero: number,
  body: {
    version_control: number
    ocupacion_id: number
    roles_codigos: string[]
    motivo: string
    evidencia_id: number
  },
  claveIdempotencia: string,
) {
  return apiFetch<{ data: Record<string, unknown> }>(`/directorio/seguridad/cupos/${numero}/habilitar`, {
    method: 'POST',
    body: JSON.stringify(body),
    headers: idempotencyHeaders(claveIdempotencia),
  })
}

export async function suspenderCupo(
  numero: number,
  body: { version_control: number; ocupacion_id: number; motivo: string; evidencia_id?: number },
  claveIdempotencia: string,
) {
  return apiFetch<{ data: Record<string, unknown> }>(`/directorio/seguridad/cupos/${numero}/suspender`, {
    method: 'POST',
    body: JSON.stringify(body),
    headers: idempotencyHeaders(claveIdempotencia),
  })
}

export async function revocarCupo(
  numero: number,
  body: { version_control: number; ocupacion_id: number; motivo: string; evidencia_id?: number },
  claveIdempotencia: string,
) {
  return apiFetch<{ data: Record<string, unknown> }>(`/directorio/seguridad/cupos/${numero}/revocar`, {
    method: 'POST',
    body: JSON.stringify(body),
    headers: idempotencyHeaders(claveIdempotencia),
  })
}

export async function fetchDelegaciones(params: { vigencia?: string; ocupacion_id?: number; page?: number } = {}) {
  const q = new URLSearchParams()
  if (params.vigencia) q.set('vigencia', params.vigencia)
  if (params.ocupacion_id) q.set('ocupacion_id', String(params.ocupacion_id))
  if (params.page) q.set('page', String(params.page))
  return apiFetch<DelegacionesListadoResponse>(`/directorio/seguridad/delegaciones?${q}`)
}

export async function fetchDelegacionesElegibles(ocupacionDestinoId: number) {
  return apiFetch<DelegacionElegiblesResponse>(
    `/directorio/seguridad/delegaciones/elegibles?ocupacion_destino_id=${ocupacionDestinoId}`,
  )
}

export async function otorgarDelegacion(
  body: {
    version_control: number
    ocupacion_destino_id: number
    permiso_codigo: string
    alcance: string
    desde_at: string
    hasta_at: string
    evidencia_id: number
    motivo: string
  },
  clave: string,
) {
  return apiFetch<{ data: Record<string, unknown> }>('/directorio/seguridad/delegaciones', {
    method: 'POST',
    body: JSON.stringify(body),
    headers: idempotencyHeaders(clave),
  })
}

export async function revocarDelegacion(
  id: number,
  body: { version_control: number; motivo: string },
  clave: string,
) {
  return apiFetch<{ data: Record<string, unknown> }>(`/directorio/seguridad/delegaciones/${id}/revocar`, {
    method: 'POST',
    body: JSON.stringify(body),
    headers: idempotencyHeaders(clave),
  })
}

export async function transferirPresidencia(
  body: {
    version_control: number
    usuario_sucesor_id: number
    evidencia_id: number
    motivo: string
  },
  claveIdempotencia: string,
) {
  return apiFetch<{ data: Record<string, unknown> }>('/directorio/seguridad/presidencia/transferir', {
    method: 'POST',
    body: JSON.stringify(body),
    headers: idempotencyHeaders(claveIdempotencia),
  })
}

export function esConflicto409(err: unknown): err is ApiError {
  return err instanceof ApiError && err.status === 409
}