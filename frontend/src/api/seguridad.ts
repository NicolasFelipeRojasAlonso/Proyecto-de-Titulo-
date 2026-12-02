import { apiFetch, ApiError } from './client'

export const EVIDENCIA_DEMO_ID = 91001
export const EVIDENCIA_PRESIDENCIA_ID = 91002
export const EVIDENCIA_DELEGACION_ID = 91003
export const EVIDENCIA_POLITICA_ID = 91004

export interface PoliticaResumen {
  id: number
  version: number
  estado: string
  revision: number
  es_vigente: boolean
}

export interface PoliticasListadoResponse {
  data: PoliticaResumen[]
  meta: { version_control: number; politica_vigente_id: number | null }
}

export interface PoliticaPrevisualizacion {
  borrador_id: number
  politica_vigente_id: number
  revision: number
  diferencias: {
    agregados: { rol_codigo: string; permiso_codigo: string; alcance: string }[]
    quitados: { rol_codigo: string; permiso_codigo: string; alcance: string }[]
    cambios_alcance: { rol_codigo: string; permiso_codigo: string; alcance_anterior: string; alcance_nuevo: string }[]
  }
  delegaciones_que_dejan_aplicar: {
    delegacion_id: number
    permiso_codigo: string
    destinatario: string
  }[]
}

export interface PoliticaPrevisualizarResponse {
  data: PoliticaPrevisualizacion
  meta: { version_control: number }
}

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

export interface UsuarioFichaResponse {
  data: {
    usuario: { id: number; nombre: string; email: string }
    ocupacion: {
      id: number
      cupo: number
      estado: string
      roles: string[]
    } | null
    capacidades_efectivas: { codigo: string; alcance: string; origen: string }[]
    politica_version: number | null
  }
  meta: { version_control: number }
}

export interface HistorialUsuarioResponse {
  data: { id: number; codigo: string; detalle: Record<string, unknown>; registrado_at: string }[]
  meta: { current_page: number; total: number; version_control: number }
}

export async function fetchUsuarioFicha(id: number): Promise<UsuarioFichaResponse> {
  return apiFetch<UsuarioFichaResponse>(`/directorio/seguridad/usuarios/${id}`)
}

export async function fetchUsuarioHistorial(id: number, page = 1): Promise<HistorialUsuarioResponse> {
  return apiFetch<HistorialUsuarioResponse>(`/directorio/seguridad/usuarios/${id}/historial?page=${page}`)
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

export async function fetchPoliticas(): Promise<PoliticasListadoResponse> {
  return apiFetch<PoliticasListadoResponse>('/directorio/seguridad/politicas')
}

export async function crearBorradorPolitica(
  body: { version_control: number; motivo: string },
  clave: string,
) {
  return apiFetch<{ data: { politica_id: number; revision: number; version_control: number } }>(
    '/directorio/seguridad/politicas',
    { method: 'POST', body: JSON.stringify(body), headers: idempotencyHeaders(clave) },
  )
}

export async function previsualizarPolitica(id: number): Promise<PoliticaPrevisualizarResponse> {
  return apiFetch<PoliticaPrevisualizarResponse>(`/directorio/seguridad/politicas/${id}/previsualizar`)
}

export async function publicarPolitica(
  id: number,
  body: { version_control: number; revision: number; evidencia_id: number; motivo: string },
  clave: string,
) {
  return apiFetch<{ data: Record<string, unknown> }>(`/directorio/seguridad/politicas/${id}/publicar`, {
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