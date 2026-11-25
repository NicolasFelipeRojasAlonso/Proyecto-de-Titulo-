import { reactive } from 'vue'
import type { Notificacion } from '../types'

export const notificaciones = reactive<Notificacion[]>([
  {
    id: 'n1',
    titulo: 'Reembolso en revisión',
    detalle: 'Su solicitud de reembolso de salud por $35.000 está en revisión.',
    fecha: '2026-11-02',
    leida: false,
  },
  {
    id: 'n2',
    titulo: 'Bono de Invierno',
    detalle: 'El próximo beneficio programado es el Bono de Invierno.',
    fecha: '2026-11-01',
    leida: false,
  },
  {
    id: 'n3',
    titulo: 'Aportes al día',
    detalle: 'Sus aportes figuran al día según la última nómina registrada.',
    fecha: '2026-10-28',
    leida: true,
  },
])

export function marcarLeida(id: string) {
  const aviso = notificaciones.find((item) => item.id === id)
  if (aviso) aviso.leida = true
}

export function marcarTodasLeidas() {
  notificaciones.forEach((item) => {
    item.leida = true
  })
}
