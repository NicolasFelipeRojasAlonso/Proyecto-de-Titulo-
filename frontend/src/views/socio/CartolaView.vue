<script setup lang="ts">
import { onMounted, ref } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import StatStrip from '../../components/StatStrip.vue'
import { fetchCartola } from '../../api/reembolso'
import { beneficiosCartola } from '../../mocks/cartola'
import StatusBadge from '../../components/StatusBadge.vue'
import { clp, fechaCorta } from '../../utils/formato'

const cargando = ref(true)
const error = ref('')
const anual = ref(150_000)
const utilizado = ref(0)
const disponible = ref(150_000)
const reservado = ref(0)
const movimientos = ref<
  {
    movimiento_id?: string
    fecha: string
    tipo: string
    medio: string
    referencia?: string
    monto: number
    saldo: number | null
    saldo_historico_etiqueta?: string | null
    recepcion?: string
  }[]
>([])

onMounted(async () => {
  try {
    const data = await fetchCartola()
    anual.value = data.anual
    utilizado.value = data.utilizado
    disponible.value = data.disponible
    reservado.value = data.reservado ?? 0
    movimientos.value = data.movimientos
  } catch {
    error.value = 'No fue posible cargar la cartola.'
  } finally {
    cargando.value = false
  }
})

function etiquetaMedio(medio: string, referencia?: string) {
  if (referencia && referencia.length > 0) return `${medio} · ${referencia}`
  return medio
}
</script>

<template>
  <PageHeader descripcion="Cupo anual de salud y beneficios sociales del socio." />

  <p v-if="cargando" class="muted">Cargando cartola…</p>
  <p v-else-if="error" class="form-error">{{ error }}</p>

  <template v-else>
    <StatStrip
      :items="[
        { label: 'Cupo anual salud', value: clp(anual) },
        { label: 'Reservado', value: clp(reservado) },
        { label: 'Consumo neto', value: clp(utilizado) },
        { label: 'Disponible', value: clp(disponible) },
      ]"
    />

    <div class="section-head"><h2>Movimientos salud</h2></div>
    <p v-if="movimientos.length === 0" class="muted">Aún no hay movimientos registrados en el año en curso.</p>

    <template v-else>
      <div class="table-wrap table-wrap--hero solo-tabla">
        <table class="data">
          <thead>
            <tr>
              <th>Fecha</th>
              <th>Concepto</th>
              <th>Medio / referencia</th>
              <th>Monto</th>
              <th>Saldo tras pago</th>
              <th>Recepción</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(movimiento, idx) in movimientos" :key="`${movimiento.fecha}-${idx}`">
              <td>{{ fechaCorta(movimiento.fecha) }}</td>
              <td>{{ movimiento.tipo }}</td>
              <td>{{ etiquetaMedio(movimiento.medio, movimiento.referencia) }}</td>
              <td>{{ clp(movimiento.monto) }}</td>
              <td>
                {{
                  movimiento.saldo_historico_etiqueta ??
                    (movimiento.saldo !== null ? clp(movimiento.saldo) : 'Saldo histórico no disponible')
                }}
              </td>
              <td>{{ movimiento.recepcion ?? '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="solo-tarjetas">
        <article v-for="(movimiento, idx) in movimientos" :key="`card-${idx}`" class="record">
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
              <dd>{{ etiquetaMedio(movimiento.medio, movimiento.referencia) }}</dd>
            </div>
            <div>
              <dt>Saldo tras pago</dt>
              <dd>
                {{
                  movimiento.saldo_historico_etiqueta ??
                    (movimiento.saldo !== null ? clp(movimiento.saldo) : 'Saldo histórico no disponible')
                }}
              </dd>
            </div>
            <div>
              <dt>Recepción</dt>
              <dd>{{ movimiento.recepcion ?? '—' }}</dd>
            </div>
          </dl>
        </article>
      </div>
    </template>

    <div class="section-head"><h2>Beneficios sociales</h2></div>
    <p class="muted note-proto">Los beneficios sociales de esta sección permanecen en diseño (fuera del núcleo EA2).</p>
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
</template>

<style scoped>
.note-proto {
  font-size: 12px;
  margin-bottom: 0.75rem;
}
</style>