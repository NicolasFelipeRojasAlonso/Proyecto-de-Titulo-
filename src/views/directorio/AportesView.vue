<script setup lang="ts">
import { ref } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import StatStrip from '../../components/StatStrip.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { conciliacion, finanzasMes } from '../../mocks/finanzas'
import { clp } from '../../utils/formato'

const archivo = ref('')
const inputArchivo = ref<HTMLInputElement | null>(null)

function onArchivo(event: Event) {
  const input = event.target as HTMLInputElement
  archivo.value = input.files?.[0]?.name ?? ''
  input.value = ''
}
</script>

<template>
  <PageHeader descripcion="Descuento del 4%, aporte municipal y conciliación de nómina." />

  <StatStrip
    :items="[
      { label: 'Aportes mensuales', value: clp(finanzasMes.descuentosSocios) },
      { label: 'Descuento 4%', value: '4%' },
      { label: 'Aporte municipal', value: clp(finanzasMes.aporteMunicipal) },
    ]"
  />

  <div class="section-head">
    <h2>Importar nómina RR.HH.</h2>
  </div>
  <section class="panel">
    <div class="panel__body stack">
      <p class="muted">Seleccione un archivo Excel con la nómina del periodo a conciliar.</p>
      <div class="actions">
        <button class="btn btn-secondary" type="button" @click="inputArchivo?.click()">Seleccionar Excel</button>
        <input ref="inputArchivo" class="sr-only" type="file" accept=".xlsx,.xls,.csv" @change="onArchivo" />
      </div>
      <p v-if="archivo" class="note" role="status">Archivo seleccionado: {{ archivo }}.</p>
    </div>
  </section>

  <div class="section-head">
    <h2>Conciliación</h2>
  </div>
  <StatStrip
    :items="[
      { label: 'Socios procesados', value: String(conciliacion.sociosProcesados) },
      { label: 'Total descuentos', value: clp(conciliacion.totalDescuentos) },
      { label: 'Diferencias', value: String(conciliacion.diferencias) },
    ]"
  />
  <p style="margin: 0.65rem 0">
    <StatusBadge :texto="conciliacion.estado.toUpperCase()" tono="energia" />
  </p>
  <div class="table-wrap table-wrap--hero">
    <table class="data">
      <thead>
        <tr>
          <th>RUN</th>
          <th>Detalle</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in conciliacion.detalle" :key="item.run">
          <td>{{ item.run }}</td>
          <td>{{ item.texto }}</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
