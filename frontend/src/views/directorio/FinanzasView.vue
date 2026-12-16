<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import FinanzasRegistrarLoteModal, { type LoteNominaBonos } from '../../components/FinanzasRegistrarLoteModal.vue'
import FinanzasRegistrarPagoModal from '../../components/FinanzasRegistrarPagoModal.vue'
import { computed, onMounted, ref } from 'vue'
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
import { useCapacidadesM11 } from '../../composables/useCapacidadesM11'
import { clp } from '../../utils/formato'
import { etiquetaEntregaBeneficio, etiquetaEstadoOrden } from '../../utils/finanzasEtiquetas'
import type { Tono } from '../../types'
import type { ResultadoLineaRegistro } from '../../utils/finanzasRegistroPago'

const { codigos } = useCapacidadesM11()
const puedeRegistrarPago = computed(() => codigos.value.has('finanzas.pago.registrar'))

const entregas = ref<EntregaPendiente[]>([])
const ordenes = ref<OrdenPagoItem[]>([])
const movimientosSalud = ref<FinanzasMovimientoSaludFila[]>([])
const cargando = ref(true)
const error = ref('')
const mensaje = ref('')
const ordenRegistrar = ref<OrdenPagoItem | null>(null)
const loteRegistrar = ref<LoteNominaBonos | null>(null)

const lotesBonos = computed((): LoteNominaBonos[] => {
  const map = new Map<number, OrdenPagoItem[]>()
  for (const o of ordenes.value) {
    const lid = o.liquidacion_id
    if (lid == null) continue
    const lista = map.get(lid) ?? []
    lista.push(o)
    map.set(lid, lista)
  }
  return [...map.entries()].map(([liquidacion_id, ordenesLote]) => ({ liquidacion_id, ordenes: ordenesLote }))
})

const lotesConPagoPendiente = computed(() =>
  lotesBonos.value.filter((l) => l.ordenes.some((o) => o.estado === 'LISTA_PAGO')),
)

function tonoEstado(estado: string): Tono {
  if (estado === 'PAGADO_ACREDITADO') return 'naturaleza'
  if (estado === 'LISTA_PAGO') return 'energia'
  if (estado === 'PENDIENTE_VISACION') return 'tradicion'
  return 'neutral'
}

function actualizarOrdenLocal(actualizada: OrdenPagoItem) {
  const idx = ordenes.value.findIndex((o) => o.orden_id === actualizada.orden_id)
  if (idx >= 0) ordenes.value[idx] = actualizada
}

async function cargar() {
  cargando.value = true
  error.value = ''
  const resultados = await Promise.allSettled([
    listarEntregasPendientes(),
    listarOrdenesPago(1, 100),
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
    mensaje.value = 'Entrega recibida; se creó la orden de pago.'
    await cargar()
  } catch {
    mensaje.value = 'No se pudo recibir la entrega.'
  }
}

async function visar(orden: OrdenPagoItem) {
  mensaje.value = ''
  try {
    const res = await visarOrdenPago(orden.orden_id, orden.revision, `ui-vis-${orden.orden_id}`)
    mensaje.value = `Orden ${orden.folio_origen} visada — ${etiquetaEstadoOrden(res.data.estado)}.`
    actualizarOrdenLocal(res.data)
  } catch {
    mensaje.value = 'No se pudo visar la orden.'
  }
}

function abrirRegistrar(orden: OrdenPagoItem) {
  if (!puedeRegistrarPago.value || orden.estado !== 'LISTA_PAGO') return
  ordenRegistrar.value = orden
}

function onRegistroIndividual(resultado: ResultadoLineaRegistro) {
  if ('orden' in resultado) {
    actualizarOrdenLocal(resultado.orden)
    mensaje.value =
      resultado.resultado === 'repetida'
        ? resultado.mensaje
        : `Pago registrado para ${resultado.orden.socio?.nombre ?? 'socio'} (${clp(resultado.orden.importe_clp)}).`
  }
}

function abrirLote(lote: LoteNominaBonos) {
  if (!puedeRegistrarPago.value) return
  loteRegistrar.value = {
    liquidacion_id: lote.liquidacion_id,
    ordenes: lote.ordenes.map((o) => ordenes.value.find((x) => x.orden_id === o.orden_id) ?? o),
  }
}

function onLoteFinalizado(resultados: ResultadoLineaRegistro[]) {
  for (const r of resultados) {
    if ('orden' in r) actualizarOrdenLocal(r.orden)
  }
  const reg = resultados.filter((r) => r.resultado === 'registrada').length
  const rep = resultados.filter((r) => r.resultado === 'repetida').length
  mensaje.value = `Lote procesado: ${reg} registradas, ${rep} ya registradas.`
}

onMounted(() => void cargar())
</script>

<template>
  <PageHeader descripcion="Órdenes de pago de beneficios y movimientos de reembolsos de salud." />

  <p v-if="cargando" class="loading-state muted" role="status">Cargando…</p>
  <p v-else-if="error" class="form-error" role="alert">{{ error }}</p>
  <p v-if="mensaje" class="muted" data-testid="finanzas-mensaje">{{ mensaje }}</p>

  <template v-if="!cargando">
    <div class="section-head"><h2>Reembolsos de salud</h2></div>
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
              <td>{{ m.estado_rectificacion === 'VIGENTE' ? 'Vigente' : m.estado_rectificacion }}</td>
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

    <div class="section-head"><h2>Entregas de beneficios por recepcionar</h2></div>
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
              <td>{{ etiquetaEntregaBeneficio(e.estado) }}</td>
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

    <section v-if="puedeRegistrarPago && lotesConPagoPendiente.length" class="panel panel__body">
      <div class="section-head"><h2>Nóminas de bonos — pagos pendientes</h2></div>
      <ul class="stack">
        <li v-for="lote in lotesConPagoPendiente" :key="lote.liquidacion_id" class="actions">
          <span>
            Lote #{{ lote.liquidacion_id }} —
            {{ lote.ordenes.filter((o) => o.estado === 'LISTA_PAGO').length }} órdenes listas
          </span>
          <button
            type="button"
            class="btn btn-sm btn-primary"
            data-testid="finanzas-registrar-lote"
            :data-liquidacion-id="lote.liquidacion_id"
            @click="abrirLote(lote)"
          >
            Registrar pagos del lote
          </button>
        </li>
      </ul>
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
                <StatusBadge :texto="etiquetaEstadoOrden(o.estado)" :tono="tonoEstado(o.estado)" />
              </td>
              <td class="actions">
                <button
                  v-if="o.estado === 'PENDIENTE_VISACION'"
                  type="button"
                  class="btn btn-sm btn-secondary"
                  data-testid="visar-orden"
                  @click="visar(o)"
                >
                  Visar
                </button>
                <button
                  v-if="puedeRegistrarPago && o.estado === 'LISTA_PAGO'"
                  type="button"
                  class="btn btn-sm"
                  data-testid="registrar-orden-pago"
                  @click="abrirRegistrar(o)"
                >
                  Registrar pago
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </TableScroll>
    </section>
  </template>

  <FinanzasRegistrarPagoModal :orden="ordenRegistrar" @cerrar="ordenRegistrar = null" @registrado="onRegistroIndividual" />
  <FinanzasRegistrarLoteModal :lote="loteRegistrar" @cerrar="loteRegistrar = null" @finalizado="onLoteFinalizado" />
</template>