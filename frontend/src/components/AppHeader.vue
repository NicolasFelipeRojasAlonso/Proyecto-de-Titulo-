<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { cambiarRol, salir, useSession } from '../composables/useSession'
import type { Rol } from '../types'

defineProps<{
  menuAbierto: boolean
  mostrarMenu: boolean
}>()

defineEmits<{ toggleMenu: [] }>()

const route = useRoute()
const router = useRouter()
const { rol, usuarioDemo } = useSession()

const titulo = computed(() =>
  typeof route.meta.titulo === 'string' ? route.meta.titulo : 'Sistema',
)

async function elegir(siguiente: Rol) {
  if (siguiente === rol.value) return
  await cambiarRol()
  await router.push({ name: 'login', query: { perfil: siguiente } })
}

async function cerrarSesion() {
  await salir()
  router.push({ name: 'login' })
}
</script>

<template>
  <header class="header">
    <div class="header__left">
      <button
        v-if="mostrarMenu"
        class="menu-btn"
        type="button"
        :aria-expanded="menuAbierto"
        aria-controls="menu-principal"
        @click="$emit('toggleMenu')"
      >
        <span class="sr-only">{{ menuAbierto ? 'Cerrar menú' : 'Abrir menú' }}</span>
        <span class="burger" aria-hidden="true" />
      </button>
      <h1 class="header__title">{{ titulo }}</h1>
    </div>

    <div class="header__right">
      <div class="role-switch" role="group" aria-label="Cambiar perfil de sesión">
        <span class="role-switch__hint">Perfil</span>
        <button type="button" :aria-pressed="rol === 'socio'" @click="elegir('socio')">Socio</button>
        <button type="button" :aria-pressed="rol === 'directorio'" @click="elegir('directorio')">
          Directorio
        </button>
      </div>
      <div class="user">
        <span class="user__name">{{ usuarioDemo.nombre }}</span>
        <span class="user__role">{{ usuarioDemo.cargo }}</span>
      </div>
      <button class="btn btn-secondary btn-sm" type="button" data-testid="app-salir" @click="cerrarSesion">Salir</button>
    </div>
  </header>
</template>

<style scoped>
.header {
  position: sticky;
  top: 0;
  z-index: 20;
  background: var(--surface);
  border-bottom: 1px solid var(--line-soft);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  min-height: var(--header-height);
  padding: 0.375rem 1.5rem;
  flex-wrap: nowrap;
}

.header__left,
.header__right {
  display: flex;
  align-items: center;
  gap: 0.85rem;
  min-width: 0;
}

.header__right {
  margin-left: auto;
  flex-shrink: 0;
  flex-wrap: nowrap;
  justify-content: flex-end;
}

.header__title {
  font-size: 1.125rem;
  font-weight: 600;
  letter-spacing: -0.01em;
  display: inline-block;
  line-height: 1.3;
  position: relative;
  color: var(--text);
}

.menu-btn {
  width: 40px;
  height: 40px;
  flex-shrink: 0;
  border: 1px solid var(--line);
  border-radius: var(--radius-sm);
  background: var(--surface);
  display: grid;
  place-items: center;
  cursor: pointer;
  padding: 0;
}

.burger,
.burger::before,
.burger::after {
  display: block;
  width: 16px;
  height: 2px;
  background: var(--text);
  position: relative;
}

.burger::before,
.burger::after {
  content: '';
  position: absolute;
  left: 0;
}

.burger::before {
  top: -5px;
}

.burger::after {
  top: 5px;
}

.role-switch {
  display: inline-flex;
  align-items: center;
  border: 1px solid var(--line-soft);
  border-radius: var(--radius-sm);
  background: var(--bg);
  flex-shrink: 0;
}

.role-switch__hint {
  font-size: 0.75rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: var(--muted);
  padding: 0 0.35rem;
  border-right: 1px solid var(--line-soft);
  line-height: 30px;
}

.role-switch button {
  border: 0;
  background: transparent;
  min-height: 36px;
  padding: 0 0.5rem;
  font-size: 0.8125rem;
  font-weight: 600;
  color: var(--muted);
  cursor: pointer;
}

.role-switch button + button {
  border-left: 1px solid var(--line);
}

.role-switch button[aria-pressed='true'] {
  background: var(--nav-active-bg);
  color: var(--brand-primary);
}

.user {
  display: grid;
  line-height: 1.2;
  text-align: right;
  max-width: 200px;
  padding: 0 0.25rem;
}

.user__name {
  font-size: 0.875rem;
  font-weight: 600;
}

.user__role {
  font-size: 0.8125rem;
  color: var(--muted);
}

@media (max-width: 1280px) {
  .header__title {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    max-width: min(28vw, 220px);
  }
}

@media (max-width: 1099px) {
  .header {
    padding-inline: 0.85rem;
  }

  .user {
    display: none;
  }

  .role-switch__hint {
    display: none;
  }
}
@media (max-width: 767px) {
  .header { flex-wrap: wrap; gap: 0.5rem; padding: 0.5rem 1rem; }
  .header__left { flex: 1 1 100%; gap: 0.75rem; }
  .header__title { max-width: none; white-space: normal; font-size: 1rem; }
  .header__right { width: 100%; justify-content: space-between; }
  .role-switch button { min-height: 40px; padding-inline: 0.875rem; }
  .header__right > .btn { min-height: 40px; }
}
</style>
