import { apiFetch, clearToken, setToken } from './client'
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
  token: string
  user: UsuarioSesion
}

export async function loginApi(email: string, password: string): Promise<UsuarioSesion> {
  const data = await apiFetch<LoginResponse>('/auth/login', {
    method: 'POST',
    body: JSON.stringify({ email, password }),
  })
  setToken(data.token)
  return data.user
}

export async function meApi(): Promise<UsuarioSesion> {
  return apiFetch<UsuarioSesion>('/auth/me')
}

export async function logoutApi(): Promise<void> {
  try {
    await apiFetch('/auth/logout', { method: 'POST' })
  } finally {
    clearToken()
  }
}