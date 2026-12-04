<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import EmptyState from '../../components/EmptyState.vue'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { fetchSociosDirectorio, type SocioDirectorio } from '../../api/socios'
import { etiquetaSocio, fechaCorta, tonoSocio } from '../../utils/formato'

const filtros = [
  { id: 'todos' as const, label: 'Todos' },
  { id: 'activo' as const, label: 'Activos' },
]

const filtro = ref<(typeof filtros)[number]['id']>('activo')
const busqueda = ref('')
const socios = ref<SocioDirectorio[]>([])
const cargando = ref(true)
const error = ref('')

onMounted(async () => {
  try {
    socios.value = await fetchSociosDirectorio()
  } catch {
    error.value = 'No fue posible cargar la nómina de socios.'
  } finally {
    cargando.value = false
  }
})

const visibles = computed(() =>
  socios.value.filter((socio) => {
    const coincideEstado = filtro.value === 'todos' || socio.estado === filtro.value
    const texto = `${socio.nombre} ${socio.run}`.toLowerCase()
    return coincideEstado && texto.includes(busqueda.value.trim().toLowerCase())
  }),
)

function etiquetaCalidad(valor?: string | null) {
  if (valor === 'planta') return 'Planta'
  if (valor === 'contrata') return 'Contrata'
  return valor ?? '—'
}
</script>

<template>
  <PageHeader descripcion="Nómina de socios afiliados al comité de bienestar." />

  <p v-if="cargando" class="loading-state muted" role="status">Cargando socios…</p>
  <p v-else-if="error" class="form-error" role="alert">{{ error }}</p>

  <template v-else>
    <div class="stack" style="margin-bottom: 0.9rem">
      <label class="field">
        <span>Buscar socio</span>
        <input v-model="busqueda" type="search" placeholder="Nombre o RUN" />
      </label>
      <div class="filters" role="group" aria-label="Filtrar socios">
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
      titulo="Sin socios"
      descripcion="No hay coincidencias con la búsqueda o el filtro."
    />

    <TableScroll acciones-fijas v-else class="table-wrap table-wrap--hero">
      <table class="data">
        <thead>
          <tr>
            <th>Nombre</th>
            <th>RUN</th>
            <th>Estado</th>
            <th>Ingreso</th>
            <th>Habilitación</th>
            <th>Calidad</th>
            <th>Grado</th>
            <th>Cargas</th>
            <th>Carencia</th>
            <th>Acción</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="socio in visibles" :key="socio.id">
            <td>{{ socio.nombre }}</td>
            <td>{{ socio.run }}</td>
            <td>
              <StatusBadge :texto="etiquetaSocio(socio.estado)" :tono="tonoSocio(socio.estado)" />
            </td>
            <td>{{ fechaCorta(socio.fecha_ingreso) }}</td>
            <td>{{ socio.fecha_habilitacion_beneficios ? fechaCorta(socio.fecha_habilitacion_beneficios) : '—' }}</td>
            <td>{{ etiquetaCalidad(socio.calidad_contractual) }}</td>
            <td>{{ socio.grado ?? '—' }}</td>
            <td>{{ socio.cargas_count }}</td>
            <td>
              <StatusBadge
                :texto="socio.carencia_estado === 'cumplida' ? 'Cumplida' : 'Vigente'"
                :tono="socio.carencia_cumplida ? 'agro' : 'energia'"
              />
            </td>
            <td>
              <RouterLink class="btn btn-secondary btn-sm" :to="`/directorio/socios/${socio.id}`">Ver ficha</RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
    </TableScroll>
  </template>
</template>