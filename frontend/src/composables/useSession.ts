import { computed, ref } from 'vue'
import { loginApi, logoutApi, meApi, type UsuarioSesion } from '../api/auth'
import { getToken, sesionWebM01Habilitada } from '../api/client'
import type { Rol } from '../types'

export const autenticado = ref(false)
export const rol = ref<Rol>('socio')
export const usuario = ref<UsuarioSesion | null>(null)
export const restaurandoSesion = ref(false)

export const usuarioDemo = computed(() =>
  usuario.value
    ? { nombre: usuario.value.nombre, cargo: usuario.value.cargo }
    : { nombre: 'Usuario', cargo: '—' },
)

function aplicarUsuario(user: UsuarioSesion) {
  usuario.value = user
  rol.value = user.rol
  autenticado.value = true
}

export async function ingresar(email: string, password: string) {
  await loginApi(email, password)
  const user = await meApi()
  aplicarUsuario(user)
}

export async function salir() {
  await logoutApi()
  usuario.value = null
  autenticado.value = false
  rol.value = 'socio'
}

/** Cambio de vista demo: cierra sesión y exige nuevo login con el perfil indicado. */
export async function cambiarRol() {
  await salir()
}

/** Recarga capacidades M11 desde GET /auth/me sin cerrar sesión (contrato login intacto). */
export async function refrescarCapacidadesSesion(): Promise<void> {
  if (!sesionWebM01Habilitada() && !getToken()) return
  const user = await meApi()
  aplicarUsuario(user)
}

export async function restaurarSesion(): Promise<boolean> {
  if (!sesionWebM01Habilitada() && !getToken()) return false
  restaurandoSesion.value = true
  try {
    const user = await meApi()
    aplicarUsuario(user)
    return true
  } catch {
    autenticado.value = false
    usuario.value = null
    return false
  } finally {
    restaurandoSesion.value = false
  }
}

export function useSession() {
  return {
    autenticado,
    rol,
    usuario,
    usuarioDemo,
    ingresar,
    salir,
    cambiarRol,
    restaurarSesion,
    refrescarCapacidadesSesion,
    restaurandoSesion,
  }
}