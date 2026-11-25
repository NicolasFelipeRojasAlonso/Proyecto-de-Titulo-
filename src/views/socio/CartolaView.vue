<script setup lang="ts">
import PageHeader from '../../components/PageHeader.vue'
import StatStrip from '../../components/StatStrip.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { beneficiosCartola, cupoSalud, movimientosSalud } from '../../mocks/cartola'
import { clp, fechaCorta } from '../../utils/formato'
</script>

<template>
  <PageHeader descripcion="Cupo anual de salud y beneficios sociales del socio." />

  <StatStrip
    :items="[
      { label: 'Cupo anual salud', value: clp(cupoSalud.anual) },
      { label: 'Utilizado', value: clp(cupoSalud.utilizado) },
      { label: 'Disponible', value: clp(cupoSalud.disponible) },
    ]"
  />

  <div class="section-head"><h2>Movimientos salud</h2></div>
  <div class="table-wrap table-wrap--hero solo-tabla">
    <table class="data">
      <thead>
        <tr>
          <th>Fecha</th>
          <th>Tipo</th>
          <th>Medio/N° pago</th>
          <th>Monto</th>
          <th>Saldo</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="movimiento in movimientosSalud" :key="movimiento.medio">
          <td>{{ fechaCorta(movimiento.fecha) }}</td>
          <td>{{ movimiento.tipo }}</td>
          <td>{{ movimiento.medio }}</td>
          <td>{{ clp(movimiento.monto) }}</td>
          <td>{{ clp(movimiento.saldo) }}</td>
        </tr>
      </tbody>
    </table>
  </div>
  <div class="solo-tarjetas">
    <article v-for="movimiento in movimientosSalud" :key="movimiento.medio" class="record">
      <header>
        <strong>{{ movimiento.tipo }}</strong>
        <span>{{ clp(movimiento.monto) }}</span>
      </header>
      <dl>
        <div>
          <dt>Fecha</dt>
          <dd>{{ fechaCorta(movimiento.fecha) }}</dd>
        </div>
        <div>
          <dt>Medio</dt>
          <dd>{{ movimiento.medio }}</dd>
        </div>
        <div>
          <dt>Saldo</dt>
          <dd>{{ clp(movimiento.saldo) }}</dd>
        </div>
      </dl>
    </article>
  </div>

  <div class="section-head"><h2>Beneficios sociales</h2></div>
  <div class="table-wrap">
    <table class="data">
      <thead>
        <tr>
          <th>Beneficio</th>
          <th>Periodo</th>
          <th>Estado</th>
          <th>Monto</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="beneficio in beneficiosCartola" :key="beneficio.nombre">
          <td>{{ beneficio.nombre }}</td>
          <td>{{ beneficio.periodo }}</td>
          <td><StatusBadge :texto="beneficio.estado" :tono="beneficio.tono" /></td>
          <td>{{ beneficio.monto }}</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
