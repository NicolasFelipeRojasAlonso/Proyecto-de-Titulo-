<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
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
  async () => {
    const estabaAbierto = drawer.value
    drawer.value = false
    if (estabaAbierto) {
      await nextTick()
      document.getElementById('contenido')?.focus()
    }
  },
)
</script>

<template>
  <div class="shell" :class="{ 'shell--compacto': compacto, 'shell--drawer': movil && drawer }" @keydown.esc="cerrarMenu">
    <a class="skip" href="#contenido">Saltar al contenido</a>
    <button
      v-if="movil && drawer"
      class="backdrop"
      type="button"
      aria-label="Cerrar menú"
      tabindex="-1"
      @click="cerrarMenu"
    />
    <AppSidebar
      v-focus-dialog="movil && drawer"
      :compacto="compacto && !movil"
      :movil="movil"
      :abierto="drawer"
      :inert="movil && !drawer"
      @cerrar="cerrarMenu"
      @navegar="cerrarMenu"
    />
    <div class="shell__body" :inert="movil && drawer">
      <AppHeader
        :menu-abierto="menuAbierto"
        :mostrar-menu="movil || tablet"
        @toggle-menu="toggleMenu"
      />
      <main id="contenido" tabindex="-1" class="shell__content">
        <div class="content-zone">
          <RouterView />
        </div>
      </main>
    </div>
  </div>
</template>

<style scoped>
.shell {
  min-height: 100dvh;
  display: grid;
  grid-template-columns: var(--sidebar-width) minmax(0, 1fr);
}

.shell--compacto {
  grid-template-columns: 64px minmax(0, 1fr);
}

.shell__body {
  min-width: 0;
  display: flex;
  flex-direction: column;
  min-height: 100dvh;
}

.shell__content {
  width: 100%;
  min-width: 0;
  padding: 2rem clamp(1rem, 2.2vw, 2rem) 3rem;
}

.content-zone {
  max-width: var(--content-width);
  margin-inline: auto;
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
