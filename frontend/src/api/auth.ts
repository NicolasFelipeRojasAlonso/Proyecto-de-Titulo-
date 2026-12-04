import { apiFetch, asegurarCsrfSanctum, clearToken, sesionWebM01Habilitada, setToken } from './client'
import type { Rol } from '../types'

export interface CapacidadM11Sesion {
  codigo: string
  alcance: string
  origen: string
}

export interface CapacidadesM11Sesion {
  politica_version: number | null
  ocupacion_id: number | null
  cupo_numero: number | null
  permisos: CapacidadM11Sesion[]
}

export interface UsuarioSesion {
  id: number
  nombre: string
  email: string
  rol: Rol
  cargo: string
  tiene_socio?: boolean
  capacidades_m11?: CapacidadesM11Sesion
}

interface LoginResponse {
  token: string | null
  sesion_web?: boolean
  user: UsuarioSesion
}

export async function loginApi(email: string, password: string): Promise<UsuarioSesion> {
  const web = sesionWebM01Habilitada()
  if (web) {
    await asegurarCsrfSanctum()
  }
  const data = await apiFetch<LoginResponse>('/auth/login', {
    method: 'POST',
    body: JSON.stringify({
      email,
      password,
      sesion_web: web,
      emitir_bearer: web ? import.meta.env.VITE_M01_EMITIR_BEARER === 'true' : true,
    }),
  })
  if (data.token) {
    setToken(data.token)
  } else if (web) {
    clearToken()
  }
  return data.user
}

export async function meApi(): Promise<UsuarioSesion> {
  return apiFetch<UsuarioSesion>('/auth/me')
}

export async function cambiarContrasenaApi(
  passwordActual: string,
  passwordNueva: string,
  passwordConfirmacion: string,
): Promise<void> {
  if (sesionWebM01Habilitada()) {
    await asegurarCsrfSanctum()
  }
  await apiFetch<void>('/auth/password', {
    method: 'POST',
    body: JSON.stringify({
      password_actual: passwordActual,
      password_nueva: passwordNueva,
      password_nueva_confirmation: passwordConfirmacion,
    }),
  })
}

export async function previsualizarActivacionApi(token: string) {
  return apiFetch<{ proposito: string; email_enmascarado: string; nombre: string }>(
    '/auth/activaciones/previsualizar',
    { method: 'POST', body: JSON.stringify({ token }) },
  )
}

export async function confirmarActivacionApi(
  token: string,
  password: string,
  passwordConfirmation: string,
): Promise<void> {
  await apiFetch<void>('/auth/activaciones/confirmar', {
    method: 'POST',
    body: JSON.stringify({ token, password, password_confirmation: passwordConfirmation }),
  })
}

export async function solicitarRecuperacionApi(email: string): Promise<void> {
  await apiFetch<{ mensaje: string; correlacion: string }>('/auth/recuperaciones', {
    method: 'POST',
    body: JSON.stringify({ email }),
  })
}

export async function previsualizarRecuperacionApi(token: string) {
  return apiFetch<{ proposito: string; email_enmascarado: string }>('/auth/recuperaciones/previsualizar', {
    method: 'POST',
    body: JSON.stringify({ token }),
  })
}

export async function confirmarRecuperacionApi(
  token: string,
  password: string,
  passwordConfirmation: string,
): Promise<void> {
  await apiFetch<void>('/auth/recuperaciones/confirmar', {
    method: 'POST',
    body: JSON.stringify({ token, password, password_confirmation: passwordConfirmation }),
  })
}

export async function logoutApi(): Promise<void> {
  try {
    if (sesionWebM01Habilitada()) {
      await asegurarCsrfSanctum()
    }
    await apiFetch('/auth/logout', { method: 'POST' })
  } catch {
    // Tras CP08 u otra revocación la cookie puede estar ya invalidada.
  } finally {
    clearToken()
  }
}