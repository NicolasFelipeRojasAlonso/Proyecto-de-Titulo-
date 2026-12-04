<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import {
  listarEntregasPendientes,
  listarMovimientosFinanzas,
  listarOrdenesPago,
  recibirEntregaBeneficio,
  visarOrdenPago,
  type EntregaPendiente,
  type FinanzasMovimientoSaludFila,
  type OrdenPagoItem,
} from '../../api/finanzasDirectorio'
import { clp } from '../../utils/formato'
import type { Tono } from '../../types'

const entregas = ref<EntregaPendiente[]>([])
const ordenes = ref<OrdenPagoItem[]>([])
const movimientosSalud = ref<FinanzasMovimientoSaludFila[]>([])
const cargando = ref(true)
const error = ref('')
const mensaje = ref('')

function tonoEstado(estado: string): Tono {
  if (estado === 'PAGADO_ACREDITADO') return 'naturaleza'
  if (estado === 'LISTA_PAGO') return 'energia'
  if (estado === 'PENDIENTE_VISACION') return 'tradicion'
  return 'neutral'
}

async function cargar() {
  cargando.value = true
  error.value = ''
  const resultados = await Promise.allSettled([
    listarEntregasPendientes(),
    listarOrdenesPago(),
    listarMovimientosFinanzas(),
  ])
  if (resultados[0].status === 'fulfilled') entregas.value = resultados[0].value.data
  if (resultados[1].status === 'fulfilled') ordenes.value = resultados[1].value.data
  if (resultados[2].status === 'fulfilled') movimientosSalud.value = resultados[2].value.data
  const todoFallo = resultados.every((r) => r.status === 'rejected')
  if (todoFallo) error.value = 'No fue posible cargar finanzas.'
  cargando.value = false
}

async function recibir(entregaId: number) {
  mensaje.value = ''
  try {
    await recibirEntregaBeneficio(entregaId, `ui-rec-${entregaId}`)
    mensaje.value = 'Entrega recibida; orden creada.'
    await cargar()
  } catch {
    mensaje.value = 'No se pudo recibir la entrega.'
  }
}

async function visar(orden: OrdenPagoItem) {
  mensaje.value = ''
  try {
    await visarOrdenPago(orden.orden_id, orden.revision, `ui-vis-${orden.orden_id}`)
    mensaje.value = `Orden ${orden.folio_origen} visada (LISTA_PAGO).`
    await cargar()
  } catch {
    mensaje.value = 'No se pudo visar la orden.'
  }
}

onMounted(() => void cargar())
</script>

<template>
  <PageHeader descripcion="Órdenes de pago y movimientos de reembolsos de salud." />

  <p v-if="cargando" class="loading-state muted" role="status">Cargando…</p>
  <p v-else-if="error" class="form-error" role="alert">{{ error }}</p>
  <p v-if="mensaje" class="muted">{{ mensaje }}</p>

  <template v-if="!cargando">
    <div class="section-head"><h2>Reembolsos salud (egresos)</h2></div>
    <section class="panel panel__body">
      <p v-if="movimientosSalud.length === 0" class="muted">Sin egresos de salud registrados.</p>
      <TableScroll acciones-fijas v-else>
        <table class="data" data-testid="finanzas-movimientos-salud">
        <thead>
          <tr>
            <th>Folio</th>
            <th>Socio</th>
            <th>Fecha</th>
            <th>Monto</th>
            <th>Estado</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="m in movimientosSalud" :key="m.movimiento_id">
            <td>{{ m.solicitud_folio ?? '—' }}</td>
            <td>{{ m.socio_nombre ?? '—' }}</td>
            <td>{{ m.fecha_efectiva }}</td>
            <td>{{ clp(m.importe_clp) }}</td>
            <td>{{ m.estado_rectificacion }}</td>
            <td>
              <RouterLink
                class="btn btn-sm btn-secondary"
                :to="`/directorio/finanzas/movimientos/${m.movimiento_id}`"
                data-testid="finanzas-movimiento-link"
              >
                Detalle
              </RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
      </TableScroll>
    </section>

    <div class="section-head"><h2>Entregas pendientes (M05)</h2></div>
    <section class="panel panel__body">
      <p v-if="entregas.length === 0" class="muted">Sin entregas pendientes de recepción.</p>
      <TableScroll acciones-fijas v-else>
        <table class="data" data-testid="finanzas-entregas">
        <thead>
          <tr>
            <th>Folio</th>
            <th>Importe</th>
            <th>Estado</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="e in entregas" :key="e.entrega_id">
            <td>{{ e.origen_folio ?? '—' }}</td>
            <td>{{ clp(e.importe_clp) }}</td>
            <td>{{ e.estado }}</td>
            <td>
              <button type="button" class="btn btn-sm" data-testid="recibir-entrega" @click="recibir(e.entrega_id)">
                Recibir
              </button>
            </td>
          </tr>
        </tbody>
      </table>
      </TableScroll>
    </section>

    <div class="section-head"><h2>Órdenes de pago</h2></div>
    <section class="panel panel__body">
      <TableScroll acciones-fijas>
        <table class="data" data-testid="finanzas-ordenes">
        <thead>
          <tr>
            <th>Folio</th>
            <th>Socio</th>
            <th>Concepto</th>
            <th>Monto</th>
            <th>Estado</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="o in ordenes" :key="o.orden_id">
            <td>{{ o.folio_origen }}</td>
            <td>{{ o.socio?.nombre ?? '—' }}</td>
            <td>{{ o.concepto }}</td>
            <td>{{ clp(o.importe_clp) }}</td>
            <td>
              <StatusBadge :texto="o.estado" :tono="tonoEstado(o.estado)" />
            </td>
            <td>
              <button
                v-if="o.estado === 'PENDIENTE_VISACION'"
                type="button"
                class="btn btn-sm btn-secondary"
                data-testid="visar-orden"
                @click="visar(o)"
              >
                Visar
              </button>
            </td>
          </tr>
        </tbody>
      </table>
      </TableScroll>
    </section>
  </template>
</template>