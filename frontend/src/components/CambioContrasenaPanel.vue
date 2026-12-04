<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { cambiarContrasenaApi } from '../api/auth'
import { ApiError } from '../api/client'
import { salir } from '../composables/useSession'

const router = useRouter()
const actual = ref('')
const nueva = ref('')
const confirmacion = ref('')
const error = ref('')
const ok = ref('')
const cargando = ref(false)

async function enviar() {
  error.value = ''
  ok.value = ''
  if (nueva.value !== confirmacion.value) {
    error.value = 'La confirmación no coincide.'
    return
  }
  cargando.value = true
  try {
    await cambiarContrasenaApi(actual.value, nueva.value, confirmacion.value)
    ok.value = 'Contraseña actualizada. Debe ingresar nuevamente.'
    await salir()
    await router.push({ name: 'login', query: { perfil: 'socio' } })
  } catch (e) {
    error.value =
      e instanceof ApiError
        ? e.errors?.password_actual?.[0] ?? e.message
        : 'No fue posible cambiar la contraseña.'
  } finally {
    cargando.value = false
  }
}
</script>

<template>
  <section class="panel" data-testid="m01-cambio-contrasena">
    <div class="panel__body">
      <h3>Seguridad de la cuenta</h3>
      <p class="hint">Cambio autenticado (M01-CP08). Al confirmar se revocan otras sesiones y tokens.</p>
      <form class="form-grid" @submit.prevent="enviar">
        <label class="field">
          <span>Contraseña actual</span>
          <input v-model="actual" type="password" autocomplete="current-password" data-testid="m01-pass-actual" required />
        </label>
        <label class="field">
          <span>Nueva contraseña</span>
          <input v-model="nueva" type="password" autocomplete="new-password" data-testid="m01-pass-nueva" required minlength="8" />
        </label>
        <label class="field">
          <span>Confirmar nueva</span>
          <input v-model="confirmacion" type="password" autocomplete="new-password" data-testid="m01-pass-confirm" required minlength="8" />
        </label>
        <p v-if="error" class="form-error" role="alert">{{ error }}</p>
        <p v-if="ok" class="callout callout--ok">{{ ok }}</p>
        <button class="btn btn-primary" type="submit" :disabled="cargando" data-testid="m01-pass-submit">
          {{ cargando ? 'Guardando…' : 'Cambiar contraseña' }}
        </button>
      </form>
    </div>
  </section>
</template>

<style scoped>
.form-grid {
  display: grid;
  gap: 0.85rem;
  max-width: 28rem;
  margin-top: 0.75rem;
}

.hint {
  font-size: 0.875rem;
  color: var(--muted);
}
</style>