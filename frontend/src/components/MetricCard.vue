<script setup lang="ts">
withDefaults(
  defineProps<{
    etiqueta: string
    valor: string
    detalle?: string
    tono?: 'default' | 'ok' | 'alerta'
  }>(),
  { tono: 'default' },
)
</script>

<template>
  <article class="metric" :class="`metric--${tono}`">
    <p>{{ etiqueta }}</p>
    <strong>{{ valor }}</strong>
    <small v-if="detalle">{{ detalle }}</small>
  </article>
</template>

<style scoped>
.metric {
  background: #fff;
  border: 1px solid var(--line);
  border-radius: var(--radius);
  padding: 0.95rem 1rem 1rem;
  box-shadow: var(--shadow);
  display: grid;
  gap: 0.2rem;
  border-top: 3px solid var(--brand-primary);
  min-width: 0;
}

.metric p {
  color: var(--muted);
  font-size: 0.86rem;
  font-weight: 650;
}

.metric strong {
  font-size: 1.45rem;
  line-height: 1.2;
  letter-spacing: -0.02em;
  overflow-wrap: anywhere;
}

.metric small {
  color: var(--muted);
}

.metric--ok {
  border-top-color: #6d8a45;
}

.metric--alerta {
  border-top-color: #d7a100;
}
</style>
