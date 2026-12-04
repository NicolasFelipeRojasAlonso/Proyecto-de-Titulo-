<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppLogo from '../components/AppLogo.vue'
import certificacion from '../assets/brand/certificacion-ambiental.png'
import { ingresar } from '../composables/useSession'
import { ApiError } from '../api/client'

const router = useRouter()
const route = useRoute()

const email = ref('')
const password = ref('')
const cargando = ref(false)
const error = ref('')

const perfilHint =
  route.query.perfil === 'directorio'
    ? 'Use directorio@peralillo.demo / directorio123'
  : route.query.perfil === 'socio'
    ? 'Use elena.vargas@ejemplo.cl / socio123 (carencia OK) o nuevo.socio@ejemplo.cl (carencia NO)'
    : ''

async function entrar() {
  error.value = ''
  if (!email.value.trim() || !password.value) {
    error.value = 'Ingrese correo y contraseña.'
    return
  }
  cargando.value = true
  try {
    await ingresar(email.value.trim(), password.value)
    router.push(route.query.redirect?.toString() || '/')
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'No fue posible iniciar sesión.'
  } finally {
    cargando.value = false
  }
}
</script>

<template>
  <div class="login">
    <section class="login__inst" aria-label="Identidad institucional">
      <div class="login__inst-inner">
        <header class="login__inst-top">
          <div class="login__logo-box">
            <AppLogo variante="horizontal" />
          </div>
        </header>

        <div class="login__inst-mid">
          <h1 class="login__heading">Comité de Bienestar</h1>
          <p class="login__subtitle">Gestor Documental para Socios</p>
          <p class="login__tagline">
            Plataforma para la gestión de socios, beneficios, reembolsos y aportes del Comité de
            Bienestar.
          </p>
          <div class="login__muni-block">
            <hr class="login__accent" aria-hidden="true" />
            <p class="login__muni">Municipalidad de Peralillo</p>
          </div>
        </div>

        <footer class="login__seal">
          <img
            class="login__seal-img"
            :src="certificacion"
            alt="Certificación ambiental de la Municipalidad de Peralillo"
            width="52"
            height="52"
          />
          <span>Certificación ambiental municipal</span>
        </footer>
      </div>
    </section>

    <section class="login__access" aria-label="Acceso al sistema">
      <form class="login__form" :aria-busy="cargando" @submit.prevent="entrar">
        <div class="login__form-heading">
          <span class="login__eyebrow">Comité de Bienestar</span>
          <h2>Acceso al sistema</h2>
          <p class="login__instructions">Ingrese con su correo y contraseña.</p>
        </div>
        <p v-if="perfilHint" class="hint">{{ perfilHint }}</p>
        <label class="field">
          <span>Correo</span>
          <input v-model="email" type="email" name="email" autocomplete="username" :aria-describedby="error ? 'login-error' : undefined" required />
        </label>
        <label class="field">
          <span>Contraseña</span>
          <input v-model="password" type="password" name="clave" autocomplete="current-password" :aria-describedby="error ? 'login-error' : undefined" required />
        </label>
        <p v-if="error" id="login-error" class="form-error" role="alert">{{ error }}</p>
        <button class="btn btn-primary" type="submit" :disabled="cargando">
          {{ cargando ? 'Ingresando…' : 'Ingresar' }}
        </button>
      </form>
    </section>
  </div>
</template>

<style scoped>
.login {
  min-height: 100dvh;
  display: grid;
  grid-template-columns: 42% minmax(0, 58%);
  background: var(--surface);
}
.login__inst { background: var(--brand-primary); color: white; padding: clamp(2rem, 4vw, 4.5rem); }
.login__inst-inner { min-height: calc(100dvh - 8rem); display: flex; flex-direction: column; justify-content: space-between; gap: 3rem; }
.login__logo-box { width: min(360px, 100%); background: white; padding: 1.25rem; border-radius: var(--radius-sm); }
.login__heading { font-size: clamp(2rem, 3.2vw, 3rem); font-weight: 650; letter-spacing: -0.035em; line-height: 1.15; max-width: 12ch; }
.login__subtitle { margin-top: 1rem; font-size: 1.125rem; font-weight: 500; }
.login__tagline { margin-top: 1.5rem; color: #e5eef4; max-width: 35ch; line-height: 1.7; }
.login__muni-block { margin-top: 2rem; }
.login__accent { border: 0; height: 3px; width: 48px; margin: 0 0 1rem; background: var(--brand-accent); }
.login__muni { font-size: 0.875rem; color: #e5eef4; }
.login__seal { display: flex; align-items: center; gap: 0.75rem; color: #e5eef4; font-size: 0.8125rem; }
.login__seal-img { width: 40px; height: 40px; object-fit: contain; flex-shrink: 0; }
.login__access { display: grid; place-items: center; padding: 3rem; }
.login__form { width: min(420px, 100%); display: grid; gap: 1.5rem; }
.login__form-heading { margin-bottom: 0.5rem; }
.login__eyebrow { display: block; font-size: 0.875rem; font-weight: 600; color: var(--brand-primary); margin-bottom: 0.75rem; }
.login__form h2 { font-size: 2rem; letter-spacing: -0.03em; font-weight: 650; }
.login__instructions { margin-top: 0.75rem; color: var(--muted); }
.login__form .btn { min-height: 48px; font-size: 1rem; }
.hint { padding: 0.75rem; border-left: 3px solid var(--brand-accent); background: var(--brand-accent-soft); font-size: 0.875rem; overflow-wrap: anywhere; }
@media (max-width: 767px) {
  .login { grid-template-columns: minmax(0, 1fr); align-content: start; }
  .login__inst { padding: 1.5rem; border-bottom: 3px solid var(--brand-accent); }
  .login__inst-inner { min-height: auto; gap: 1.5rem; }
  .login__logo-box { max-width: 270px; padding: 0.875rem; }
  .login__heading { font-size: 1.5rem; max-width: none; }
  .login__subtitle { font-size: 0.875rem; margin-top: 0.5rem; }
  .login__tagline, .login__muni-block, .login__seal { display: none; }
  .login__access { padding: 2rem 1.5rem 3rem; }
  .login__form { gap: 1.25rem; }
  .login__form h2 { font-size: 1.75rem; }
  .login__eyebrow { display: none; }
}
</style>
