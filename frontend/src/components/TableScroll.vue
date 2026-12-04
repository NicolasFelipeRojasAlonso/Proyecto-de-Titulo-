<script setup lang="ts">
withDefaults(defineProps<{ etiqueta?: string; accionesFijas?: boolean }>(), { etiqueta: 'Tabla de datos' })
</script>

<template>
  <div class="table-wrap" :class="{ 'table-wrap--actions': accionesFijas }" role="region" :aria-label="etiqueta" tabindex="0">
    <slot />
  </div>
</template>
