<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { cupoSalud } from '../../mocks/cartola'
import { solicitudesPropias } from '../../mocks/solicitudes'
import { clp, etiquetaSolicitud, fechaCorta, tonoSolicitud } from '../../utils/formato'

const ultimas = computed(() => solicitudesPropias().slice(0, 5))
const usoPct = computed(() => Math.round((cupoSalud.utilizado / cupoSalud.anual) * 100))
</script>

<template>
  <PageHeader descripcion="Resumen de su participación en el Comité de Bienestar." />

  <div class="meta-row" aria-label="Estado del socio">
    <span>Estado socio: <strong>Activo</strong></span>
    <span>Antigüedad: <strong>1 año 4 meses</strong></span>
    <span>Aportes: <strong>Al día</strong></span>
    <span>Próximo beneficio: <strong>Bono de Invierno</strong></span>
  </div>

  <section class="finance-block" aria-labelledby="salud-title">
    <h2 id="salud-title" class="finance-block__title">Reembolso de salud 2026</h2>
    <dl class="finance-grid">
      <div>
        <dt>Disponible</dt>
        <dd>{{ clp(cupoSalud.disponible) }}</dd>
      </div>
      <div>
        <dt>Utilizado</dt>
        <dd>{{ clp(cupoSalud.utilizado) }}</dd>
      </div>
      <div>
        <dt>Tope anual</dt>
        <dd>{{ clp(cupoSalud.anual) }}</dd>
      </div>
    </dl>
    <div class="progress" role="progressbar" :aria-valuenow="usoPct" aria-valuemin="0" aria-valuemax="100">
      <span :style="{ width: `${usoPct}%` }" />
    </div>
  </section>

  <div class="section-head">
    <h2>Acciones</h2>
  </div>
  <div class="actions">
    <RouterLink class="btn btn-primary" to="/socio/reembolsos">Solicitar reembolso</RouterLink>
    <RouterLink class="btn btn-secondary" to="/socio/beneficios">Solicitar beneficio</RouterLink>
    <RouterLink class="btn btn-secondary" to="/socio/cartola">Ver cartola</RouterLink>
  </div>

  <div class="section-head">
    <h2>Últimas solicitudes</h2>
    <RouterLink class="btn btn-secondary btn-sm" to="/socio/solicitudes">Ver todas</RouterLink>
  </div>

  <div class="table-wrap solo-tabla">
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
        <tr v-for="item in ultimas" :key="item.id">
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
    <article v-for="item in ultimas" :key="item.id" class="record">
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
