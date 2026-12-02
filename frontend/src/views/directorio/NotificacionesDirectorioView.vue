<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import EmptyState from '../../components/EmptyState.vue'
import PageHeader from '../../components/PageHeader.vue'
import { fetchNotificacionesDirectorio, type NotificacionDirectorio } from '../../api/directorioNotificaciones'

const avisos = ref<NotificacionDirectorio[]>([])
const sinLeer = ref(0)
const error = ref('')

async function cargar() {
  error.value = ''
  try {
    const res = await fetchNotificacionesDirectorio()
    avisos.value = res.data
    sinLeer.value = res.meta.sin_leer
  } catch {
    error.value = 'No fue posible cargar los avisos del directorio.'
    avisos.value = []
  }
}

onMounted(() => void cargar())
</script>

<template>
  <PageHeader
    :descripcion="`Avisos del portal · ${sinLeer} sin leer (distinto del contador de expedientes en antigüedad)`"
    data-testid="m15-dir-notif-header"
  />

  <p v-if="error" class="text-danger">{{ error }}</p>

  <EmptyState
    v-if="!error && avisos.length === 0"
    titulo="Sin avisos"
    descripcion="Las escalaciones y otros avisos autorizados aparecerán aquí."
  />

  <div v-else class="stack" data-testid="m15-dir-lista">
    <article
      v-for="aviso in avisos"
      :key="aviso.id"
      class="panel"
      :class="{ 'aviso--nuevo': !aviso.leida_at }"
      :data-testid="'m15-dir-aviso-' + aviso.id"
    >
      <div class="panel__body aviso">
        <div>
          <strong>{{ aviso.titulo }}</strong>
          <p class="muted" data-testid="m15-dir-codigo">{{ aviso.codigo_evento }}</p>
        </div>
        <RouterLink
          v-if="aviso.destino.path"
          class="btn btn-secondary btn-sm"
          :to="aviso.destino.path"
          data-testid="m15-dir-enlace"
        >
          Revisar expediente
        </RouterLink>
      </div>
    </article>
  </div>
</template>

<style scoped>
.aviso--nuevo {
  border-left: 3px solid var(--brand-primary);
}
.aviso {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  flex-wrap: wrap;
}
</style>