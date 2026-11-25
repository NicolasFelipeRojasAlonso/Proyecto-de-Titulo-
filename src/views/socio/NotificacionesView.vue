<script setup lang="ts">
import { computed } from 'vue'
import EmptyState from '../../components/EmptyState.vue'
import PageHeader from '../../components/PageHeader.vue'
import { marcarLeida, marcarTodasLeidas, notificaciones } from '../../mocks/notificaciones'
import { fechaCorta } from '../../utils/formato'

const hayPendientes = computed(() => notificaciones.some((item) => !item.leida))
</script>

<template>
  <PageHeader descripcion="Avisos y recordatorios del portal del socio.">
    <button v-if="hayPendientes" class="btn btn-secondary btn-sm" type="button" @click="marcarTodasLeidas">
      Marcar todas como leídas
    </button>
  </PageHeader>

  <EmptyState
    v-if="notificaciones.length === 0"
    titulo="Sin notificaciones"
    descripcion="Cuando existan avisos, aparecerán en esta bandeja."
  />

  <div v-else class="stack">
    <article
      v-for="aviso in notificaciones"
      :key="aviso.id"
      class="panel"
      :class="{ 'aviso--nuevo': !aviso.leida }"
    >
      <div class="panel__body aviso">
        <div>
          <h2>{{ aviso.titulo }}</h2>
          <p>{{ aviso.detalle }}</p>
          <p class="muted">{{ fechaCorta(aviso.fecha) }}</p>
        </div>
        <button v-if="!aviso.leida" class="btn btn-secondary" type="button" @click="marcarLeida(aviso.id)">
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
