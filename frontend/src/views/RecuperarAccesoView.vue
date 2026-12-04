<script setup lang="ts">
import { ref } from 'vue'
import { solicitarRecuperacionApi } from '../api/auth'
import { ApiError } from '../api/client'

const email = ref('')
const enviado = ref(false)
const error = ref('')

async function enviar() {
  error.value = ''
  try {
    await solicitarRecuperacionApi(email.value.trim())
    enviado.value = true
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'No fue posible registrar la solicitud.'
  }
}
</script>

<template>
  <div class="login">
    <form class="login__form panel" data-testid="m01-recuperar" @submit.prevent="enviar">
      <h2>Recuperar acceso</h2>
      <p class="hint">
        Si el correo corresponde a una cuenta habilitada, recibirás instrucciones para recuperar el acceso.
      </p>
      <label class="field">
        <span>Correo</span>
        <input v-model="email" type="email" data-testid="m01-rec-email" required />
      </label>
      <p v-if="error" class="form-error" role="alert">{{ error }}</p>
      <p v-if="enviado" class="callout callout--ok">Solicitud recibida.</p>
      <button class="btn btn-primary" type="submit">Enviar</button>
      <router-link class="btn btn-secondary" :to="{ name: 'login' }">Volver</router-link>
    </form>
  </div>
</template>