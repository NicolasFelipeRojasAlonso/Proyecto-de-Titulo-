<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import EmptyState from '../components/EmptyState.vue'
import PageHeader from '../components/PageHeader.vue'

const route = useRoute()
const detalle = computed(() =>
  typeof route.meta.detalle === 'string'
    ? route.meta.detalle
    : 'Esta pantalla se detallará en una siguiente iteración.',
)
</script>

<template>
  <PageHeader descripcion="Módulo en diseño." />
  <EmptyState titulo="Módulo en diseño" :descripcion="detalle" />
</template>
