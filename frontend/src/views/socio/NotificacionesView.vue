<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import EmptyState from '../../components/EmptyState.vue'
import PageHeader from '../../components/PageHeader.vue'
import {
  fetchNotificaciones,
  marcarNotificacionLeida,
  marcarTodasNotificacionesLeidas,
  type NotificacionSocio,
} from '../../api/notificaciones'
import { useNotificacionesSocio } from '../../composables/useNotificacionesSocio'
import { fechaCorta } from '../../utils/formato'

const avisos = ref<NotificacionSocio[]>([])
const sinLeer = ref(0)
const error = ref('')
const { refrescarContador } = useNotificacionesSocio()

const hayPendientes = computed(() => sinLeer.value > 0)

async function cargar() {
  error.value = ''
  try {
    const res = await fetchNotificaciones()
    avisos.value = res.data
    sinLeer.value = res.meta.sin_leer
    await refrescarContador()
  } catch {
    error.value = 'No fue posible cargar los avisos.'
    avisos.value = []
  }
}

async function marcarLeida(id: string) {
  const res = await marcarNotificacionLeida(id)
  sinLeer.value = res.meta.sin_leer
  const idx = avisos.value.findIndex((a) => a.id === id)
  if (idx >= 0) avisos.value[idx] = res.data
  await refrescarContador()
}

async function marcarTodas() {
  await marcarTodasNotificacionesLeidas(`m15-ui-todas-${Date.now()}`)
  await cargar()
}

onMounted(() => void cargar())
</script>

<template>
  <PageHeader descripcion="Avisos personales del portal (contenido detallado en el expediente autorizado).">
    <button
      v-if="hayPendientes"
      class="btn btn-secondary btn-sm"
      type="button"
      data-testid="m15-marcar-todas"
      @click="marcarTodas"
    >
      Marcar todas como leídas
    </button>
  </PageHeader>

  <p v-if="error" class="text-danger" data-testid="m15-error">{{ error }}</p>

  <EmptyState
    v-if="!error && avisos.length === 0"
    titulo="Sin notificaciones"
    descripcion="Cuando existan avisos, aparecerán en esta bandeja."
  />

  <div v-else class="stack" data-testid="m15-lista">
    <article
      v-for="aviso in avisos"
      :key="aviso.id"
      class="panel"
      :class="{ 'aviso--nuevo': !aviso.leida_at }"
      :data-testid="'m15-aviso-' + aviso.id"
    >
      <div class="panel__body aviso">
        <div>
          <h2>{{ aviso.titulo }}</h2>
          <p class="muted">{{ fechaCorta(aviso.creada_at) }}</p>
          <RouterLink
            v-if="aviso.destino.disponible && aviso.destino.path"
            :to="aviso.destino.path"
            class="btn btn-link btn-sm"
          >
            Abrir en portal
          </RouterLink>
          <p v-else class="muted">Destino no disponible con su acceso actual.</p>
        </div>
        <button
          v-if="!aviso.leida_at"
          class="btn btn-secondary"
          type="button"
          :data-testid="'m15-leer-' + aviso.id"
          @click="marcarLeida(aviso.id)"
        >
          Marcar leída
        </button>
        <span v-else class="muted">Leída</span>
      </div>
    </article>
  </div>
</template>

<style scoped>
.aviso {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  align-items: center;
  flex-wrap: wrap;
}

.aviso h2 {
  font-size: 14px;
  font-weight: 600;
}

.aviso--nuevo {
  border-left: 3px solid var(--brand-primary);
}
</style>