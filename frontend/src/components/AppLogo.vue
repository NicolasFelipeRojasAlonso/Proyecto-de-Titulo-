<script setup lang="ts">
import { computed } from 'vue'
import escudoImagen from '../assets/brand/escudo-peralillo.png'
import logoHorizontal from '../assets/brand/logo-municipalidad-peralillo.png'
import certificacion from '../assets/brand/certificacion-ambiental.png'

const props = withDefaults(
  defineProps<{
    variante?: 'escudo' | 'horizontal' | 'certificacion'
    tamano?: 'md' | 'sm'
    /** Recorte al arte visible (login). Completo: escudo íntegro en sidebar. */
    escudo?: 'recorte' | 'completo'
  }>(),
  { variante: 'escudo', tamano: 'md', escudo: 'recorte' },
)

const alt = computed(() => {
  if (props.variante === 'horizontal') return 'Ilustre Municipalidad de Peralillo'
  if (props.variante === 'certificacion') return 'Certificación ambiental de la Municipalidad de Peralillo'
  return 'Escudo de Peralillo'
})

const src = computed(() => {
  if (props.variante === 'horizontal') return logoHorizontal
  if (props.variante === 'certificacion') return certificacion
  return escudoImagen
})
</script>

<template>
  <span v-if="variante === 'horizontal'" class="marco marco--horizontal">
    <img :src="src" :alt="alt" />
  </span>
  <span
    v-else-if="variante === 'escudo' && escudo === 'completo'"
    class="escudo-completo"
    :class="`escudo-completo--${tamano}`"
  >
    <img :src="src" :alt="alt" />
  </span>
  <span v-else-if="variante === 'escudo'" class="marco marco--escudo" :class="`marco--${tamano}`">
    <img :src="src" :alt="alt" />
  </span>
  <img v-else class="certificacion" :src="src" :alt="alt" />
</template>

<style scoped>
.marco {
  position: relative;
  display: block;
  overflow: hidden;
  flex: 0 0 auto;
}

.marco img {
  position: absolute;
  max-width: none;
}

.marco--horizontal {
  width: min(420px, 100%);
  aspect-ratio: 1448 / 441;
}

.marco--horizontal img {
  width: calc(100% * 1920 / 1448);
  height: calc(100% * 1080 / 441);
  left: calc(100% * -217 / 1448);
  top: calc(100% * -196 / 441);
}

.marco--escudo {
  aspect-ratio: 916 / 1468;
}

.marco--escudo.marco--md {
  width: 48px;
}

.marco--escudo.marco--sm {
  width: 36px;
}

.marco--escudo img {
  width: calc(100% * 1500 / 916);
  height: calc(100% * 1500 / 1468);
  left: calc(100% * -295 / 916);
  top: calc(100% * -20 / 1468);
}

.certificacion {
  width: 52px;
  height: 52px;
  object-fit: contain;
}

.escudo-completo {
  display: block;
  flex: 0 0 auto;
}

.escudo-completo img {
  display: block;
  object-fit: contain;
  object-position: left center;
}

.escudo-completo--md img {
  height: 44px;
  width: auto;
  max-width: 56px;
}

.escudo-completo--sm img {
  height: 34px;
  width: auto;
  max-width: 42px;
}
</style>
