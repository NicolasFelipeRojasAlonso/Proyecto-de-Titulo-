<script setup lang="ts">
import { computed, ref } from 'vue'
import { RouterLink } from 'vue-router'
import PageHeader from '../../components/PageHeader.vue'
import StatStrip from '../../components/StatStrip.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { resumenDirectorio } from '../../mocks/finanzas'
import { solicitudesAtencion } from '../../mocks/solicitudes'
import type { EstadoSolicitud } from '../../types'
import {
  clp,
  etiquetaSolicitud,
  etiquetaUrgencia,
  fechaCorta,
  tonoSolicitud,
  urgenciaDias,
} from '../../utils/formato'

const filtro = ref<'todas' | 'pendiente' | 'observada' | 'en_revision'>('todas')
const busqueda = ref('')

const indicadores = [
  { label: 'Solicitudes pendientes', value: String(resumenDirectorio.pendientes) },
  { label: 'Observadas', value: String(resumenDirectorio.observadas) },
  { label: 'Pagos pendientes', value: String(resumenDirectorio.pagosPendientes) },
  { label: 'Socios activos', value: String(resumenDirectorio.sociosActivos) },
]

const atencion = computed(() => {
  const base = solicitudesAtencion()
  return base.filter((item) => {
    const okFiltro =
      filtro.value === 'todas' ||
      (filtro.value === 'pendiente' && item.estado === 'pendiente') ||
      (filtro.value === 'observada' && item.estado === 'observada') ||
      (filtro.value === 'en_revision' && item.estado === 'en_revision')
    const texto = `${item.socio} ${item.tipo}`.toLowerCase()
    return okFiltro && texto.includes(busqueda.value.trim().toLowerCase())
  })
})

function estadoLabel(estado: EstadoSolicitud) {
  return etiquetaSolicitud(estado)
}
</script>

<template>
  <PageHeader descripcion="Resumen operativo del Comité de Bienestar." />

  <StatStrip :items="indicadores" />

  <div class="section-head">
    <h2>Solicitudes que requieren atención</h2>
    <p>8 días: normal · 21 días: advertencia · 34 días: crítico (solo alerta visual).</p>
  </div>

  <div class="toolbar">
    <div class="filters" role="group" aria-label="Filtrar solicitudes">
      <button type="button" :aria-pressed="filtro === 'todas'" @click="filtro = 'todas'">Todas</button>
      <button type="button" :aria-pressed="filtro === 'pendiente'" @click="filtro = 'pendiente'">
        Pendientes
      </button>
      <button type="button" :aria-pressed="filtro === 'observada'" @click="filtro = 'observada'">
        Observadas
      </button>
    </div>
    <label class="field">
      <span class="sr-only">Buscar</span>
      <input v-model="busqueda" type="search" placeholder="Buscar socio o tipo…" />
    </label>
  </div>

  <div class="table-wrap table-wrap--wide solo-tabla">
    <table class="data">
      <thead>
        <tr>
          <th>Socio</th>
          <th>Tipo</th>
          <th>Ingreso</th>
          <th>Antigüedad</th>
          <th>Monto</th>
          <th>Estado</th>
          <th>Acción</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in atencion" :key="item.id">
          <td>{{ item.socio }}</td>
          <td>{{ item.tipo }}</td>
          <td>{{ fechaCorta(item.fecha) }}</td>
          <td>
            <span :class="`dias dias--${urgenciaDias(item.diasPendientes)}`">
              {{ item.diasPendientes }} d · {{ etiquetaUrgencia(item.diasPendientes) }}
            </span>
          </td>
          <td>{{ clp(item.monto) }}</td>
          <td>
            <StatusBadge :texto="estadoLabel(item.estado)" :tono="tonoSolicitud(item.estado)" />
          </td>
          <td>
            <RouterLink class="btn btn-secondary btn-sm" :to="`/directorio/solicitudes/${item.id}`">
              Revisar
            </RouterLink>
          </td>
        </tr>
      </tbody>
    </table>
  </div>

  <div class="solo-tarjetas">
    <article v-for="item in atencion" :key="item.id" class="record">
      <header>
        <strong>{{ item.socio }}</strong>
        <StatusBadge :texto="estadoLabel(item.estado)" :tono="tonoSolicitud(item.estado)" />
      </header>
      <dl>
        <div>
          <dt>Tipo</dt>
          <dd>{{ item.tipo }}</dd>
        </div>
        <div>
          <dt>Ingreso</dt>
          <dd>{{ fechaCorta(item.fecha) }}</dd>
        </div>
        <div>
          <dt>Antigüedad</dt>
          <dd :class="`dias dias--${urgenciaDias(item.diasPendientes)}`">
            {{ item.diasPendientes }} días
          </dd>
        </div>
        <div>
          <dt>Monto</dt>
          <dd>{{ clp(item.monto) }}</dd>
        </div>
      </dl>
      <RouterLink class="btn btn-secondary btn-sm" :to="`/directorio/solicitudes/${item.id}`">Revisar</RouterLink>
    </article>
  </div>
</template>
