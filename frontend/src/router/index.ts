import { createRouter, createWebHistory } from 'vue-router'
import type { RouteRecordRaw } from 'vue-router'
import { autenticado, rol } from '../composables/useSession'
import AppLayout from '../layouts/AppLayout.vue'
import LoginView from '../views/LoginView.vue'
import ActivacionCuentaView from '../views/ActivacionCuentaView.vue'
import RecuperarAccesoView from '../views/RecuperarAccesoView.vue'
import RecuperarConfirmarView from '../views/RecuperarConfirmarView.vue'
import PlaceholderView from '../views/PlaceholderView.vue'
import InicioView from '../views/socio/InicioView.vue'
import PerfilView from '../views/socio/PerfilView.vue'
import CargasView from '../views/socio/CargasView.vue'
import ReembolsoView from '../views/socio/ReembolsoView.vue'
import ReembolsoSubsanarView from '../views/socio/ReembolsoSubsanarView.vue'
import BeneficiosSocioView from '../views/socio/BeneficiosSocioView.vue'
import BeneficiosSolicitudesSocioView from '../views/socio/BeneficiosSolicitudesSocioView.vue'
import BeneficioSubsanarView from '../views/socio/BeneficioSubsanarView.vue'
import SolicitudesSocioView from '../views/socio/SolicitudesSocioView.vue'
import CartolaView from '../views/socio/CartolaView.vue'
import NotificacionesView from '../views/socio/NotificacionesView.vue'
import DashboardView from '../views/directorio/DashboardView.vue'
import SolicitudesView from '../views/directorio/SolicitudesView.vue'
import RevisionView from '../views/directorio/RevisionView.vue'
import SociosView from '../views/directorio/SociosView.vue'
import SocioFichaView from '../views/directorio/SocioFichaView.vue'
import BeneficiosView from '../views/directorio/BeneficiosView.vue'
import BeneficioRevisionView from '../views/directorio/BeneficioRevisionView.vue'
import AportesView from '../views/directorio/AportesView.vue'
import AporteMunicipalView from '../views/directorio/AporteMunicipalView.vue'
import FinanzasView from '../views/directorio/FinanzasView.vue'
import FinanzasMovimientoView from '../views/directorio/FinanzasMovimientoView.vue'
import AlertasAntiguedadView from '../views/directorio/AlertasAntiguedadView.vue'
import NotificacionesDirectorioView from '../views/directorio/NotificacionesDirectorioView.vue'
import BonosMasivosView from '../views/directorio/BonosMasivosView.vue'
import IncorporacionView from '../views/socio/IncorporacionView.vue'
import IncorporacionesView from '../views/directorio/IncorporacionesView.vue'
import RevisionIncorporacionView from '../views/directorio/RevisionIncorporacionView.vue'
import UsuariosPermisosView from '../views/directorio/UsuariosPermisosView.vue'

declare module 'vue-router' {
  interface RouteMeta {
    titulo?: string
    detalle?: string
    requiereSesion?: boolean
    rol?: 'socio' | 'directorio'
  }
}

const socio: RouteRecordRaw[] = [
  { path: 'socio', name: 'socio-inicio', component: InicioView, meta: { titulo: 'Mi Bienestar', rol: 'socio' } },
  { path: 'socio/perfil', name: 'socio-perfil', component: PerfilView, meta: { titulo: 'Mi perfil', rol: 'socio' } },
  { path: 'socio/cargas', name: 'socio-cargas', component: CargasView, meta: { titulo: 'Cargas familiares', rol: 'socio' } },
  {
    path: 'socio/incorporacion',
    name: 'socio-incorporacion',
    component: IncorporacionView,
    meta: { titulo: 'Incorporación', rol: 'socio' },
  },
  { path: 'socio/reembolsos', name: 'socio-reembolso', component: ReembolsoView, meta: { titulo: 'Reembolso de salud', rol: 'socio' } },
  { path: 'socio/beneficios', name: 'socio-beneficios', component: BeneficiosSocioView, meta: { titulo: 'Beneficios', rol: 'socio' } },
  {
    path: 'socio/beneficios/solicitudes',
    name: 'socio-beneficios-solicitudes',
    component: BeneficiosSolicitudesSocioView,
    meta: { titulo: 'Mis beneficios', rol: 'socio' },
  },
  {
    path: 'socio/beneficios/:id/subsanar',
    name: 'socio-beneficio-subsanar',
    component: BeneficioSubsanarView,
    meta: { titulo: 'Subsanar beneficio', rol: 'socio' },
  },
  { path: 'socio/solicitudes', name: 'socio-solicitudes', component: SolicitudesSocioView, meta: { titulo: 'Mis solicitudes', rol: 'socio' } },
  {
    path: 'socio/solicitudes/:folio/subsanar',
    name: 'socio-reembolso-subsanar',
    component: ReembolsoSubsanarView,
    meta: { titulo: 'Subsanar reembolso', rol: 'socio' },
  },
  { path: 'socio/cartola', name: 'socio-cartola', component: CartolaView, meta: { titulo: 'Mi cartola', rol: 'socio' } },
  { path: 'socio/notificaciones', name: 'socio-notificaciones', component: NotificacionesView, meta: { titulo: 'Notificaciones', rol: 'socio' } },
]

const directorio: RouteRecordRaw[] = [
  { path: 'directorio', name: 'dir-inicio', component: DashboardView, meta: { titulo: 'Dashboard', rol: 'directorio' } },
  {
    path: 'directorio/alertas-antiguedad',
    name: 'dir-alertas-antiguedad',
    component: AlertasAntiguedadView,
    meta: { titulo: 'Bandeja de antigüedad', rol: 'directorio' },
  },
  {
    path: 'directorio/notificaciones',
    name: 'dir-notificaciones',
    component: NotificacionesDirectorioView,
    meta: { titulo: 'Avisos del portal', rol: 'directorio' },
  },
  { path: 'directorio/solicitudes', name: 'dir-solicitudes', component: SolicitudesView, meta: { titulo: 'Solicitudes', rol: 'directorio' } },
  { path: 'directorio/solicitudes/:id', name: 'dir-revision', component: RevisionView, meta: { titulo: 'Revisión de solicitud', rol: 'directorio' } },
  { path: 'directorio/socios', name: 'dir-socios', component: SociosView, meta: { titulo: 'Socios', rol: 'directorio' } },
  {
    path: 'directorio/socios/:id',
    name: 'dir-socio-ficha',
    component: SocioFichaView,
    meta: { titulo: 'Ficha del socio', rol: 'directorio' },
  },
  { path: 'directorio/beneficios', name: 'dir-beneficios', component: BeneficiosView, meta: { titulo: 'Beneficios', rol: 'directorio' } },
  {
    path: 'directorio/beneficios/:id',
    name: 'dir-beneficio-revision',
    component: BeneficioRevisionView,
    meta: { titulo: 'Revisión beneficio', rol: 'directorio' },
  },
  { path: 'directorio/aportes', name: 'dir-aportes', component: AportesView, meta: { titulo: 'Aportes', rol: 'directorio' } },
  {
    path: 'directorio/aporte-municipal',
    name: 'dir-aporte-municipal',
    component: AporteMunicipalView,
    meta: { titulo: 'Aporte municipal', rol: 'directorio' },
  },
  { path: 'directorio/finanzas', name: 'dir-finanzas', component: FinanzasView, meta: { titulo: 'Finanzas', rol: 'directorio' } },
  {
    path: 'directorio/finanzas/movimientos/:id',
    name: 'dir-finanzas-movimiento',
    component: FinanzasMovimientoView,
    meta: { titulo: 'Movimiento financiero', rol: 'directorio' },
  },
  {
    path: 'directorio/incorporaciones',
    name: 'dir-incorporaciones',
    component: IncorporacionesView,
    meta: { titulo: 'Incorporaciones', rol: 'directorio' },
  },
  {
    path: 'directorio/incorporaciones/:id',
    name: 'dir-incorporacion-revision',
    component: RevisionIncorporacionView,
    meta: { titulo: 'Revisión de incorporación', rol: 'directorio' },
  },
  {
    path: 'directorio/bonos',
    name: 'dir-bonos',
    component: BonosMasivosView,
    meta: { titulo: 'Bonos masivos', rol: 'directorio' },
  },
  {
    path: 'directorio/reportes',
    name: 'dir-reportes',
    component: PlaceholderView,
    meta: {
      titulo: 'Reportes',
      rol: 'directorio',
      detalle: 'Consultas para el directorio. Esta pantalla se detallará en una siguiente iteración.',
    },
  },
  {
    path: 'directorio/usuarios',
    name: 'dir-usuarios',
    component: UsuariosPermisosView,
    meta: {
      titulo: 'Usuarios y permisos',
      rol: 'directorio',
    },
  },
  {
    path: 'directorio/auditoria',
    name: 'dir-auditoria',
    component: () => import('../views/directorio/AuditoriaView.vue'),
    meta: {
      titulo: 'Auditoría',
      rol: 'directorio',
    },
  },
  {
    path: 'directorio/configuracion',
    name: 'dir-configuracion',
    component: () => import('../views/directorio/ConfiguracionView.vue'),
    meta: {
      titulo: 'Configuración',
      rol: 'directorio',
    },
  },
]

export const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/login', name: 'login', component: LoginView, meta: { titulo: 'Ingreso' } },
    { path: '/activar', name: 'activar-cuenta', component: ActivacionCuentaView, meta: { titulo: 'Activar cuenta' } },
    { path: '/recuperar', name: 'recuperar-acceso', component: RecuperarAccesoView, meta: { titulo: 'Recuperar acceso' } },
    {
      path: '/recuperar/confirmar',
      name: 'recuperar-confirmar',
      component: RecuperarConfirmarView,
      meta: { titulo: 'Nueva contraseña' },
    },
    {
      path: '/',
      component: AppLayout,
      meta: { requiereSesion: true },
      children: [
        {
          path: '',
          redirect: () => (rol.value === 'socio' ? '/socio' : '/directorio'),
        },
        ...socio,
        ...directorio,
      ],
    },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
  scrollBehavior() {
    return { top: 0 }
  },
})

router.beforeEach((to) => {
  if (to.meta.requiereSesion && !autenticado.value) return { name: 'login' }
  if (to.name === 'login' && autenticado.value) {
    return { name: rol.value === 'socio' ? 'socio-inicio' : 'dir-inicio' }
  }
  if (to.meta.rol && autenticado.value && to.meta.rol !== rol.value) {
    return { name: rol.value === 'socio' ? 'socio-inicio' : 'dir-inicio' }
  }
  return true
})

router.afterEach((to) => {
  const titulo = typeof to.meta.titulo === 'string' ? to.meta.titulo : 'Inicio'
  document.title = `${titulo} | Comité de Bienestar`
})
