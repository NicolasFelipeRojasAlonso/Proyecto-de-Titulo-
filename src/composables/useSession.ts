import { computed, ref } from 'vue'
import type { Rol } from '../types'

export const autenticado = ref(false)
export const rol = ref<Rol>('socio')

export const usuarioDemo = computed(() =>
  rol.value === 'socio'
    ? { nombre: 'Elena Vargas', cargo: 'Socio' }
    : { nombre: 'Patricia Lagos', cargo: 'Secretaría del Directorio' },
)

export function ingresar() {
  autenticado.value = true
  rol.value = 'socio'
}

export function salir() {
  autenticado.value = false
  rol.value = 'socio'
}

export function cambiarRol(siguiente: Rol) {
  rol.value = siguiente
}

export function useSession() {
  return { autenticado, rol, usuarioDemo, ingresar, salir, cambiarRol }
}
