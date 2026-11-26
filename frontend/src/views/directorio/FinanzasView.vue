<script setup lang="ts">
import { computed } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import StatStrip from '../../components/StatStrip.vue'
import { finanzasMes } from '../../mocks/finanzas'
import { clp } from '../../utils/formato'

const ingresos = computed(() => [
  { nombre: 'Descuentos de socios', monto: finanzasMes.descuentosSocios },
  { nombre: 'Aporte municipal', monto: finanzasMes.aporteMunicipal },
])

const egresos = computed(() => [
  { nombre: 'Beneficios sociales', monto: finanzasMes.beneficios },
  { nombre: 'Reembolsos de salud', monto: finanzasMes.reembolsos },
])

const totalIngresos = computed(() => ingresos.value.reduce((suma, item) => suma + item.monto, 0))
const totalEgresos = computed(() => egresos.value.reduce((suma, item) => suma + item.monto, 0))
const maximo = computed(() =>
  Math.max(totalIngresos.value, ...ingresos.value.map((i) => i.monto), ...egresos.value.map((i) => i.monto)),
)

function ancho(monto: number) {
  return `${Math.round((monto / maximo.value) * 100)}%`
}
</script>

<template>
  <PageHeader :descripcion="`Resumen financiero del periodo ${finanzasMes.periodo}.`" />

  <StatStrip
    :items="[
      { label: 'Ingresos', value: clp(totalIngresos) },
      { label: 'Egresos', value: clp(totalEgresos) },
      { label: 'Resultado', value: clp(totalIngresos - totalEgresos) },
    ]"
  />

  <div class="section-head"><h2>Ingresos</h2></div>
  <section class="panel panel__body">
    <div v-for="item in ingresos" :key="item.nombre" class="bar-row">
      <span>{{ item.nombre }}</span>
      <div class="bar" aria-hidden="true"><span :style="{ width: ancho(item.monto) }" /></div>
      <strong>{{ clp(item.monto) }}</strong>
    </div>
  </section>

  <div class="section-head"><h2>Egresos</h2></div>
  <section class="panel panel__body">
    <div v-for="item in egresos" :key="item.nombre" class="bar-row">
      <span>{{ item.nombre }}</span>
      <div class="bar" aria-hidden="true"><span class="egreso" :style="{ width: ancho(item.monto) }" /></div>
      <strong>{{ clp(item.monto) }}</strong>
    </div>
  </section>
</template>
