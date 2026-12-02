<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { listarBeneficiosDirectorio, type BeneficioBandejaItem } from '../../api/beneficiosDirectorio'
import { clp, fechaCorta } from '../../utils/formato'

const items = ref<BeneficioBandejaItem[]>([])
const cargando = ref(true)
const error = ref('')

onMounted(async () => {
  try {
    const res = await listarBeneficiosDirectorio(1)
    items.value = res.data
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Error al cargar bandeja.'
  } finally {
    cargando.value = false
  }
})
</script>

<template>
  <PageHeader descripcion="Solicitudes de beneficios enviadas por socios." />

  <p v-if="error" class="error" role="alert">{{ error }}</p>
  <p v-if="cargando" class="muted">Cargando bandeja…</p>

  <div v-else class="table-wrap">
    <table class="data" data-testid="bandeja-beneficios">
      <thead>
        <tr>
          <th>Folio</th>
          <th>Socio</th>
          <th>Beneficio</th>
          <th>Evento</th>
          <th>Importe</th>
          <th>Estado</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in items" :key="row.id">
          <td>{{ row.folio ?? row.id }}</td>
          <td>{{ row.socio.nombre }}</td>
          <td>{{ row.beneficio_codigo }}</td>
          <td>{{ fechaCorta(row.fecha_evento ?? '') }}</td>
          <td>{{ clp(row.importe_calculado_clp ?? 0) }}</td>
          <td><StatusBadge :texto="row.estado" tono="neutral" /></td>
          <td>
            <RouterLink class="btn btn-secondary btn-sm" :to="`/directorio/beneficios/${row.id}`">Revisar</RouterLink>
          </td>
        </tr>
      </tbody>
    </table>
    <p v-if="items.length === 0" class="muted">No hay solicitudes en bandeja.</p>
  </div>
</template>