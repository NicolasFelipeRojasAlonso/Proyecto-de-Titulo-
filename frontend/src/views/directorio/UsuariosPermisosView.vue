<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { computed, onMounted, ref } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import EmptyState from '../../components/EmptyState.vue'
import DelegacionesSeguridad from '../../components/DelegacionesSeguridad.vue'
import PoliticasMatriz from '../../components/PoliticasMatriz.vue'
import FichaUsuarioSeguridad from '../../components/FichaUsuarioSeguridad.vue'
import {
  EVIDENCIA_DEMO_ID,
  asignarCupo,
  buscarUsuariosSeguridad,
  esConflicto409,
  fetchCuposDirectivos,
  habilitarCupo,
  revocarCupo,
  suspenderCupo,
  transferirPresidencia,
  EVIDENCIA_PRESIDENCIA_ID,
  type CupoDirectivo,
} from '../../api/seguridad'
import { refrescarCapacidadesSesion, usuario } from '../../composables/useSession'
import type { Tono } from '../../types'

const cupos = ref<CupoDirectivo[]>([])
const versionControl = ref(0)
const contadores = ref<Record<string, number>>({})
const cargando = ref(true)
const error = ref('')
const avisoConflicto = ref('')

const filtroCupo = ref<number | 'todos'>('todos')
const filtroEstado = ref<string>('todos')

const modal = ref<'asignar' | 'habilitar' | 'suspender' | 'revocar' | 'transferir' | null>(null)
const cupoActivo = ref<CupoDirectivo | null>(null)
const motivo = ref('')
const busquedaUsuario = ref('')
const usuariosBusqueda = ref<{ id: number; nombre: string; email: string }[]>([])
const usuarioSeleccionado = ref<number | null>(null)
const rolesSeleccionados = ref<string[]>([])
const procesando = ref(false)
const usuarioFichaId = ref<number | null>(null)
const busquedaFicha = ref('')
const usuariosFicha = ref<{ id: number; nombre: string; email: string }[]>([])

const PERMISOS = {
  consultar: 'seguridad.cupo.consultar',
  asignar: 'seguridad.cupo.asignar',
  habilitar: 'seguridad.cupo.habilitar',
  suspender: 'seguridad.cupo.suspender',
  revocar: 'seguridad.cupo.revocar',
  buscarUsuario: 'seguridad.usuario.consultar',
  transferirPresidencia: 'seguridad.presidencia.transferir',
} as const

function tienePermiso(codigo: string): boolean {
  const lista = usuario.value?.capacidades_m11?.permisos ?? []
  return lista.some((p) => p.codigo === codigo)
}

function claveIdempotencia(prefijo: string) {
  return `${prefijo}-${cupoActivo.value?.cupo ?? 'x'}-${crypto.randomUUID()}`
}

async function recargar() {
  cargando.value = true
  error.value = ''
  try {
    const resp = await fetchCuposDirectivos()
    cupos.value = resp.data
    versionControl.value = resp.meta.version_control
    contadores.value = resp.meta.contadores
  } catch {
    error.value = 'No fue posible cargar los cupos directivos.'
  } finally {
    cargando.value = false
  }
}

onMounted(async () => {
  try {
    await refrescarCapacidadesSesion()
  } catch {
    /* sesión ya cargada en layout */
  }
  await recargar()
})

const visibles = computed(() =>
  cupos.value.filter((c) => {
    const cupoOk = filtroCupo.value === 'todos' || c.cupo === filtroCupo.value
    const estadoOk = filtroEstado.value === 'todos' || c.estado_visible === filtroEstado.value
    return cupoOk && estadoOk
  }),
)

function tonoEstado(estado: string): Tono {
  if (estado === 'HABILITADO') return 'agro'
  if (estado === 'RESERVADO') return 'tradicion'
  if (estado === 'SUSPENDIDO') return 'energia'
  return 'neutral'
}

function puedeAsignar(c: CupoDirectivo) {
  return c.cupo >= 2 && c.cupo <= 7 && ['VACANTE', 'EXPIRADO'].includes(c.estado_visible) && tienePermiso(PERMISOS.asignar)
}

function puedeHabilitar(c: CupoDirectivo) {
  return (
    c.cupo >= 2 &&
    c.cupo <= 7 &&
    ['RESERVADO', 'SUSPENDIDO'].includes(c.estado_visible) &&
    c.ocupacion_id &&
    tienePermiso(PERMISOS.habilitar)
  )
}

function puedeSuspender(c: CupoDirectivo) {
  return c.cupo >= 2 && c.cupo <= 7 && c.estado_visible === 'HABILITADO' && c.ocupacion_id && tienePermiso(PERMISOS.suspender)
}

function puedeRevocar(c: CupoDirectivo) {
  return (
    c.cupo >= 2 &&
    c.cupo <= 7 &&
    c.ocupacion_id &&
    ['RESERVADO', 'HABILITADO', 'SUSPENDIDO'].includes(c.estado_visible) &&
    tienePermiso(PERMISOS.revocar)
  )
}

function puedeTransferirPresidencia(c: CupoDirectivo) {
  return c.cupo === 1 && c.estado_visible === 'HABILITADO' && tienePermiso(PERMISOS.transferirPresidencia)
}

const sucesorSeleccionado = computed(() => usuariosBusqueda.value.find((u) => u.id === usuarioSeleccionado.value))

const cupoLiberadoPreview = computed(() => {
  if (!usuarioSeleccionado.value) return null
  const plaza = cupos.value.find((c) => c.usuario_id === usuarioSeleccionado.value && c.cupo !== 1)
  return plaza?.cupo ?? null
})

function abrir(tipo: typeof modal.value, c: CupoDirectivo) {
  cupoActivo.value = c
  modal.value = tipo
  motivo.value = ''
  busquedaUsuario.value = ''
  usuariosBusqueda.value = []
  usuarioSeleccionado.value = null
  rolesSeleccionados.value = c.roles_admitidos.length === 1 ? [...c.roles_admitidos] : []
}

function cerrarModal() {
  modal.value = null
  cupoActivo.value = null
}

async function buscarUsuariosFicha() {
  if (!tienePermiso(PERMISOS.buscarUsuario)) return
  const resp = await buscarUsuariosSeguridad(busquedaFicha.value)
  usuariosFicha.value = resp.data
  if (resp.data.length === 1) usuarioFichaId.value = resp.data[0].id
}

async function buscarUsuarios() {
  if (!tienePermiso(PERMISOS.buscarUsuario)) return
  const resp = await buscarUsuariosSeguridad(busquedaUsuario.value)
  usuariosBusqueda.value = resp.data
}

async function manejarConflicto(err: unknown) {
  if (esConflicto409(err)) {
    avisoConflicto.value = `${err.message} (${err.code ?? '409'}). Se actualizó el estado del cupo; revise antes de reintentar.`
    await recargar()
    cerrarModal()
    return true
  }
  return false
}

async function confirmarAccion() {
  if (!cupoActivo.value || !modal.value) return
  procesando.value = true
  avisoConflicto.value = ''
  const c = cupoActivo.value
  const v = versionControl.value
  try {
    if (modal.value === 'asignar') {
      if (!usuarioSeleccionado.value) return
      const res = await asignarCupo(
        c.cupo,
        {
          version_control: v,
          usuario_id: usuarioSeleccionado.value,
          desde_at: new Date().toISOString(),
          motivo: motivo.value,
          evidencia_id: EVIDENCIA_DEMO_ID,
        },
        claveIdempotencia('asignar'),
      )
      versionControl.value = Number(res.data.version_control ?? v)
    }
    if (modal.value === 'habilitar' && c.ocupacion_id) {
      const roles = rolesSeleccionados.value.length ? rolesSeleccionados.value : c.roles_admitidos
      const res = await habilitarCupo(
        c.cupo,
        {
          version_control: v,
          ocupacion_id: c.ocupacion_id,
          roles_codigos: roles,
          motivo: motivo.value || 'Habilitación',
          evidencia_id: EVIDENCIA_DEMO_ID,
        },
        claveIdempotencia('habilitar'),
      )
      versionControl.value = Number(res.data.version_control ?? v)
    }
    if (modal.value === 'suspender' && c.ocupacion_id) {
      const res = await suspenderCupo(
        c.cupo,
        {
          version_control: v,
          ocupacion_id: c.ocupacion_id,
          motivo: motivo.value || 'Suspensión',
          evidencia_id: EVIDENCIA_DEMO_ID,
        },
        claveIdempotencia('suspender'),
      )
      versionControl.value = Number(res.data.version_control ?? v)
    }
    if (modal.value === 'revocar' && c.ocupacion_id) {
      const res = await revocarCupo(
        c.cupo,
        {
          version_control: v,
          ocupacion_id: c.ocupacion_id,
          motivo: motivo.value || 'Revocación',
          evidencia_id: EVIDENCIA_DEMO_ID,
        },
        claveIdempotencia('revocar'),
      )
      versionControl.value = Number(res.data.version_control ?? v)
    }
    if (modal.value === 'transferir' && usuarioSeleccionado.value) {
      const res = await transferirPresidencia(
        {
          version_control: v,
          usuario_sucesor_id: usuarioSeleccionado.value,
          evidencia_id: EVIDENCIA_PRESIDENCIA_ID,
          motivo: motivo.value || 'Transferencia de Presidencia',
        },
        claveIdempotencia('transferir'),
      )
      versionControl.value = Number(res.data.version_control ?? v)
    }
    cerrarModal()
    await recargar()
    await refrescarCapacidadesSesion()
  } catch (err) {
    if (!(await manejarConflicto(err))) {
      error.value = err instanceof Error ? err.message : 'No se pudo completar la acción.'
    }
  } finally {
    procesando.value = false
  }
}

const resumenContadores = computed(() => {
  const c = contadores.value
  const ocupados = (c.habilitados ?? 0) + (c.reservados ?? 0) + (c.suspendidos ?? 0)
  return `${ocupados} de 7 cupos con ocupación visible · ${c.habilitados ?? 0} habilitados · ${c.reservados ?? 0} reservados`
})
</script>

<template>
  <PageHeader descripcion="Cupos directivos del Comité (M11). El cupo 1 es consulta de administración; las acciones de ciclo aplican a los cupos 2–7." />

  <p v-if="avisoConflicto" class="form-error" role="alert" data-testid="aviso-conflicto">{{ avisoConflicto }}</p>
  <p v-if="error" class="form-error" role="alert">{{ error }}</p>
  <p v-if="cargando" class="loading-state muted" role="status">Cargando cupos…</p>

  <template v-else>
    <p class="muted" data-testid="contadores-cupos">{{ resumenContadores }} · control v{{ versionControl }}</p>

    <div class="filters filters--wrap" role="group" aria-label="Filtrar cupos">
      <label class="field field--inline">
        <span>Cupo</span>
        <select v-model="filtroCupo">
          <option value="todos">Todos</option>
          <option v-for="n in 7" :key="n" :value="n">{{ n }}</option>
        </select>
      </label>
      <label class="field field--inline">
        <span>Estado</span>
        <select v-model="filtroEstado">
          <option value="todos">Todos</option>
          <option value="VACANTE">Vacante</option>
          <option value="RESERVADO">Reservado</option>
          <option value="HABILITADO">Habilitado</option>
          <option value="SUSPENDIDO">Suspendido</option>
          <option value="EXPIRADO">Expirado</option>
        </select>
      </label>
    </div>

    <EmptyState v-if="visibles.length === 0" titulo="Sin coincidencias" descripcion="Ajuste los filtros de cupo o estado." />

    <TableScroll acciones-fijas v-else class="table-wrap">
      <table class="data" data-testid="tabla-cupos">
        <thead>
          <tr>
            <th>Cupo</th>
            <th>Titular</th>
            <th>Rol(es)</th>
            <th>Vigencia</th>
            <th>Estado</th>
            <th>Acciones</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="c in visibles" :key="c.cupo" :data-testid="`cupo-fila-${c.cupo}`">
            <td>
              {{ c.cupo }}
              <span v-if="c.reservado_admin" class="muted"> (Presidencia)</span>
            </td>
            <td>
              <template v-if="c.usuario_nombre">
                {{ c.usuario_nombre }}
                <span class="muted block">{{ c.usuario_email }}</span>
              </template>
              <span v-else class="muted">—</span>
            </td>
            <td>{{ c.roles_activos.length ? c.roles_activos.join(', ') : '—' }}</td>
            <td class="muted">
              <span v-if="c.desde_at">Desde {{ c.desde_at }}</span>
              <span v-if="c.hasta_at"> · Hasta {{ c.hasta_at }}</span>
              <span v-if="!c.desde_at">—</span>
            </td>
            <td><StatusBadge :tono="tonoEstado(c.estado_visible)" :texto="c.estado_visible" /></td>
            <td class="acciones-cupo">
              <button v-if="puedeAsignar(c)" type="button" data-testid="accion-reservar" @click="abrir('asignar', c)">Reservar</button>
              <button v-if="puedeHabilitar(c)" type="button" data-testid="accion-habilitar" @click="abrir('habilitar', c)">
                {{ c.estado_visible === 'SUSPENDIDO' ? 'Reactivar' : 'Habilitar' }}
              </button>
              <button v-if="puedeSuspender(c)" type="button" data-testid="accion-suspender" @click="abrir('suspender', c)">Suspender</button>
              <button v-if="puedeRevocar(c)" type="button" data-testid="accion-revocar" @click="abrir('revocar', c)">Revocar</button>
              <button
                v-if="puedeTransferirPresidencia(c)"
                type="button"
                data-testid="accion-transferir-presidencia"
                @click="abrir('transferir', c)"
              >
                Transferir Presidencia
              </button>
              <span v-if="c.reservado_admin && !puedeTransferirPresidencia(c)" class="muted">Solo consulta</span>
            </td>
          </tr>
        </tbody>
      </table>
    </TableScroll>

    <div class="card stack" data-testid="panel-busqueda-ficha">
      <h2 class="h-section">Consultar ficha</h2>
      <div class="filters filters--wrap">
        <label class="field">
          <span>Usuario</span>
          <input v-model="busquedaFicha" type="search" data-testid="input-buscar-ficha" @keyup.enter.prevent="buscarUsuariosFicha" />
        </label>
        <button type="button" class="btn-secondary" @click="buscarUsuariosFicha">Buscar</button>
        <label v-if="usuariosFicha.length" class="field">
          <span>Seleccionar</span>
          <select v-model="usuarioFichaId" data-testid="select-usuario-ficha">
            <option :value="null">—</option>
            <option v-for="u in usuariosFicha" :key="u.id" :value="u.id">{{ u.nombre }}</option>
          </select>
        </label>
      </div>
      <FichaUsuarioSeguridad :usuario-id="usuarioFichaId" />
    </div>

    <PoliticasMatriz
      :version-control="versionControl"
      @version="versionControl = $event"
      @conflicto="avisoConflicto = $event"
    />

    <DelegacionesSeguridad
      :version-control="versionControl"
      @version="versionControl = $event"
      @conflicto="avisoConflicto = $event"
    />
  </template>

  <dialog v-if="modal" v-focus-dialog open aria-modal="true" aria-labelledby="titulo-accion-cupo" @keydown.esc="modal = null" class="modal-cupo" :data-testid="`modal-${modal}`">
    <form class="card stack" @submit.prevent="confirmarAccion">
      <h2 id="titulo-accion-cupo" style="margin: 0; font-size: 1.1rem">
        {{
          modal === 'asignar'
            ? 'Reservar cupo'
            : modal === 'habilitar'
              ? 'Habilitar'
              : modal === 'suspender'
                ? 'Suspender'
                : modal === 'transferir'
                  ? 'Transferir Presidencia'
                  : 'Revocar'
        }}
        <template v-if="modal !== 'transferir'">{{ cupoActivo?.cupo }}</template>
      </h2>

      <template v-if="modal === 'asignar' || modal === 'transferir'">
        <label class="field">
          <span>Buscar cuenta</span>
          <input v-model="busquedaUsuario" type="search" @keyup.enter.prevent="buscarUsuarios" />
        </label>
        <button type="button" class="btn-secondary" :disabled="!tienePermiso(PERMISOS.buscarUsuario)" @click="buscarUsuarios">
          Buscar
        </button>
        <select v-model="usuarioSeleccionado" aria-label="Usuario seleccionado" required>
          <option :value="null">Seleccione usuario</option>
          <option v-for="u in usuariosBusqueda" :key="u.id" :value="u.id">{{ u.nombre }} ({{ u.email }})</option>
        </select>
        <template v-if="modal === 'transferir' && sucesorSeleccionado">
          <p class="muted">
            Sucesor: <strong>{{ sucesorSeleccionado.nombre }}</strong> ({{ sucesorSeleccionado.email }})
          </p>
          <p class="muted">
            Acto autorizado #{{ EVIDENCIA_PRESIDENCIA_ID }}
            <span v-if="cupoLiberadoPreview"> · Se liberará el cupo {{ cupoLiberadoPreview }}</span>
            <span v-else> · Sin otro cupo vigente que liberar</span>
          </p>
        </template>
      </template>

      <template v-if="modal === 'habilitar'">
        <fieldset v-if="(cupoActivo?.roles_admitidos.length ?? 0) > 1">
          <legend>Roles admitidos</legend>
          <label v-for="rol in cupoActivo?.roles_admitidos ?? []" :key="rol" class="field field--check">
            <input v-model="rolesSeleccionados" type="checkbox" :value="rol" />
            {{ rol }}
          </label>
        </fieldset>
        <p v-else class="muted">Rol: {{ cupoActivo?.roles_admitidos[0] ?? '—' }}</p>
      </template>

      <label class="field">
        <span>Motivo</span>
        <textarea v-model="motivo" rows="2" maxlength="500" :required="modal !== 'habilitar'"></textarea>
      </label>
      <p v-if="modal !== 'transferir'" class="muted">Evidencia demo #{{ EVIDENCIA_DEMO_ID }}</p>

      <div class="stack stack--row">
        <button type="submit" class="btn-primary" :disabled="procesando">Confirmar</button>
        <button type="button" class="btn-secondary" @click="cerrarModal">Cancelar</button>
      </div>
    </form>
  </dialog>
</template>

<style scoped>
.acciones-cupo {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
}
.modal-cupo {
  border: none;
  padding: 0;
  max-width: 28rem;
  width: 100%;
  background: transparent;
}
.modal-cupo::backdrop {
  background: rgb(20 35 55 / 45%);
}
.filters--wrap {
  flex-wrap: wrap;
  gap: 0.75rem;
  margin-bottom: 0.9rem;
}
.field--inline {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}
.block {
  display: block;
}
</style>