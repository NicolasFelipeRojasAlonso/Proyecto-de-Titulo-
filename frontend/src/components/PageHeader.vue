<script setup lang="ts">
defineProps<{
  descripcion?: string
}>()
</script>

<template>
  <header v-if="descripcion || $slots.default" class="page-intro">
    <p v-if="descripcion" class="page-intro__text">{{ descripcion }}</p>
    <div v-if="$slots.default" class="page-intro__actions">
      <slot />
    </div>
  </header>
</template>
