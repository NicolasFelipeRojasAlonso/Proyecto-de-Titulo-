<script setup lang="ts">
import type { Tono } from '../types'

withDefaults(
  defineProps<{
    texto: string
    tono?: Tono
  }>(),
  { tono: 'neutral' },
)
</script>

<template>
  <span class="badge" :class="`badge--${tono}`">{{ texto }}</span>
</template>
