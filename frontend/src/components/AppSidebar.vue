<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import AppLogo from './AppLogo.vue'
import NavIcon from './NavIcon.vue'
import { menuDirectorioGrupos, menuSocioGrupos } from '../mocks/navegacion'
import { useNotificacionesSocio } from '../composables/useNotificacionesSocio'
import { useSession } from '../composables/useSession'
import { useCapacidadesM11 } from '../composables/useCapacidadesM11'
import type { NavGroup, NavItem } from '../types'

defineProps<{ compacto: boolean; movil?: boolean; abierto?: boolean }>()
const emit = defineEmits<{ navegar: []; cerrar: [] }>()

const route = useRoute()
const { rol } = useSession()
const { tieneAlgunPermiso } = useCapacidadesM11()

function filtrarGrupos(origen: NavGroup[]): NavGroup[] {
  return origen
    .map((g) => ({
      ...g,
      items: g.items.filter((item) => tieneAlgunPermiso(item.permisosM11)),
    }))
    .filter((g) => g.items.length > 0)
}

const { sinLeer } = useNotificacionesSocio()

const grupos = computed(() =>
  rol.value === 'socio' ? menuSocioGrupos : filtrarGrupos(menuDirectorioGrupos),
)

function activo(item: NavItem) {
  if (item.exact) return route.path === item.to
  return route.path === item.to || route.path.startsWith(`${item.to}/`)
}
</script>

<template>
  <aside class="sidebar" :class="{ 'sidebar--compacto': compacto, 'sidebar--abierto': abierto }">
    <div class="sidebar__head">
      <button v-if="movil" type="button" class="sidebar__close" aria-label="Cerrar menú" @click="emit('cerrar')">×</button>
      <div class="brand">
        <AppLogo variante="escudo" :tamano="compacto ? 'sm' : 'md'" escudo="completo" />
        <div v-if="!compacto" class="brand__text">
          <strong>Comité de Bienestar</strong>
          <span>Municipalidad de Peralillo</span>
        </div>
      </div>
    </div>

    <div class="sidebar__body">
      <hr class="brand__sep" aria-hidden="true" />

      <nav id="menu-principal" :aria-label="rol === 'socio' ? 'Portal del socio' : 'Directorio'">
        <div v-for="(grupo, gi) in grupos" :key="gi" class="nav-group">
          <p v-if="grupo.titulo && !compacto" class="nav-group__title">{{ grupo.titulo }}</p>
          <RouterLink
            v-for="item in grupo.items"
            :key="item.to"
            :to="item.to"
            class="nav-link"
            :class="{ 'nav-link--activo': activo(item) }"
            :aria-current="activo(item) ? 'page' : undefined"
            :title="compacto ? item.label : undefined"
            @click="emit('navegar')"
          >
            <NavIcon :nombre="item.icon" />
            <span v-if="!compacto" class="nav-link__texto">{{ item.label }}</span>
            <span v-else class="sr-only">{{ item.label }}</span>
            <span
              v-if="!compacto && item.to === '/socio/notificaciones' && sinLeer > 0"
              class="nav-link__cuenta"
              data-testid="m15-contador-sidebar"
            >
              {{ sinLeer }}
            </span>
          </RouterLink>
        </div>
      </nav>
    </div>
  </aside>
</template>

<style scoped>
.sidebar {
  background: var(--surface);
  border-right: 1px solid var(--line-soft);
  width: var(--sidebar-width);
  min-height: 100dvh;
  display: flex;
  flex-direction: column;
  padding: 0;
  position: sticky;
  top: 0;
  height: 100dvh;
  overflow: auto;
  box-sizing: border-box;
}

.sidebar__head {
  background: var(--surface);
  color: var(--text);
  position: relative;
  padding: 1rem 16px 0.95rem;
  flex-shrink: 0;
}

.brand {
  display: flex;
  gap: 0.65rem;
  align-items: center;
}

.brand__text {
  display: grid;
  min-width: 0;
}

.brand__text strong {
  font-size: 0.875rem;
  font-weight: 600;
  line-height: 1.25;
  color: var(--brand-primary-heading);
}

.brand__text span {
  color: var(--muted);
  font-size: 0.75rem;
  line-height: 1.3;
}

.sidebar__body {
  flex: 1;
  background: var(--surface);
  padding: 0 16px 1.25rem;
  display: flex;
  flex-direction: column;
}

.brand__sep {
  border: 0;
  height: 3px;
  margin: 0 -16px 1rem;
  background: var(--brand-accent);
}

.sidebar--compacto {
  width: 64px;
}

.sidebar--compacto .sidebar__head {
  padding: 0.65rem 8px;
}

.sidebar--compacto .sidebar__body {
  padding-inline: 8px;
}

.sidebar--compacto .brand {
  justify-content: center;
}

.sidebar--compacto .brand__sep {
  margin-inline: -8px;
  margin-bottom: 0.75rem;
}

.nav-group {
  margin-bottom: 0.35rem;
}

.nav-group__title {
  margin: 1.25rem 0.5rem 0.5rem;
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--muted);
}

nav {
  flex: 1;
}

.nav-link {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  min-height: 42px;
  padding: 0.35rem 0.55rem;
  border-radius: var(--radius-sm);
  color: var(--text);
  text-decoration: none;
  border-left: 3px solid transparent;
  font-size: 0.875rem;
  font-weight: 500;
  margin-left: -3px;
  margin-bottom: 0.25rem;
}

.nav-link :deep(svg) {
  width: 1.125rem;
  height: 1.125rem;
  opacity: 0.72;
}

.nav-link:hover {
  background: #eef1f4;
}

.nav-link--activo {
  background: #dceaf2;
  color: var(--brand-primary);
  font-weight: 600;
  border-left-color: var(--brand-primary);
}

.nav-link--activo :deep(svg) {
  opacity: 1;
  color: var(--brand-primary);
}

.nav-link__texto {
  flex: 1;
  line-height: 1.25;
}

.nav-link__cuenta {
  min-width: 1.1rem;
  height: 1.1rem;
  border-radius: var(--radius-sm);
  background: var(--brand-primary);
  color: #fff;
  font-size: 0.75rem;
  font-weight: 700;
  display: grid;
  place-items: center;
  padding: 0 0.25rem;
}

.sidebar--compacto .nav-link {
  justify-content: center;
  padding-inline: 0.15rem;
  margin-left: 0;
  border-left-width: 0;
}

.sidebar--compacto .nav-link--activo {
  box-shadow: inset 3px 0 0 var(--brand-primary);
}

@media (max-width: 767px) {
  .sidebar {
    position: fixed;
    visibility: hidden;
    z-index: 40;
    width: min(280px, 88vw);
    transform: translateX(-105%);
    transition: transform 0.15s ease;
    box-shadow: var(--shadow-modal);
  }

  .sidebar--abierto {
    transform: none;
    visibility: visible;
  }
}
.sidebar__close { position: absolute; top: 0.25rem; right: 0.25rem; width: 32px; height: 32px; border: 0; border-radius: var(--radius-sm); background: var(--bg); font-size: 1.5rem; cursor: pointer; }
@media (max-width: 767px) { .sidebar__head { padding-right: 2rem; } .nav-link { min-height: 44px; } }
</style>
