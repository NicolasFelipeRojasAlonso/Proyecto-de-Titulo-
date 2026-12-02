const TOKEN_KEY = 'bienestar_token'

export function apiBase(): string {
  const base = import.meta.env.VITE_API_URL
  if (typeof base === 'string' && base.length > 0) {
    return base.replace(/\/$/, '')
  }
  return '/api'
}

export function getToken(): string | null {
  return localStorage.getItem(TOKEN_KEY)
}

export function setToken(token: string) {
  localStorage.setItem(TOKEN_KEY, token)
}

export function clearToken() {
  localStorage.removeItem(TOKEN_KEY)
}

export class ApiError extends Error {
  status: number
  code?: string
  errors?: Record<string, string[]>
  constructor(message: string, status: number, code?: string, errors?: Record<string, string[]>) {
    super(message)
    this.status = status
    this.code = code
    this.errors = errors
  }
}

export async function apiFetch<T>(path: string, init: RequestInit = {}): Promise<T> {
  const headers = new Headers(init.headers)
  const token = getToken()
  if (token) headers.set('Authorization', `Bearer ${token}`)
  if (!(init.body instanceof FormData) && !headers.has('Accept')) {
    headers.set('Accept', 'application/json')
  }
  if (!(init.body instanceof FormData) && init.body && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json')
  }

  const res = await fetch(`${apiBase()}${path}`, { ...init, headers })
  if (res.status === 401) {
    clearToken()
    throw new ApiError('No autenticado', 401)
  }
  const text = await res.text()
  let data: unknown = null
  if (text) {
    try {
      data = JSON.parse(text) as unknown
    } catch {
      data = text
    }
  }
  if (!res.ok) {
    const mensaje =
      typeof data === 'object' && data && 'message' in data && typeof (data as { message: unknown }).message === 'string'
        ? (data as { message: string }).message
        : `Error ${res.status}`
    const codigo =
      typeof data === 'object' && data && 'code' in data && typeof (data as { code: unknown }).code === 'string'
        ? (data as { code: string }).code
        : undefined
    const errores =
      typeof data === 'object' && data && 'errors' in data && typeof (data as { errors: unknown }).errors === 'object'
        ? (data as { errors: Record<string, string[]> }).errors
        : undefined
    throw new ApiError(mensaje, res.status, codigo, errores)
  }
  return data as T
}