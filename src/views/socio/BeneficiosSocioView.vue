<script setup lang="ts">
import { computed, ref } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import { beneficios } from '../../mocks/beneficios'
import type { Beneficio } from '../../types'

const seleccionado = ref<Beneficio | null>(null)
const declarado = ref(false)
const folio = ref('')

const beneficio = computed(() => beneficios.find((item) => item.id === seleccionado.value?.id) ?? null)

function elegir(item: Beneficio) {
  seleccionado.value = item
  declarado.value = false
  folio.value = ''
}

function confirmar() {
  if (!seleccionado.value || !declarado.value) return
  folio.value = String(300 + (Date.now() % 500)).padStart(6, '0')
}
</script>

<template>
  <PageHeader descripcion="Catálogo disponible para el socio. Montos por definir." />

  <div class="table-wrap">
    <table class="data">
      <thead>
        <tr>
          <th>Beneficio</th>
          <th>Tipo</th>
          <th>Requisito</th>
          <th>Acción</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in beneficios" :key="item.id">
          <td>{{ item.nombre }}</td>
          <td>{{ item.tipo }}</td>
          <td>{{ item.requisito }}</td>
          <td>
            <button class="btn btn-secondary btn-sm" type="button" @click="elegir(item)">Solicitar</button>
          </td>
        </tr>
      </tbody>
    </table>
  </div>

  <section v-if="beneficio" class="panel" style="margin-top: 1rem">
    <form class="panel__body stack" @submit.prevent="confirmar">
      <h2 class="panel__title">Solicitar {{ beneficio.nombre }}</h2>
      <p v-if="folio" class="success" role="status">
        Solicitud #{{ folio }} registrada correctamente.
      </p>
      <template v-else>
        <p class="muted">{{ beneficio.documentacion }}</p>
        <label class="declaration">
          <input v-model="declarado" type="checkbox" />
          <span>Declaro que los antecedentes y documentos presentados son auténticos.</span>
        </label>
        <div class="actions">
          <button class="btn btn-primary" type="submit" :disabled="!declarado">Enviar solicitud</button>
          <button class="btn btn-secondary" type="button" @click="seleccionado = null">Cancelar</button>
        </div>
      </template>
    </form>
  </section>
</template>
