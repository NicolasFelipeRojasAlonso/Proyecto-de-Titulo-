<script setup lang="ts">
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { solicitudesPropias } from '../../mocks/solicitudes'
import { clp, etiquetaSolicitud, fechaCorta, tonoSolicitud } from '../../utils/formato'

const solicitudes = solicitudesPropias()
</script>

<template>
  <PageHeader descripcion="Historial de solicitudes presentadas por el socio." />

  <div class="table-wrap table-wrap--hero solo-tabla">
    <table class="data">
      <thead>
        <tr>
          <th>Tipo</th>
          <th>Fecha</th>
          <th>Monto</th>
          <th>Estado</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in solicitudes" :key="item.id">
          <td>{{ item.tipo }}</td>
          <td>{{ fechaCorta(item.fecha) }}</td>
          <td>{{ clp(item.monto) }}</td>
          <td>
            <StatusBadge :texto="etiquetaSolicitud(item.estado)" :tono="tonoSolicitud(item.estado)" />
          </td>
        </tr>
      </tbody>
    </table>
  </div>

  <div class="solo-tarjetas">
    <article v-for="item in solicitudes" :key="item.id" class="record">
      <header>
        <strong>{{ item.tipo }}</strong>
        <StatusBadge :texto="etiquetaSolicitud(item.estado)" :tono="tonoSolicitud(item.estado)" />
      </header>
      <dl>
        <div>
          <dt>Fecha</dt>
          <dd>{{ fechaCorta(item.fecha) }}</dd>
        </div>
        <div>
          <dt>Monto</dt>
          <dd>{{ clp(item.monto) }}</dd>
        </div>
      </dl>
    </article>
  </div>
</template>
