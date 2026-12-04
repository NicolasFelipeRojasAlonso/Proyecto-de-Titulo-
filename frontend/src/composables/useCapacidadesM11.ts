import { computed } from 'vue'
import { usuario } from './useSession'

export function useCapacidadesM11() {
  const codigos = computed(
    () => new Set((usuario.value?.capacidades_m11?.permisos ?? []).map((p) => p.codigo)),
  )

  function tieneAlgunPermiso(requeridos?: string[]): boolean {
    if (!requeridos || requeridos.length === 0) return true
    return requeridos.some((c) => codigos.value.has(c))
  }

  return { codigos, tieneAlgunPermiso }
}