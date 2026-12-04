<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { onMounted, ref } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import { fetchBeneficiosSolicitudes, type BeneficioSolicitud } from '../../api/beneficios'
import { clp } from '../../utils/formato'

const items = ref<BeneficioSolicitud[]>([])
const cargando = ref(true)
const error = ref('')

onMounted(async () => {
  try {
    items.value = await fetchBeneficiosSolicitudes()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'No se pudieron cargar las solicitudes.'
  } finally {
    cargando.value = false
  }
})
</script>

<template>
  <PageHeader descripcion="Mis solicitudes de beneficios y subsanaciones en curso." />

  <p v-if="error" class="error" role="alert">{{ error }}</p>
  <p v-else-if="cargando">Cargando…</p>

  <TableScroll acciones-fijas v-else>
    <table class="tabla-simple">
    <thead>
      <tr>
        <th>Folio</th>
        <th>Beneficio</th>
        <th>Estado</th>
        <th>Importe</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="item in items" :key="item.id">
        <td>{{ item.folio ?? item.id }}</td>
        <td>{{ item.beneficio_codigo }}</td>
        <td>{{ item.estado }}</td>
        <td>{{ item.importe_calculado_clp != null ? clp(item.importe_calculado_clp) : '—' }}</td>
        <td>
          <router-link
            v-if="item.estado.toUpperCase() === 'OBSERVADA'"
            :to="`/socio/beneficios/${item.id}/subsanar`"
            data-testid="beneficio-subsanar-link"
          >
            Subsanar
          </router-link>
        </td>
      </tr>
    </tbody>
  </table>
  </TableScroll>
</template>