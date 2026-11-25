<script setup lang="ts">
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { cargasDemo } from '../../mocks/socios'
import { fechaCorta } from '../../utils/formato'
</script>

<template>
  <PageHeader descripcion="Cargas familiares registradas y vigentes asociadas al socio." />

  <div class="list-rows">
    <article v-for="carga in cargasDemo" :key="carga.id" class="list-row">
      <div class="list-row__top">
        <h2 class="list-row__name">{{ carga.nombre }}</h2>
        <StatusBadge texto="Vigente" tono="agro" />
      </div>
      <p class="list-row__meta">{{ carga.parentesco }} · {{ carga.run }}</p>
      <p class="list-row__detail">Nacimiento: {{ fechaCorta(carga.nacimiento) }}</p>
    </article>
  </div>
</template>
