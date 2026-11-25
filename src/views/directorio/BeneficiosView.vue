<script setup lang="ts">
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { beneficios } from '../../mocks/beneficios'
</script>

<template>
  <PageHeader descripcion="Catálogo de beneficios vigentes, requisitos y documentación." />

  <div class="table-wrap solo-tabla">
    <table class="data">
      <thead>
        <tr>
          <th>Nombre</th>
          <th>Tipo</th>
          <th>Requisito</th>
          <th>Documentación</th>
          <th>Estado</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in beneficios" :key="item.id">
          <td>{{ item.nombre }}</td>
          <td>{{ item.tipo }}</td>
          <td>{{ item.requisito }}</td>
          <td>{{ item.documentacion }}</td>
          <td>
            <StatusBadge :texto="item.activo ? 'Activo' : 'Inactivo'" :tono="item.activo ? 'agro' : 'neutral'" />
          </td>
        </tr>
      </tbody>
    </table>
  </div>

  <div class="solo-tarjetas">
    <article v-for="item in beneficios" :key="item.id" class="record">
      <header>
        <strong>{{ item.nombre }}</strong>
        <StatusBadge texto="Activo" tono="agro" />
      </header>
      <p class="kicker">{{ item.tipo }}</p>
      <p>{{ item.requisito }}</p>
      <p class="muted">{{ item.documentacion }}</p>
    </article>
  </div>
</template>
