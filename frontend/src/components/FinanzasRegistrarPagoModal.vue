<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ApiError } from '../api/client'
import type { OrdenPagoItem } from '../api/finanzasDirectorio'
import { clp } from '../utils/formato'
import { CUENTA_OPERATIVA_ETIQUETA, CUENTA_OPERATIVA_ID } from '../utils/finanzasEtiquetas'
import {
  cargarComprobantePago,
  ejecutarRegistroOrden,
  type ResultadoLineaRegistro,
} from '../utils/finanzasRegistroPago'

const props = defineProps<{
  orden: OrdenPagoItem | null
}>()

const emit = defineEmits<{
  cerrar: []
  registrado: [resultado: ResultadoLineaRegistro]
}>()

const abierto = computed(() => props.orden !== null)
const fecha = ref('2026-08-20')
const referencia = ref('')
const comprobanteId = ref(0)
const comprobanteNombre = ref('')
const cargandoComprobante = ref(false)
const errorComprobante = ref('')
const procesando = ref(false)
const error = ref('')

watch(
  () => props.orden?.orden_id,
  () => {
    fecha.value = '2026-08-20'
    referencia.value = ''
    comprobanteId.value = 0
    comprobanteNombre.value = ''
    error.value = ''
    errorComprobante.value = ''
    procesando.value = false
  },
)

async function adjuntarComprobante(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  errorComprobante.value = ''
  comprobanteId.value = 0
  comprobanteNombre.value = ''
  if (!file) return
  cargandoComprobante.value = true
  try {
    const subido = await cargarComprobantePago(fecha.value, file)
    comprobanteId.value = subido.documento_id
    comprobanteNombre.value = subido.nombre
  } catch (err) {
    errorComprobante.value = err instanceof ApiError ? err.message : err instanceof Error ? err.message : 'No se pudo cargar el comprobante.'
  } finally {
    cargandoComprobante.value = false
    input.value = ''
  }
}

async function confirmar() {
  if (!props.orden) return
  error.value = ''
  procesando.value = true
  try {
    const resultado = await ejecutarRegistroOrden(props.orden, {
      revision_esperada: props.orden.revision,
      cuenta_id: CUENTA_OPERATIVA_ID,
      referencia_pago: referencia.value.trim(),
      fecha_pago_efectiva: fecha.value,
      comprobante_documento_id: comprobanteId.value,
    })
    if (resultado.resultado === 'pendiente' || resultado.resultado === 'fallida') {
      error.value = resultado.mensaje
      return
    }
    emit('registrado', resultado)
    emit('cerrar')
  } finally {
    procesando.value = false
  }
}
</script>

<template>
  <div v-if="abierto && orden" class="modal-root" data-testid="finanzas-modal-registrar-pago" @keydown.esc="emit('cerrar')">
    <div v-focus-dialog class="modal" role="dialog" aria-modal="true" aria-labelledby="titulo-registrar-pago">
      <h2 id="titulo-registrar-pago">Registrar pago ya realizado</h2>
      <p class="muted">
        Socio: <strong>{{ orden.socio?.nombre ?? '—' }}</strong> · Monto autorizado:
        <strong>{{ clp(orden.importe_clp) }}</strong> · Folio {{ orden.folio_origen }}
      </p>
      <form class="stack" @submit.prevent="confirmar">
        <label class="field">
          <span>Fecha efectiva del pago</span>
          <input v-model="fecha" type="date" required data-testid="finanzas-registrar-fecha" />
        </label>
        <label class="field">
          <span>Cuenta de origen</span>
          <input type="text" readonly :value="CUENTA_OPERATIVA_ETIQUETA" />
        </label>
        <label class="field">
          <span>Referencia bancaria / transferencia</span>
          <input
            v-model="referencia"
            type="text"
            required
            minlength="3"
            placeholder="Ej. TR-2026-08120"
            data-testid="finanzas-registrar-referencia"
          />
        </label>
        <label class="field">
          <span>Comprobante de transferencia (PDF o imagen)</span>
          <input
            type="file"
            accept=".pdf,.jpg,.jpeg,.png"
            data-testid="finanzas-registrar-comprobante"
            @change="adjuntarComprobante"
          />
        </label>
        <p v-if="cargandoComprobante" class="loading-state muted" role="status">Cargando comprobante…</p>
        <p v-else-if="comprobanteNombre" class="muted">Respaldo: {{ comprobanteNombre }} (#{{ comprobanteId }})</p>
        <p v-if="errorComprobante" class="form-error" role="alert">{{ errorComprobante }}</p>
        <p v-if="error" class="form-error" role="alert">{{ error }}</p>
        <div class="actions">
          <button type="button" class="btn btn-secondary" :disabled="procesando" @click="emit('cerrar')">Cancelar</button>
          <button type="submit" class="btn btn-primary" :disabled="procesando" data-testid="finanzas-registrar-confirmar">
            {{ procesando ? 'Registrando…' : 'Registrar pago' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>