<script setup lang="ts">
import TableScroll from './TableScroll.vue'
import { computed, onMounted, ref } from 'vue'
import {
  EVIDENCIA_DELEGACION_ID,
  esConflicto409,
  fetchCuposDirectivos,
  fetchDelegaciones,
  fetchDelegacionesElegibles,
  otorgarDelegacion,
  revocarDelegacion,
  type CupoDirectivo,
  type DelegacionFila,
} from '../api/seguridad'
import { refrescarCapacidadesSesion, usuario } from '../composables/useSession'

const props = defineProps<{ versionControl: number }>()
const emit = defineEmits<{ (e: 'version', v: number): void; (e: 'conflicto', msg: string): void }>()

const delegaciones = ref<DelegacionFila[]>([])
const cupos = ref<CupoDirectivo[]>([])
const filtroVigencia = ref('vigente')
const cargando = ref(false)
const modal = ref<'otorgar' | 'revocar' | null>(null)
const delegacionActiva = ref<DelegacionFila | null>(null)
const ocupacionDestinoId = ref<number | null>(null)
const elegibles = ref<{ permiso_codigo: string; alcances: string[] }[]>([])
const permisoCodigo = ref('')
const alcance = ref('')
const motivo = ref('')
const hastaAt = ref('')
const procesando = ref(false)

const PERMISOS = {
  consultar: 'seguridad.delegacion.consultar',
  otorgar: 'seguridad.delegacion.otorgar',
  revocar: 'seguridad.delegacion.revocar',
} as const

function tienePermiso(codigo: string) {
  return (usuario.value?.capacidades_m11?.permisos ?? []).some((p) => p.codigo === codigo)
}

const cuposDelegables = computed(() =>
  cupos.value.filter((c) => c.cupo >= 2 && c.cupo <= 7 && c.estado_visible === 'HABILITADO' && c.ocupacion_id),
)

async function recargar() {
  if (!tienePermiso(PERMISOS.consultar)) return
  cargando.value = true
  try {
    const resp = await fetchDelegaciones({ vigencia: filtroVigencia.value })
    delegaciones.value = resp.data
    emit('version', resp.meta.version_control)
  } finally {
    cargando.value = false
  }
}

onMounted(async () => {
  if (tienePermiso(PERMISOS.consultar)) {
    const c = await fetchCuposDirectivos()
    cupos.value = c.data
    await recargar()
  }
})

function clave(prefijo: string) {
  return `${prefijo}-${crypto.randomUUID()}`
}

async function abrirOtorgar() {
  modal.value = 'otorgar'
  ocupacionDestinoId.value = cuposDelegables.value[0]?.ocupacion_id ?? null
  permisoCodigo.value = ''
  alcance.value = ''
  motivo.value = ''
  hastaAt.value = new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 16)
  elegibles.value = []
  if (ocupacionDestinoId.value) await cargarElegibles()
}

async function cargarElegibles() {
  if (!ocupacionDestinoId.value) return
  const resp = await fetchDelegacionesElegibles(ocupacionDestinoId.value)
  elegibles.value = resp.data
  if (resp.data[0]) {
    permisoCodigo.value = resp.data[0].permiso_codigo
    alcance.value = resp.data[0].alcances[0] ?? ''
  }
}

function abrirRevocar(d: DelegacionFila) {
  delegacionActiva.value = d
  modal.value = 'revocar'
  motivo.value = ''
}

function cerrar() {
  modal.value = null
  delegacionActiva.value = null
}

async function confirmar() {
  procesando.value = true
  try {
    if (modal.value === 'otorgar' && ocupacionDestinoId.value && permisoCodigo.value && alcance.value) {
      const res = await otorgarDelegacion(
        {
          version_control: props.versionControl,
          ocupacion_destino_id: ocupacionDestinoId.value,
          permiso_codigo: permisoCodigo.value,
          alcance: alcance.value,
          desde_at: new Date().toISOString(),
          hasta_at: new Date(hastaAt.value).toISOString(),
          evidencia_id: EVIDENCIA_DELEGACION_ID,
          motivo: motivo.value || 'Delegación demo',
        },
        clave('deleg-otorgar'),
      )
      emit('version', Number(res.data.version_control ?? props.versionControl))
    }
    if (modal.value === 'revocar' && delegacionActiva.value) {
      const res = await revocarDelegacion(
        delegacionActiva.value.id,
        { version_control: props.versionControl, motivo: motivo.value || 'Revocación demo' },
        clave('deleg-revocar'),
      )
      emit('version', Number(res.data.version_control ?? props.versionControl))
    }
    cerrar()
    await recargar()
    await refrescarCapacidadesSesion()
  } catch (err) {
    if (esConflicto409(err)) emit('conflicto', `${err.message} (${err.code ?? '409'})`)
  } finally {
    procesando.value = false
  }
}
</script>

<template>
  <section v-if="tienePermiso(PERMISOS.consultar)" class="delegaciones" data-testid="seccion-delegaciones">
    <h2 class="panel__title">Delegaciones</h2>
    <div class="filters filters--wrap" aria-label="Filtrar delegaciones">
      <label class="field field--inline">
        <span>Vigencia</span>
        <select v-model="filtroVigencia" data-testid="filtro-vigencia-deleg" @change="recargar">
          <option value="vigente">Vigente</option>
          <option value="vencida">Vencida</option>
          <option value="revocado">Revocado</option>
          <option value="todas">Todas</option>
        </select>
      </label>
      <button
        v-if="tienePermiso(PERMISOS.otorgar)"
        type="button"
        data-testid="accion-otorgar-delegacion"
        @click="abrirOtorgar"
      >
        Otorgar delegación
      </button>
    </div>

    <p v-if="cargando" class="loading-state muted" role="status">Cargando delegaciones…</p>
    <TableScroll v-else>
      <table class="data" data-testid="tabla-delegaciones">
      <thead>
        <tr>
          <th>Destinatario</th>
          <th>Permiso</th>
          <th>Alcance</th>
          <th>Vigencia</th>
          <th>Estado</th>
          <th />
        </tr>
      </thead>
      <tbody>
        <tr v-for="d in delegaciones" :key="d.id" :data-testid="`delegacion-fila-${d.id}`">
          <td>{{ d.destinatario.nombre }} <span class="muted">(cupo {{ d.destinatario.cupo }})</span></td>
          <td>{{ d.permiso_codigo }}</td>
          <td>{{ d.alcance }}</td>
          <td class="muted">{{ d.desde_at }} → {{ d.hasta_at ?? '∞' }}</td>
          <td>{{ d.estado_vigencia }}</td>
          <td>
            <button
              v-if="tienePermiso(PERMISOS.revocar) && d.estado_vigencia === 'VIGENTE'"
              type="button"
              data-testid="accion-revocar-delegacion"
              @click="abrirRevocar(d)"
            >
              Revocar
            </button>
          </td>
        </tr>
      </tbody>
    </table>
    </TableScroll>
  </section>

  <dialog v-if="modal" v-focus-dialog open aria-modal="true" aria-labelledby="titulo-accion-delegacion" @keydown.esc="modal = null" class="modal-cupo" :data-testid="`modal-delegacion-${modal}`">
    <form class="card stack" @submit.prevent="confirmar">
      <h2 id="titulo-accion-delegacion" style="margin: 0; font-size: 1.1rem">{{ modal === 'otorgar' ? 'Otorgar delegación' : 'Revocar delegación' }}</h2>
      <template v-if="modal === 'otorgar'">
        <label class="field">
          <span>Ocupación destino</span>
          <select v-model="ocupacionDestinoId" required data-testid="select-ocupacion-destino" @change="cargarElegibles">
            <option v-for="c in cuposDelegables" :key="c.ocupacion_id!" :value="c.ocupacion_id">
              Cupo {{ c.cupo }} — {{ c.usuario_nombre }}
            </option>
          </select>
        </label>
        <label class="field">
          <span>Permiso</span>
          <select v-model="permisoCodigo" required data-testid="select-permiso-delegable" @change="alcance = elegibles.find((e) => e.permiso_codigo === permisoCodigo)?.alcances[0] ?? ''">
            <option v-for="e in elegibles" :key="e.permiso_codigo" :value="e.permiso_codigo">{{ e.permiso_codigo }}</option>
          </select>
        </label>
        <label class="field">
          <span>Alcance</span>
          <select v-model="alcance" required data-testid="select-alcance-delegable">
            <option v-for="a in elegibles.find((e) => e.permiso_codigo === permisoCodigo)?.alcances ?? []" :key="a" :value="a">{{ a }}</option>
          </select>
        </label>
        <label class="field">
          <span>Hasta (UTC)</span>
          <input v-model="hastaAt" type="datetime-local" required />
        </label>
        <p class="muted">Respaldo #{{ EVIDENCIA_DELEGACION_ID }}</p>
      </template>
      <template v-else-if="delegacionActiva">
        <p class="muted">
          {{ delegacionActiva.permiso_codigo }} · {{ delegacionActiva.destinatario.nombre }}
        </p>
      </template>
      <label class="field">
        <span>Motivo</span>
        <textarea v-model="motivo" rows="2" maxlength="500" required />
      </label>
      <div class="stack stack--row">
        <button type="submit" class="btn-primary" :disabled="procesando">Confirmar</button>
        <button type="button" class="btn-secondary" @click="cerrar">Cancelar</button>
      </div>
    </form>
  </dialog>
</template>

<style scoped>
.delegaciones {
  margin-top: 2rem;
}
.panel__title {
  font-size: 1.05rem;
  margin-bottom: 0.75rem;
}
</style>