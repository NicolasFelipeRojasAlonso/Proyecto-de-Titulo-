import { onMounted, ref } from 'vue'
import { fetchNotificaciones } from '../api/notificaciones'
import { useSession } from './useSession'

const sinLeerGlobal = ref(0)

export function useNotificacionesSocio() {
  const { rol } = useSession()
  const cargando = ref(false)

  async function refrescarContador() {
    if (rol.value !== 'socio') {
      sinLeerGlobal.value = 0
      return
    }
    cargando.value = true
    try {
      const res = await fetchNotificaciones()
      sinLeerGlobal.value = res.meta?.sin_leer ?? 0
    } catch {
      sinLeerGlobal.value = 0
    } finally {
      cargando.value = false
    }
  }

  onMounted(() => {
    void refrescarContador()
  })

  return { sinLeer: sinLeerGlobal, refrescarContador, cargando }
}