<script setup lang="ts">
defineProps<{
  titulo: string
  descripcion?: string
}>()
</script>

<template>
  <div class="empty" role="status">
    <h2>{{ titulo }}</h2>
    <p v-if="descripcion" class="muted">{{ descripcion }}</p>
  </div>
</template>
