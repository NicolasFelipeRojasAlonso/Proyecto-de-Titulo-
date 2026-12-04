<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import PageHeader from '../../components/PageHeader.vue'
import StatStrip from '../../components/StatStrip.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { fetchSolicitudesDirectorio } from '../../api/reembolso'
import { fetchSociosDirectorio } from '../../api/socios'
import EmptyState from '../../components/EmptyState.vue'
import type { EstadoSolicitud, Solicitud } from '../../types'
import {
  clp,
  etiquetaSolicitud,
  etiquetaUrgencia,
  fechaCorta,
  tonoSolicitud,
  urgenciaDias,
} from '../../utils/formato'

const filtro = ref<'todas' | 'pendiente' | 'observada' | 'en_revision'>('todas')
const busqueda = ref('')

const solicitudes = ref<Solicitud[]>([])
const sociosActivos = ref<number | null>(null)
const cargando = ref(true)
const error = ref('')
const errorSocios = ref('')
onMounted(async () => {
  const [bandeja, socios] = await Promise.allSettled([fetchSolicitudesDirectorio(), fetchSociosDirectorio()])
  if (bandeja.status === 'fulfilled') solicitudes.value = bandeja.value
  else error.value = 'No fue posible cargar el resumen de solicitudes.'
  if (socios.status === 'fulfilled') sociosActivos.value = socios.value.filter((s) => s.estado === 'activo').length
  else errorSocios.value = 'No fue posible consultar el total de socios activos.'
  cargando.value = false
})
const indicadores = computed(() => [
  { label: 'Solicitudes pendientes', value: String(solicitudes.value.filter((s) => s.estado === 'pendiente').length) },
  { label: 'Observadas', value: String(solicitudes.value.filter((s) => s.estado === 'observada').length) },
  { label: 'Pagos pendientes', value: String(solicitudes.value.filter((s) => s.estado === 'aprobada' || s.estado === 'pago_pendiente').length) },
  { label: 'Socios activos', value: sociosActivos.value === null ? '—' : String(sociosActivos.value) },
])

const atencion = computed(() => {
  const base = solicitudes.value.filter((item) => ['pendiente', 'en_revision', 'observada'].includes(item.estado))
  return base.filter((item) => {
    const okFiltro =
      filtro.value === 'todas' ||
      (filtro.value === 'pendiente' && item.estado === 'pendiente') ||
      (filtro.value === 'observada' && item.estado === 'observada') ||
      (filtro.value === 'en_revision' && item.estado === 'en_revision')
    const texto = `${item.socio} ${item.tipo}`.toLowerCase()
    return okFiltro && texto.includes(busqueda.value.trim().toLowerCase())
  })
})

function estadoLabel(estado: EstadoSolicitud) {
  return etiquetaSolicitud(estado)
}
</script>

<template>
  <PageHeader descripcion="Resumen operativo del Comité de Bienestar." />

  <p v-if="cargando" class="loading-state" role="status">Cargando resumen…</p>
  <p v-else-if="error" class="form-error" role="alert">{{ error }}</p>
  <template v-else>
    <p v-if="errorSocios" class="note" role="status">{{ errorSocios }}</p>
    <StatStrip :items="indicadores" />

    <div class="section-head">
      <h2>Solicitudes que requieren atención</h2>
    </div>

    <div class="toolbar">
      <div class="filters" role="group" aria-label="Filtrar solicitudes">
        <button type="button" :aria-pressed="filtro === 'todas'" @click="filtro = 'todas'">Todas</button>
        <button type="button" :aria-pressed="filtro === 'pendiente'" @click="filtro = 'pendiente'">
          Pendientes
        </button>
        <button type="button" :aria-pressed="filtro === 'observada'" @click="filtro = 'observada'">
          Observadas
        </button>
      </div>
      <label class="field">
        <span class="sr-only">Buscar</span>
        <input v-model="busqueda" type="search" placeholder="Buscar socio o tipo…" />
      </label>
    </div>

    <EmptyState v-if="atencion.length === 0" titulo="Sin solicitudes que requieran atención" descripcion="Revise los filtros o consulte la bandeja de solicitudes." />
    <TableScroll acciones-fijas v-else class="table-wrap table-wrap--wide solo-tabla">
      <table class="data">
        <thead>
          <tr>
            <th>Socio</th>
            <th>Tipo</th>
            <th>Ingreso</th>
            <th>Antigüedad</th>
            <th>Monto</th>
            <th>Estado</th>
            <th>Acción</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in atencion" :key="item.id">
            <td>{{ item.socio }}</td>
            <td>{{ item.tipo }}</td>
            <td>{{ fechaCorta(item.fecha) }}</td>
            <td>
              <span :class="`dias dias--${urgenciaDias(item.diasPendientes)}`">
                {{ item.diasPendientes }} d · {{ etiquetaUrgencia(item.diasPendientes) }}
              </span>
            </td>
            <td>{{ clp(item.monto) }}</td>
            <td>
              <StatusBadge :texto="estadoLabel(item.estado)" :tono="tonoSolicitud(item.estado)" />
            </td>
            <td>
              <RouterLink class="btn btn-secondary btn-sm" :to="`/directorio/solicitudes/${item.id}`">
                Revisar
              </RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
    </TableScroll>

    <div v-if="atencion.length" class="solo-tarjetas">
      <article v-for="item in atencion" :key="item.id" class="record">
        <header>
          <strong>{{ item.socio }}</strong>
          <StatusBadge :texto="estadoLabel(item.estado)" :tono="tonoSolicitud(item.estado)" />
        </header>
        <dl>
          <div>
            <dt>Tipo</dt>
            <dd>{{ item.tipo }}</dd>
          </div>
          <div>
            <dt>Ingreso</dt>
            <dd>{{ fechaCorta(item.fecha) }}</dd>
          </div>
          <div>
            <dt>Antigüedad</dt>
            <dd :class="`dias dias--${urgenciaDias(item.diasPendientes)}`">
              {{ item.diasPendientes }} días
            </dd>
          </div>
          <div>
            <dt>Monto</dt>
            <dd>{{ clp(item.monto) }}</dd>
          </div>
        </dl>
        <RouterLink class="btn btn-secondary btn-sm" :to="`/directorio/solicitudes/${item.id}`">Revisar</RouterLink>
      </article>
    </div>
  </template>
</template>
