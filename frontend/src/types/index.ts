export type Rol = 'socio' | 'directorio'

export type EstadoSolicitud =
  | 'pendiente'
  | 'en_revision'
  | 'observada'
  | 'aprobada'
  | 'pago_pendiente'
  | 'pagada'
  | 'rechazada'

export type EstadoSocio = 'activo' | 'pendiente' | 'inactivo'

export type EstadoAporte = 'al_dia' | 'pendiente' | 'atraso'

export type Tono = 'agro' | 'naturaleza' | 'energia' | 'tradicion' | 'aire' | 'neutral'

export interface DocumentoMock {
  nombre: string
  tipo: 'pdf' | 'imagen'
}

export interface EventoTimeline {
  titulo: string
  fecha: string
  detalle?: string
}

export interface Validacion {
  texto: string
  ok: boolean
}

export interface Solicitud {
  id: string
  socio: string
  tipo: string
  fecha: string
  diasPendientes: number
  monto: number
  revisionExpediente?: number
  ultimaObservacion?: string | null
  estado: EstadoSolicitud
  propia: boolean
  saldoDisponible: number
  prevision: string
  beneficiario: string
  documentos: DocumentoMock[]
  validaciones: Validacion[]
  timeline: EventoTimeline[]
}

export interface Socio {
  id: string
  nombre: string
  run: string
  estado: EstadoSocio
  antiguedad: string
  aportes: EstadoAporte
  unidad: string
  calidad: string
  ingreso: string
  prevision: string
  correo: string
}

export interface CargaFamiliar {
  id: string
  nombre: string
  parentesco: string
  nacimiento: string
  run: string
  estado: string
}

export interface Beneficio {
  id: string
  nombre: string
  tipo: string
  requisito: string
  documentacion: string
  activo: boolean
}

export interface MovimientoCartola {
  fecha: string
  tipo: string
  medio: string
  monto: number
  saldo: number
}

export interface BeneficioCartola {
  nombre: string
  periodo: string
  estado: string
  monto: string
  tono: Tono
}

export interface Notificacion {
  id: string
  titulo: string
  detalle: string
  fecha: string
  leida: boolean
}

export interface NavItem {
  label: string
  to: string
  icon: string
  exact?: boolean
  /** Si se define, el ítem solo se muestra con alguno de estos permisos M11 efectivos. */
  permisosM11?: string[]
}

export interface NavGroup {
  titulo?: string
  items: NavItem[]
}
