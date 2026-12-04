<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import EmptyState from '../../components/EmptyState.vue'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { fetchIncorporacionesDirectorio, type EstadoIncorporacion, type Incorporacion } from '../../api/incorporacion'
import { etiquetaSolicitud, fechaCorta, tonoSolicitud } from '../../utils/formato'

const filtros: { id: 'todas' | EstadoIncorporacion; label: string }[] = [
  { id: 'todas', label: 'Todas' },
  { id: 'pendiente', label: 'Pendientes' },
  { id: 'aprobada', label: 'Aprobadas' },
  { id: 'rechazada', label: 'Rechazadas' },
]

const filtro = ref<(typeof filtros)[number]['id']>('todas')
const busqueda = ref('')
const items = ref<Incorporacion[]>([])
const cargando = ref(true)
const error = ref('')

onMounted(async () => {
  try {
    items.value = await fetchIncorporacionesDirectorio()
  } catch {
    error.value = 'No fue posible cargar incorporaciones.'
  } finally {
    cargando.value = false
  }
})

const visibles = computed(() =>
  items.value.filter((item) => {
    const coincideEstado = filtro.value === 'todas' || item.estado === filtro.value
    const texto = `${item.nombre} ${item.run} ${item.id}`.toLowerCase()
    return coincideEstado && texto.includes(busqueda.value.trim().toLowerCase())
  }),
)

function etiquetaCalidad(valor: string) {
  return valor === 'planta' ? 'Planta' : 'Contrata'
}
</script>

<template>
  <PageHeader descripcion="Bandeja de solicitudes de incorporación de funcionarios." />

  <p v-if="cargando" class="loading-state muted" role="status">Cargando bandeja…</p>
  <p v-else-if="error" class="form-error" role="alert">{{ error }}</p>

  <template v-else>
    <div class="stack" style="margin-bottom: 0.9rem">
      <label class="field">
        <span>Buscar</span>
        <input v-model="busqueda" type="search" placeholder="Nombre, RUN o folio" />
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

    <TableScroll acciones-fijas v-else class="table-wrap table-wrap--hero">
      <table class="data">
        <thead>
          <tr>
            <th>Folio</th>
            <th>Nombre</th>
            <th>RUN</th>
            <th>Calidad</th>
            <th>Grado</th>
            <th>Fecha</th>
            <th>Estado</th>
            <th>Acción</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in visibles" :key="item.id">
            <td>#{{ item.id }}</td>
            <td>{{ item.nombre }}</td>
            <td>{{ item.run }}</td>
            <td>{{ etiquetaCalidad(item.calidad_contractual) }}</td>
            <td>{{ item.grado }}</td>
            <td>{{ fechaCorta(item.fecha) }}</td>
            <td>
              <StatusBadge :texto="etiquetaSolicitud(item.estado)" :tono="tonoSolicitud(item.estado)" />
            </td>
            <td>
              <RouterLink class="btn btn-secondary btn-sm" :to="`/directorio/incorporaciones/${item.id}`">
                Revisar
              </RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
    </TableScroll>
  </template>
</template>