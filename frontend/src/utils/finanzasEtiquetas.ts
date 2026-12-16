export function etiquetaEstadoOrden(estado: string): string {
  switch (estado) {
    case 'PENDIENTE_VISACION':
      return 'Pendiente de visación'
    case 'LISTA_PAGO':
      return 'Lista para pago'
    case 'PAGADO_ACREDITADO':
      return 'Pagado y acreditado'
    case 'INVALIDADA':
      return 'Invalidada'
    default:
      return estado.replaceAll('_', ' ').toLowerCase()
  }
}

export function etiquetaEntregaBeneficio(estado: string): string {
  if (estado === 'PENDIENTE_M09') return 'Pendiente de recepción'
  return estado.replaceAll('_', ' ').toLowerCase()
}

export const CUENTA_OPERATIVA_ID = 1
export const CUENTA_OPERATIVA_ETIQUETA = 'Cuenta operativa del comité'