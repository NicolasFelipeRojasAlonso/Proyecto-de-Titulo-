<script setup lang="ts">
defineProps<{
  items: { label: string; value: string }[]
}>()
</script>

<template>
  <div class="stat-strip" role="list">
    <div v-for="item in items" :key="item.label" class="stat-strip__item" role="listitem">
      <span class="stat-strip__label">{{ item.label }}</span>
      <span class="stat-strip__value">{{ item.value }}</span>
    </div>
  </div>
</template>
