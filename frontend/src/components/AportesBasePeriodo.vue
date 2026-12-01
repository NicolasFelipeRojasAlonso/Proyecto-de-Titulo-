<script setup lang="ts">
import { computed, ref } from 'vue'
import { ApiError } from '../api/client'
import {
  FUENTE_BASE_SYNTH,
  claveIdempotenciaBase,
  fetchPeriodoAporte,
  registrarBasePeriodo,
  reiniciarClaveIdempotenciaBase,
  type BaseVigentePeriodo,
  type PeriodoAporteEstado,
} from '../api/aportes'

const props = defineProps<{
  mes: string
  estado: PeriodoAporteEstado
}>()

const emit = defineEmits<{
  actualizado: [estado: PeriodoAporteEstado]
  error: [mensaje: string]
  exito: [mensaje: string]
  vistaInvalidada: []
}>()

const procesando = ref(false)
const documentoId = ref(9100)
const mostrarFormulario = ref(false)

const base = computed(() => props.estado.base_vigente as BaseVigentePeriodo | null | undefined)
const puedeRegistrar = computed(() => props.estado.acciones?.registrar_base === true)
const respaldos = computed(() => props.estado.respaldos_base ?? [])
const versionEsperada = computed(() => props.estado.periodo_version_vigente)

const etiquetaEstadoBase = computed(() => {
  if (!base.value) return 'Sin base acreditada'
  return base.value.estado.replace(/_/g, ' ')
})

const accionEtiqueta = computed(() => (base.value ? 'Actualizar base' : 'Acreditar base'))

function traducirError(err: unknown): string {
  if (err instanceof ApiError) {
    if (err.status === 409) {
      return `${err.message} Recargue el período y revise la versión antes de reenviar.`
    }
    return err.message
  }
  return 'Ocurrió un error inesperado.'
}

async function recargarPeriodo(): Promise<PeriodoAporteEstado> {
  const data = await fetchPeriodoAporte(props.mes)
  emit('actualizado', data)
  return data
}

function abrirFormulario() {
  if (!puedeRegistrar.value) return
  mostrarFormulario.value = true
  if (respaldos.value.length > 0 && !respaldos.value.some((r) => r.documento_id === documentoId.value)) {
    documentoId.value = respaldos.value[0]!.documento_id
  }
}

async function ejecutarRegistro() {
  if (!puedeRegistrar.value) return
  procesando.value = true
  const clave = claveIdempotenciaBase(props.mes, documentoId.value)
  try {
    try {
      await registrarBasePeriodo(
        props.mes,
        {
          version_esperada: versionEsperada.value,
          fuente_ref: FUENTE_BASE_SYNTH,
          documento_id: documentoId.value,
        },
        clave,
      )
    } catch (err) {
      if (err instanceof ApiError && err.status === 409) {
        await recargarPeriodo()
      }
      throw err
    }
    reiniciarClaveIdempotenciaBase(props.mes, documentoId.value)
    mostrarFormulario.value = false
    emit('vistaInvalidada')
    await recargarPeriodo()
    emit('exito', base.value ? 'Base actualizada.' : 'Base acreditada.')
  } catch (err) {
    emit('error', traducirError(err))
  } finally {
    procesando.value = false
  }
}
</script>

<template>
  <section
    v-if="puedeRegistrar || base"
    class="panel"
    style="margin-top: 0.75rem"
    data-testid="aportes-base-panel"
  >
    <div class="panel__body stack">
      <h4 class="panel__title">Base de aportes (CU-04)</h4>
      <p class="muted" data-testid="aportes-base-estado">
        <template v-if="base">
          Versión base v{{ base.base_version }} ·
          <strong>{{ etiquetaEstadoBase }}</strong>
          <span v-if="base.fuente_ref"> · Fuente {{ base.fuente_ref }}</span>
          <span v-if="base.documento_id"> · Respaldo #{{ base.documento_id }}</span>
        </template>
        <template v-else>Sin base acreditada para este período.</template>
      </p>
      <p v-if="base?.conteos" class="note" data-testid="aportes-base-conteos">
        Socios en base: {{ base.conteos.obligados }} obligados · {{ base.conteos.exentos }} exentos ·
        {{ base.conteos.pendientes }} pendientes
      </p>
      <p v-if="base?.registrado_at" class="muted">Registrada {{ new Date(base.registrado_at).toLocaleString('es-CL') }}</p>
      <p class="note">
        En local/testing la fuente sintética {{ FUENTE_BASE_SYNTH }} resuelve el respaldo y calcula el 4 % en
        servidor. Los respaldos demo están etiquetados como sintéticos; la homologación RR.HH. real queda pendiente.
      </p>
      <button
        v-if="puedeRegistrar && !mostrarFormulario"
        type="button"
        class="btn btn-primary"
        data-testid="aportes-base-abrir-formulario"
        @click="abrirFormulario"
      >
        {{ accionEtiqueta }}
      </button>
      <div v-if="mostrarFormulario && puedeRegistrar" class="stack" data-testid="aportes-base-formulario">
        <label class="field">
          <span>Fuente</span>
          <input type="text" readonly :value="FUENTE_BASE_SYNTH" data-testid="aportes-base-fuente" />
        </label>
        <label class="field">
          <span>Respaldo documental (demo)</span>
          <select v-model.number="documentoId" data-testid="aportes-base-documento">
            <option v-for="r in respaldos" :key="r.documento_id" :value="r.documento_id">
              {{ r.etiqueta }}
            </option>
          </select>
        </label>
        <p class="muted">Versión período a confirmar: v{{ versionEsperada }}</p>
        <div class="actions">
          <button
            type="button"
            class="btn btn-primary"
            data-testid="aportes-base-registrar"
            :disabled="procesando"
            @click="ejecutarRegistro"
          >
            {{ procesando ? 'Procesando…' : accionEtiqueta }}
          </button>
          <button type="button" class="btn btn-secondary" :disabled="procesando" @click="mostrarFormulario = false">
            Cancelar
          </button>
        </div>
      </div>
    </div>
  </section>
</template>