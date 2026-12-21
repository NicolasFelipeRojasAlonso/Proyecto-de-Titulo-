<script setup lang="ts">
import TableScroll from './TableScroll.vue'
import { computed, ref, watch } from 'vue'
import { ApiError } from '../api/client'
import type { OrdenPagoItem } from '../api/finanzasDirectorio'
import { clp } from '../utils/formato'
import { CUENTA_OPERATIVA_ID } from '../utils/finanzasEtiquetas'
import {
  cargarComprobantePago,
  ejecutarRegistroOrden,
  type ResultadoLineaRegistro,
} from '../utils/finanzasRegistroPago'

export interface LoteNominaBonos {
  liquidacion_id: number
  ordenes: OrdenPagoItem[]
}

interface FilaLote {
  orden: OrdenPagoItem
  seleccionada: boolean
  referencia: string
  fecha: string
  comprobanteId: number
  comprobanteNombre: string
  cargandoComprobante: boolean
  errorComprobante: string
}

const props = defineProps<{
  lote: LoteNominaBonos | null
}>()

const emit = defineEmits<{
  cerrar: []
  finalizado: [resultados: ResultadoLineaRegistro[]]
}>()

const filas = ref<FilaLote[]>([])
const procesando = ref(false)
const referenciaMasiva = ref('')
const fechaMasiva = ref('2026-08-20')
const resultados = ref<ResultadoLineaRegistro[]>([])
const fase = ref<'edicion' | 'resumen'>('edicion')

const abierto = computed(() => props.lote !== null)

const ordenesListas = computed(() => filas.value.filter((f) => f.seleccionada))

const totalSeleccionado = computed(() =>
  ordenesListas.value.reduce((sum, f) => sum + f.orden.importe_clp, 0),
)

const resumenPorTipo = computed(() => {
  const map = { registrada: 0, repetida: 0, fallida: 0, pendiente: 0 }
  for (const r of resultados.value) map[r.resultado] += 1
  return map
})

watch(
  () => props.lote?.liquidacion_id,
  () => {
    resultados.value = []
    fase.value = 'edicion'
    referenciaMasiva.value = ''
    fechaMasiva.value = '2026-08-20'
    filas.value =
      props.lote?.ordenes.map((orden) => ({
        orden,
        seleccionada: true,
        referencia: '',
        fecha: '2026-08-20',
        comprobanteId: 0,
        comprobanteNombre: '',
        cargandoComprobante: false,
        errorComprobante: '',
      })) ?? []
  },
  { immediate: true },
)

function aplicarReferenciaMasiva() {
  const base = referenciaMasiva.value.trim()
  if (base.length < 3) return
  for (const f of filas.value) {
    if (!f.seleccionada || f.orden.estado !== 'LISTA_PAGO') continue
    f.referencia = `${base}-${f.orden.orden_id}`
  }
}

async function adjuntarFila(fila: FilaLote, event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  fila.errorComprobante = ''
  fila.comprobanteId = 0
  fila.comprobanteNombre = ''
  if (!file) return
  fila.cargandoComprobante = true
  try {
    const subido = await cargarComprobantePago(fila.fecha, file)
    fila.comprobanteId = subido.documento_id
    fila.comprobanteNombre = subido.nombre
  } catch (err) {
    fila.errorComprobante =
      err instanceof ApiError ? err.message : err instanceof Error ? err.message : 'No se pudo cargar el comprobante.'
  } finally {
    fila.cargandoComprobante = false
    input.value = ''
  }
}

function ordenDesdeResultado(ordenId: number): OrdenPagoItem | undefined {
  const hit = resultados.value.find((r) => r.orden_id === ordenId)
  if (!hit || hit.resultado === 'fallida' || hit.resultado === 'pendiente') return undefined
  return hit.orden
}

async function procesarLote(soloReintentos = false) {
  procesando.value = true
  const nuevos: ResultadoLineaRegistro[] = soloReintentos ? [...resultados.value] : []
  const idsReintento = soloReintentos
    ? new Set(
        resultados.value
          .filter((r) => r.resultado === 'pendiente' || r.resultado === 'fallida')
          .map((r) => r.orden_id),
      )
    : null

  const cola = filas.value.filter((f) => {
    if (!f.seleccionada) return false
    if (soloReintentos && idsReintento) return idsReintento.has(f.orden.orden_id)
    return true
  })

  for (const fila of cola) {
    const ordenVigente =
      ordenDesdeResultado(fila.orden.orden_id) ??
      props.lote?.ordenes.find((o) => o.orden_id === fila.orden.orden_id) ??
      fila.orden

    const resultado = await ejecutarRegistroOrden(ordenVigente, {
      revision_esperada: ordenVigente.revision,
      cuenta_id: CUENTA_OPERATIVA_ID,
      referencia_pago: fila.referencia.trim(),
      fecha_pago_efectiva: fila.fecha,
      comprobante_documento_id: fila.comprobanteId,
    })

    if ('orden' in resultado) {
      fila.orden = resultado.orden
    }
    if (soloReintentos) {
      const idx = nuevos.findIndex((r) => r.orden_id === resultado.orden_id)
      if (idx >= 0) nuevos[idx] = resultado
      else nuevos.push(resultado)
    } else {
      nuevos.push(resultado)
    }
  }

  resultados.value = nuevos
  fase.value = 'resumen'
  procesando.value = false
  emit('finalizado', nuevos)
}

const hayPendientesReintento = computed(() =>
  resultados.value.some((r) => r.resultado === 'pendiente' || r.resultado === 'fallida'),
)
</script>

<template>
  <div
    v-if="abierto && lote"
    class="modal-root modal-root--wide"
    data-testid="finanzas-modal-registrar-lote"
    @keydown.esc="emit('cerrar')"
  >
    <div v-focus-dialog class="modal modal--wide" role="dialog" aria-modal="true" aria-labelledby="titulo-lote-pago">
      <h2 id="titulo-lote-pago">Registrar pagos del lote #{{ lote.liquidacion_id }}</h2>
      <p class="muted">Nómina de bonos — cada socio requiere referencia y comprobante propios.</p>

      <template v-if="fase === 'edicion'">
        <div class="panel panel__body stack">
          <label class="field">
            <span>Referencia compartida (opcional, municipal)</span>
            <input
              v-model="referenciaMasiva"
              type="text"
              placeholder="Prefijo para numerar por orden"
              data-testid="finanzas-lote-ref-masiva"
            />
          </label>
          <button type="button" class="btn btn-sm btn-secondary" @click="aplicarReferenciaMasiva">
            Aplicar prefijo a filas seleccionadas
          </button>
          <label class="field">
            <span>Fecha de pago (predeterminada)</span>
            <input v-model="fechaMasiva" type="date" />
          </label>
        </div>

        <TableScroll>
          <table class="data" data-testid="finanzas-lote-tabla">
            <thead>
              <tr>
                <th></th>
                <th>Socio</th>
                <th>Monto</th>
                <th>Estado</th>
                <th>Referencia</th>
                <th>Respaldo</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="fila in filas" :key="fila.orden.orden_id">
                <td>
                  <input
                    v-model="fila.seleccionada"
                    type="checkbox"
                    :data-testid="`finanzas-lote-sel-${fila.orden.orden_id}`"
                  />
                </td>
                <td>{{ fila.orden.socio?.nombre ?? '—' }}</td>
                <td>{{ clp(fila.orden.importe_clp) }}</td>
                <td>{{ fila.orden.estado === 'LISTA_PAGO' ? 'Lista para pago' : 'Pagado y acreditado' }}</td>
                <td>
                  <input
                    v-model="fila.referencia"
                    type="text"
                    class="input-sm"
                    :data-testid="`finanzas-lote-ref-${fila.orden.orden_id}`"
                    :disabled="!fila.seleccionada"
                  />
                </td>
                <td>
                  <input
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png"
                    :data-testid="`finanzas-lote-comp-${fila.orden.orden_id}`"
                    :disabled="!fila.seleccionada"
                    @change="(ev) => adjuntarFila(fila, ev)"
                  />
                  <p v-if="fila.cargandoComprobante" class="muted">Cargando…</p>
                  <p v-else-if="fila.comprobanteNombre" class="muted">{{ fila.comprobanteNombre }}</p>
                  <p v-if="fila.errorComprobante" class="form-error">{{ fila.errorComprobante }}</p>
                </td>
              </tr>
            </tbody>
          </table>
        </TableScroll>

        <p class="note" data-testid="finanzas-lote-total">
          Total a registrar: <strong>{{ clp(totalSeleccionado) }}</strong> ({{ ordenesListas.length }} órdenes)
        </p>

        <div class="actions">
          <button type="button" class="btn btn-secondary" :disabled="procesando" @click="emit('cerrar')">Cancelar</button>
          <button
            type="button"
            class="btn btn-primary"
            :disabled="procesando || ordenesListas.length === 0"
            data-testid="finanzas-lote-confirmar"
            @click="procesarLote(false)"
          >
            {{ procesando ? 'Procesando…' : 'Confirmar registro del lote' }}
          </button>
        </div>
      </template>

      <template v-else>
        <div class="panel panel__body" data-testid="finanzas-lote-resumen">
          <p>
            Registradas: <strong>{{ resumenPorTipo.registrada }}</strong> · Ya registradas:
            <strong>{{ resumenPorTipo.repetida }}</strong> · Pendientes:
            <strong>{{ resumenPorTipo.pendiente }}</strong> · Fallidas: <strong>{{ resumenPorTipo.fallida }}</strong>
          </p>
          <ul class="stack">
            <li v-for="r in resultados" :key="r.orden_id">
              Orden #{{ r.orden_id }} —
              <template v-if="r.resultado === 'registrada'">Registrada</template>
              <template v-else-if="r.resultado === 'repetida'">Ya registrada ({{ r.mensaje }})</template>
              <template v-else-if="r.resultado === 'pendiente'">Pendiente: {{ r.mensaje }}</template>
              <template v-else>Fallida: {{ r.mensaje }}</template>
            </li>
          </ul>
        </div>
        <div class="actions">
          <button type="button" class="btn btn-secondary" @click="emit('cerrar')">Cerrar</button>
          <button
            v-if="hayPendientesReintento"
            type="button"
            class="btn btn-secondary"
            data-testid="finanzas-lote-corregir"
            @click="fase = 'edicion'"
          >
            Corregir y reintentar
          </button>
        </div>
      </template>
    </div>
  </div>
</template>