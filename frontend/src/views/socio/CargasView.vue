<script setup lang="ts">
import { onMounted, ref } from 'vue'
import EmptyState from '../../components/EmptyState.vue'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { fetchCargasFamiliares } from '../../api/incorporacion'

const cargas = ref<{ nombre: string; run: string; estado: string }[]>([])
const cargando = ref(true)
const error = ref('')

onMounted(async () => {
  try {
    cargas.value = await fetchCargasFamiliares()
  } catch {
    error.value = 'No fue posible cargar las cargas familiares. Si aún no es socio, revise su solicitud de incorporación.'
  } finally {
    cargando.value = false
  }
})
</script>

<template>
  <PageHeader descripcion="Cargas familiares registradas y vigentes asociadas al socio." />

  <p v-if="cargando" class="loading-state muted" role="status">Cargando…</p>
  <p v-else-if="error" class="form-error" role="alert">{{ error }}</p>
  <EmptyState
    v-else-if="cargas.length === 0"
    titulo="Sin cargas registradas"
    descripcion="Las cargas declaradas en su incorporación aparecerán aquí una vez aprobada."
  />

  <div v-else class="list-rows">
    <article v-for="(carga, i) in cargas" :key="i" class="list-row">
      <div class="list-row__top">
        <h2 class="list-row__name">{{ carga.nombre }}</h2>
        <StatusBadge :texto="carga.estado === 'vigente' ? 'Vigente' : carga.estado" tono="agro" />
      </div>
      <p class="list-row__meta">{{ carga.run }}</p>
    </article>
  </div>
</template>