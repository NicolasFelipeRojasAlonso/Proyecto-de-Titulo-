import type { NavGroup } from '../types'

export const menuSocioGrupos: NavGroup[] = [
  {
    items: [{ label: 'Inicio', to: '/socio', icon: 'inicio', exact: true }],
  },
  {
    titulo: 'Mi cuenta',
    items: [
      { label: 'Mi perfil', to: '/socio/perfil', icon: 'perfil' },
      { label: 'Cargas familiares', to: '/socio/cargas', icon: 'cargas' },
      { label: 'Incorporación', to: '/socio/incorporacion', icon: 'incorporaciones' },
    ],
  },
  {
    titulo: 'Trámites',
    items: [
      { label: 'Reembolsos de salud', to: '/socio/reembolsos', icon: 'reembolso' },
      { label: 'Beneficios', to: '/socio/beneficios', icon: 'beneficios' },
      { label: 'Mis solicitudes', to: '/socio/solicitudes', icon: 'solicitudes' },
      { label: 'Mi cartola', to: '/socio/cartola', icon: 'cartola' },
      { label: 'Notificaciones', to: '/socio/notificaciones', icon: 'notificaciones' },
    ],
  },
]

export const menuDirectorioGrupos: NavGroup[] = [
  {
    items: [{ label: 'Dashboard', to: '/directorio', icon: 'dashboard', exact: true }],
  },
  {
    titulo: 'Gestión',
    items: [
      {
        label: 'Antigüedad',
        to: '/directorio/alertas-antiguedad',
        icon: 'notificaciones',
        permisosM11: ['notificaciones.alerta.consultar'],
      },
      {
        label: 'Avisos portal',
        to: '/directorio/notificaciones',
        icon: 'notificaciones',
        permisosM11: ['notificaciones.aviso.consultar'],
      },
      { label: 'Solicitudes', to: '/directorio/solicitudes', icon: 'solicitudes' },
      { label: 'Socios', to: '/directorio/socios', icon: 'socios' },
      { label: 'Incorporaciones', to: '/directorio/incorporaciones', icon: 'incorporaciones' },
      { label: 'Beneficios', to: '/directorio/beneficios', icon: 'beneficios' },
      { label: 'Bonos masivos', to: '/directorio/bonos', icon: 'bonos' },
      { label: 'Aportes', to: '/directorio/aportes', icon: 'aportes' },
      { label: 'Aporte municipal', to: '/directorio/aporte-municipal', icon: 'aportes' },
      { label: 'Finanzas', to: '/directorio/finanzas', icon: 'finanzas' },
    ],
  },
  {
    titulo: 'Administración',
    items: [
      {
        label: 'Reportes',
        to: '/directorio/reportes',
        icon: 'reportes',
        permisosM11: ['cartola.cartola.consultar', 'reportes.reporte.exportar'],
      },
      {
        label: 'Usuarios',
        to: '/directorio/usuarios',
        icon: 'usuarios',
        permisosM11: ['seguridad.cupo.consultar', 'seguridad.politica.consultar', 'seguridad.delegacion.consultar'],
      },
      {
        label: 'Auditoría',
        to: '/directorio/auditoria',
        icon: 'auditoria',
        permisosM11: ['auditoria.evento.consultar'],
      },
      { label: 'Configuración', to: '/directorio/configuracion', icon: 'configuracion' },
    ],
  },
]
