<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import logoMunicipal from '../assets/brand/logo-municipalidad-peralillo.png'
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
            <img
              class="login__logo"
              :src="logoMunicipal"
              alt="Ilustre Municipalidad de Peralillo"
              width="1448"
              height="441"
            />
          </div>
        </header>

        <div class="login__inst-mid">
          <h1 class="login__heading">Comité de Bienestar</h1>
          <p class="login__subtitle">Sistema de Gestión Integral</p>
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
      <form class="login__form" @submit.prevent="entrar">
        <h2>Acceso al sistema</h2>
        <p v-if="perfilHint" class="hint">{{ perfilHint }}</p>
        <label class="field">
          <span>Correo</span>
          <input v-model="email" type="email" name="email" autocomplete="username" required />
        </label>
        <label class="field">
          <span>Contraseña</span>
          <input v-model="password" type="password" name="clave" autocomplete="current-password" required />
        </label>
        <p v-if="error" class="form-error">{{ error }}</p>
        <button class="btn btn-primary" type="submit" :disabled="cargando">
          {{ cargando ? 'Ingresando…' : 'Ingresar' }}
        </button>
      </form>
    </section>
  </div>
</template>

<style scoped>
.login {
  min-height: 100vh;
  display: grid;
  grid-template-columns: 42% minmax(0, 58%);
  background: var(--bg);
}

.login__inst {
  background: var(--brand-primary);
  color: #fff;
  border-right: 1px solid var(--brand-primary-strong);
  box-sizing: border-box;
  min-height: 100vh;
  padding: 48px;
}

.login__inst-inner {
  min-height: calc(100vh - 96px);
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 2rem;
  max-width: 100%;
}

.login__inst-top {
  flex: 0 0 auto;
}

.login__logo-box {
  display: block;
  width: 100%;
  max-width: 360px;
  background: #fff;
  padding: 14px 16px;
  border-radius: 4px;
  box-sizing: border-box;
}

.login__logo {
  display: block;
  width: 100%;
  max-width: 100%;
  height: auto;
  object-fit: contain;
}

.login__inst-mid {
  flex: 0 1 auto;
  max-width: 36rem;
}

.login__heading {
  font-size: 20px;
  font-weight: 600;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: #fff;
  line-height: 1.3;
}

.login__subtitle {
  margin-top: 0.5rem;
  font-size: 16px;
  color: #fff;
  font-weight: 500;
  line-height: 1.35;
}

.login__tagline {
  margin-top: 0.85rem;
  font-size: 14px;
  color: rgba(255, 255, 255, 0.85);
  line-height: 1.5;
  max-width: 42ch;
}

.login__muni-block {
  margin-top: 1.25rem;
}

.login__accent {
  border: 0;
  height: 2px;
  width: 48px;
  margin: 0 0 0.55rem;
  background: var(--brand-accent);
}

.login__muni {
  margin: 0;
  font-size: 13px;
  font-weight: 500;
  color: rgba(255, 255, 255, 0.9);
  letter-spacing: 0.02em;
}

.login__seal {
  flex: 0 0 auto;
  display: flex;
  align-items: center;
  gap: 0.6rem;
  font-size: 11px;
  color: rgba(255, 255, 255, 0.78);
  max-width: 360px;
}

.login__seal-img {
  width: 40px;
  height: 40px;
  object-fit: contain;
  flex-shrink: 0;
}

.login__access {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 2rem;
  min-height: 100vh;
  background: var(--bg);
  box-sizing: border-box;
}

.login__form {
  width: min(420px, 100%);
  background: var(--surface);
  border: 1px solid var(--line-soft);
  border-radius: var(--radius-md);
  padding: 1.35rem 1.25rem;
  display: grid;
  gap: 1rem;
}

.login__form h2 {
  font-size: 18px;
  font-weight: 600;
  margin-bottom: 0.15rem;
}

.hint {
  font-size: 12px;
  color: var(--muted);
  line-height: 1.4;
}

@media (max-width: 1100px) {
  .login__inst {
    padding: 40px 36px;
  }

  .login__inst-inner {
    min-height: calc(100vh - 80px);
  }
}

@media (max-width: 860px) {
  .login {
    grid-template-columns: 1fr;
  }

  .login__inst {
    min-height: auto;
    padding: 1.25rem 1.25rem 1rem;
  }

  .login__inst-inner {
    min-height: 0;
    gap: 1rem;
    justify-content: flex-start;
  }

  .login__logo-box {
    max-width: min(360px, 100%);
  }

  .login__inst-mid .login__subtitle,
  .login__inst-mid .login__tagline,
  .login__muni-block,
  .login__seal {
    display: none;
  }

  .login__inst-mid {
    margin-top: 0.25rem;
  }

  .login__heading {
    font-size: 17px;
    letter-spacing: 0.05em;
  }

  .login__access {
    min-height: auto;
    padding: 1.25rem 1.25rem 2rem;
  }
}

@media (max-width: 480px) {
  .login__inst {
    padding: 1rem 1rem 0.85rem;
  }
}
</style>