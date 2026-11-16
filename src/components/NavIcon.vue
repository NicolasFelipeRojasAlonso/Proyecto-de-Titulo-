<script setup lang="ts">
defineProps<{
  nombre: string
}>()

const iconos: Record<string, string[]> = {
  inicio: ['M4 11 L12 4 L20 11', 'M6 10.5 V20 H18 V10.5', 'M10 20 V14 H14 V20'],
  perfil: ['M12 12 a3.2 3.2 0 1 0 0.01 0', 'M5.5 19.5 c1.3-3 3.4-4.4 6.5-4.4 s5.2 1.4 6.5 4.4'],
  cargas: ['M9 11 a2.4 2.4 0 1 0 0.01 0', 'M16.5 10.2 a2 2 0 1 0 0.01 0', 'M4.2 18.5 c.9-2.4 2.5-3.5 4.8-3.5 s3.9 1.1 4.8 3.5', 'M14 15.2 c1.2-.4 2.4-.2 3.6 1.2'],
  reembolso: ['M12 21 s-7-4.4-7-9 a4 4 0 0 1 7-2 a4 4 0 0 1 7 2 c0 4.6-7 9-7 9z'],
  beneficios: ['M4 11 h16 v8 a1 1 0 0 1-1 1 H5 a1 1 0 0 1-1-1z', 'M12 11 v9', 'M4 14 h16', 'M12 11 c-1.5-3-4-4-4-2 s2.5 2 4 2 c1.5 0 4-1 4-2 s-2.5-1-4 2'],
  solicitudes: ['M8 4 h8 l2 2 v14 H6 V6 z', 'M9 10 h6', 'M9 14 h6', 'M9 18 h4'],
  cartola: ['M7 3 h7 l4 4 v14 H7 z', 'M14 3 v4 h4', 'M9 12 h6', 'M9 16 h6'],
  notificaciones: ['M6 16 V11 a6 6 0 0 1 12 0 v5 l1.5 2 h-15 z', 'M10 19 a2 2 0 0 0 4 0'],
  dashboard: ['M4 4 h7 v7 H4 z', 'M13 4 h7 v4 h-7 z', 'M13 10 h7 v10 h-7 z', 'M4 13 h7 v7 H4 z'],
  socios: ['M8.5 11 a2.6 2.6 0 1 0 0.01 0', 'M16 10.5 a2.1 2.1 0 1 0 0.01 0', 'M3.8 19 c.8-2.6 2.6-3.8 4.7-3.8 s3.9 1.2 4.7 3.8', 'M13.2 15.4 c1.5-.5 3-.1 4.3 1.8'],
  incorporaciones: ['M10 12 a3 3 0 1 0 0.01 0', 'M4.5 19 c1-2.8 2.8-4 5.5-4', 'M16 8 v6', 'M13 11 h6'],
  bonos: ['M12 3 v18', 'M6 8 h12', 'M7 8 c0 4 2 5 5 5', 'M17 8 c0 4-2 5-5 5', 'M8 16 h8'],
  aportes: ['M6 16 l6-8 6 8', 'M8 16 h8'],
  finanzas: ['M4 18 V6', 'M4 18 h16', 'M8 15 v-4', 'M12 15 V8', 'M16 15 v-6'],
  reportes: ['M5 19 V9', 'M10 19 V5', 'M15 19 v-7', 'M20 19 V8'],
  usuarios: ['M12 3 l7 3 v6 c0 4.5-3 7-7 9 c-4-2-7-4.5-7-9 V6 z'],
  auditoria: ['M12 7 v5 l3 2', 'M12 21 a9 9 0 1 0 0.01 0'],
  configuracion: ['M4 7 h16', 'M4 12 h16', 'M4 17 h16', 'M8 7 v0', 'M8 5.5 v3', 'M15 12 v0', 'M15 10.5 v3', 'M11 17 v0', 'M11 15.5 v3'],
}
</script>

<template>
  <svg viewBox="0 0 24 24" aria-hidden="true">
    <path v-for="(trazo, indice) in iconos[nombre] ?? iconos.inicio" :key="indice" :d="trazo" />
  </svg>
</template>

<style scoped>
svg {
  width: 1.25rem;
  height: 1.25rem;
  flex: 0 0 auto;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.7;
  stroke-linecap: round;
  stroke-linejoin: round;
}
</style>
