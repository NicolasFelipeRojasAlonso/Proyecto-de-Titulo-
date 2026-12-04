<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import EmptyState from '../../components/EmptyState.vue'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { fetchSolicitudesDirectorio } from '../../api/reembolso'
import type { EstadoSolicitud, Solicitud } from '../../types'
import {
  clp,
  etiquetaSolicitud,
  etiquetaUrgencia,
  fechaCorta,
  solicitudAbierta,
  tonoSolicitud,
  urgenciaDias,
} from '../../utils/formato'

const filtros: { id: 'todas' | EstadoSolicitud; label: string }[] = [
  { id: 'todas', label: 'Todas' },
  { id: 'pendiente', label: 'Pendiente' },
  { id: 'en_revision', label: 'En revisión' },
  { id: 'observada', label: 'Observada' },
  { id: 'aprobada', label: 'Aprobada' },
  { id: 'pago_pendiente', label: 'Pago pendiente' },
  { id: 'pagada', label: 'Pagada' },
  { id: 'rechazada', label: 'Rechazada' },
]

const filtro = ref<(typeof filtros)[number]['id']>('todas')
const busqueda = ref('')
const solicitudes = ref<Solicitud[]>([])
const cargando = ref(true)
const error = ref('')

onMounted(async () => {
  try {
    solicitudes.value = await fetchSolicitudesDirectorio()
  } catch {
    error.value = 'No fue posible cargar la bandeja de solicitudes.'
  } finally {
    cargando.value = false
  }
})

const visibles = computed(() =>
  solicitudes.value.filter((item) => {
    const coincideEstado = filtro.value === 'todas' || item.estado === filtro.value
    const texto = `${item.socio} ${item.tipo} ${item.id}`.toLowerCase()
    return coincideEstado && texto.includes(busqueda.value.trim().toLowerCase())
  }),
)
</script>

<template>
  <PageHeader descripcion="Bandeja de revisión y seguimiento de solicitudes." />

  <p v-if="cargando" class="loading-state muted" role="status">Cargando bandeja…</p>
  <p v-else-if="error" class="form-error" role="alert">{{ error }}</p>

  <template v-else>
    <div class="stack" style="margin-bottom: 0.9rem">
      <label class="field">
        <span>Buscar</span>
        <input v-model="busqueda" type="search" placeholder="Socio, tipo o número" />
      </label>
      <div class="filters" role="group" aria-label="Filtrar por estado">
        <button
          v-for="item in filtros"
          :key="item.id"
          type="button"
          :aria-pressed="filtro === item.id"
          @click="filtro = item.id"
        >
          {{ item.label }}
        </button>
      </div>
    </div>

    <EmptyState
      v-if="visibles.length === 0"
      titulo="Sin resultados"
      descripcion="Pruebe con otro estado o quite el texto de búsqueda."
    />

    <template v-else>
      <TableScroll acciones-fijas class="table-wrap table-wrap--hero solo-tabla">
        <table class="data">
          <thead>
            <tr>
              <th>N°</th>
              <th>Socio</th>
              <th>Tipo</th>
              <th>Fecha</th>
              <th>Días</th>
              <th>Monto</th>
              <th>Estado</th>
              <th>Acción</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in visibles" :key="item.id">
              <td>#{{ item.id }}</td>
              <td>{{ item.socio }}</td>
              <td>{{ item.tipo }}</td>
              <td>{{ fechaCorta(item.fecha) }}</td>
              <td>
                <span v-if="solicitudAbierta(item.estado)" :class="`dias dias--${urgenciaDias(item.diasPendientes)}`">
                  {{ item.diasPendientes }} días · {{ etiquetaUrgencia(item.diasPendientes) }}
                </span>
                <span v-else class="muted">Cerrada</span>
              </td>
              <td>{{ clp(item.monto) }}</td>
              <td>
                <StatusBadge :texto="etiquetaSolicitud(item.estado)" :tono="tonoSolicitud(item.estado)" />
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

      <div class="solo-tarjetas">
        <article v-for="item in visibles" :key="item.id" class="record">
          <header>
            <strong>#{{ item.id }} · {{ item.socio }}</strong>
            <StatusBadge :texto="etiquetaSolicitud(item.estado)" :tono="tonoSolicitud(item.estado)" />
          </header>
          <dl>
            <div>
              <dt>Tipo</dt>
              <dd>{{ item.tipo }}</dd>
            </div>
            <div>
              <dt>Monto</dt>
              <dd>{{ clp(item.monto) }}</dd>
            </div>
            <div>
              <dt>Fecha</dt>
              <dd>{{ fechaCorta(item.fecha) }}</dd>
            </div>
            <div>
              <dt>Días</dt>
              <dd v-if="solicitudAbierta(item.estado)" :class="`dias dias--${urgenciaDias(item.diasPendientes)}`">
                {{ item.diasPendientes }} · {{ etiquetaUrgencia(item.diasPendientes) }}
              </dd>
              <dd v-else>Cerrada</dd>
            </div>
          </dl>
          <RouterLink class="btn btn-secondary" :to="`/directorio/solicitudes/${item.id}`">Revisar</RouterLink>
        </article>
      </div>
    </template>
  </template>
</template>