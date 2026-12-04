<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { confirmarActivacionApi, previsualizarActivacionApi } from '../api/auth'
import { ApiError } from '../api/client'

const router = useRouter()
const token = ref('')
const email = ref('')
const nombre = ref('')
const password = ref('')
const confirm = ref('')
const error = ref('')
const ok = ref(false)

onMounted(async () => {
  const hash = window.location.hash.replace(/^#/, '')
  const params = new URLSearchParams(hash)
  const t = params.get('t') ?? ''
  if (!t) {
    error.value = 'Enlace incompleto. Solicite una reemisión autorizada.'
    return
  }
  token.value = t
  window.history.replaceState(null, '', window.location.pathname)
  try {
    const data = await previsualizarActivacionApi(t)
    email.value = data.email_enmascarado
    nombre.value = data.nombre
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'Enlace inválido o vencido.'
  }
})

async function enviar() {
  error.value = ''
  if (password.value !== confirm.value) {
    error.value = 'La confirmación no coincide.'
    return
  }
  try {
    await confirmarActivacionApi(token.value, password.value, confirm.value)
    ok.value = true
    await router.push({ name: 'login', query: { perfil: 'socio' } })
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'No fue posible activar la cuenta.'
  }
}
</script>

<template>
  <div class="login">
    <form class="login__form panel" data-testid="m01-activacion" @submit.prevent="enviar">
      <h2>Activar cuenta</h2>
      <p v-if="nombre" class="hint">{{ nombre }} — {{ email }}</p>
      <label class="field">
        <span>Nueva contraseña</span>
        <input v-model="password" type="password" data-testid="m01-act-pass" required minlength="8" />
      </label>
      <label class="field">
        <span>Confirmar</span>
        <input v-model="confirm" type="password" data-testid="m01-act-confirm" required minlength="8" />
      </label>
      <p v-if="error" class="form-error" role="alert">{{ error }}</p>
      <p v-if="ok" class="callout callout--ok">Cuenta activa. Ingrese con su nueva contraseña.</p>
      <button class="btn btn-primary" type="submit" data-testid="m01-act-submit">Activar</button>
    </form>
  </div>
</template>