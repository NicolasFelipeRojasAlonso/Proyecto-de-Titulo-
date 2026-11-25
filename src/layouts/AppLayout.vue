<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import AppHeader from '../components/AppHeader.vue'
import AppSidebar from '../components/AppSidebar.vue'

const route = useRoute()
const ancho = ref(window.innerWidth)
const drawer = ref(false)
const tabletAbierto = ref(false)

function medir() {
  ancho.value = window.innerWidth
  if (ancho.value >= 1100) tabletAbierto.value = false
  if (ancho.value >= 768) drawer.value = false
}

onMounted(() => window.addEventListener('resize', medir))
onUnmounted(() => window.removeEventListener('resize', medir))

const movil = computed(() => ancho.value < 768)
const tablet = computed(() => ancho.value >= 768 && ancho.value < 1100)
const compacto = computed(() => tablet.value && !tabletAbierto.value)
const menuAbierto = computed(() => (movil.value ? drawer.value : tablet.value && tabletAbierto.value))

function toggleMenu() {
  if (movil.value) drawer.value = !drawer.value
  else if (tablet.value) tabletAbierto.value = !tabletAbierto.value
}

function cerrarMenu() {
  drawer.value = false
}

watch(
  () => route.fullPath,
  () => {
    drawer.value = false
  },
)
</script>

<template>
  <div class="shell" :class="{ 'shell--compacto': compacto, 'shell--drawer': movil && drawer }">
    <a class="skip" href="#contenido">Saltar al contenido</a>
    <button
      v-if="movil && drawer"
      class="backdrop"
      type="button"
      aria-label="Cerrar menú"
      @click="cerrarMenu"
    />
    <AppSidebar :compacto="compacto && !movil" @navegar="cerrarMenu" />
    <div class="shell__body">
      <AppHeader
        :menu-abierto="menuAbierto"
        :mostrar-menu="movil || tablet"
        @toggle-menu="toggleMenu"
      />
      <main id="contenido" class="shell__content">
        <div class="content-zone">
          <RouterView />
        </div>
      </main>
    </div>
  </div>
</template>

<style scoped>
.shell {
  min-height: 100vh;
  display: grid;
  grid-template-columns: 248px minmax(0, 1fr);
}

.shell--compacto {
  grid-template-columns: 56px minmax(0, 1fr);
}

.shell__body {
  min-width: 0;
  display: flex;
  flex-direction: column;
  min-height: 100vh;
}

.shell__content {
  width: 100%;
  padding: 1.5rem 2rem 2rem;
}

.content-zone {
  max-width: 1280px;
  width: 100%;
}

.content-zone :deep(.table-wrap--wide) {
  max-width: none;
}

.backdrop {
  position: fixed;
  inset: 0;
  border: 0;
  background: rgba(43, 45, 44, 0.45);
  z-index: 30;
  cursor: pointer;
}

@media (max-width: 767px) {
  .shell,
  .shell--compacto {
    display: block;
  }

  .shell__content {
    padding: 1rem 1rem 1.75rem;
  }
}
</style>
