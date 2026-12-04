<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { confirmarRecuperacionApi, logoutApi, previsualizarRecuperacionApi } from '../api/auth'
import { autenticado, usuario } from '../composables/useSession'
import { ApiError } from '../api/client'

const router = useRouter()
const token = ref('')
const email = ref('')
const password = ref('')
const confirm = ref('')
const error = ref('')

onMounted(async () => {
  const hash = window.location.hash.replace(/^#/, '')
  const t = new URLSearchParams(hash).get('t') ?? ''
  if (!t) {
    error.value = 'Enlace incompleto.'
    return
  }
  token.value = t
  window.history.replaceState(null, '', window.location.pathname)
  try {
    const data = await previsualizarRecuperacionApi(t)
    email.value = data.email_enmascarado
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'Enlace inválido o vencido.'
  }
})

async function enviar() {
  if (password.value !== confirm.value) {
    error.value = 'La confirmación no coincide.'
    return
  }
  try {
    await confirmarRecuperacionApi(token.value, password.value, confirm.value)
    try {
      await logoutApi()
    } catch {
      /* revocación M01 ya cerró la sesión en servidor */
    }
    usuario.value = null
    autenticado.value = false
    await router.push({ name: 'login', query: { perfil: 'socio' } })
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'No fue posible restablecer.'
  }
}
</script>

<template>
  <div class="login">
    <form class="login__form panel" data-testid="m01-rec-confirm" @submit.prevent="enviar">
      <h2>Nueva contraseña</h2>
      <p v-if="email" class="hint">{{ email }}</p>
      <label class="field">
        <span>Contraseña nueva</span>
        <input v-model="password" type="password" data-testid="m01-rec-pass" required minlength="8" />
      </label>
      <label class="field">
        <span>Confirmar</span>
        <input v-model="confirm" type="password" data-testid="m01-rec-pass2" required minlength="8" />
      </label>
      <p v-if="error" class="form-error" role="alert">{{ error }}</p>
      <button class="btn btn-primary" type="submit" data-testid="m01-rec-submit">Guardar</button>
    </form>
  </div>
</template>