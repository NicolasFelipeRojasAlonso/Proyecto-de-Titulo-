<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { ApiError } from '../../api/client'
import {
  ANIO_DEMO_M08,
  EVIDENCIA_PADRON_M08,
  FUENTE_DEMOSTRACION_M08,
  confirmarPadronAporte,
  fetchPadronAporte,
  generarPadronAporte,
  simularAporteMunicipal,
  type PadronAporte,
  type SimulacionAporte,
} from '../../api/aporteMunicipal'
import PageHeader from '../../components/PageHeader.vue'
import StatStrip from '../../components/StatStrip.vue'
import { clp } from '../../utils/formato'

const anio = ref(ANIO_DEMO_M08)
const padron = ref<PadronAporte | null>(null)
const simulacion = ref<SimulacionAporte | null>(null)
const mesUtm = ref('2027-08')
const valorUtm = ref('70000')
const cargando = ref(false)
const mensajeError = ref('')
const mensajeExito = ref('')
const modoSintetico = import.meta.env.DEV

const statsPadron = computed(() => {
  if (!padron.value) return []
  return [
    { label: 'Corte', value: padron.value.fecha_corte },
    { label: 'Socios', value: String(padron.value.cantidad_socios) },
    { label: 'Estado', value: padron.value.estado },
    { label: 'Fuente', value: padron.value.fuente_ref ?? '—' },
  ]
})

function traducir(err: unknown): string {
  if (err instanceof ApiError) {
    if (err.status === 409) return err.message
    return err.message
  }
  return 'Error inesperado.'
}

async function refrescar() {
  cargando.value = true
  mensajeError.value = ''
  try {
    const res = await fetchPadronAporte(anio.value)
    padron.value = res.data
  } catch (err) {
    mensajeError.value = traducir(err)
  } finally {
    cargando.value = false
  }
}

async function generar() {
  mensajeError.value = ''
  mensajeExito.value = ''
  cargando.value = true
  try {
    const res = await generarPadronAporte(anio.value)
    padron.value = res.data
    simulacion.value = null
    mensajeExito.value = `Borrador generado (v${res.data.version}).`
  } catch (err) {
    mensajeError.value = traducir(err)
  } finally {
    cargando.value = false
  }
}

async function congelar() {
  if (!padron.value) return
  mensajeError.value = ''
  mensajeExito.value = ''
  cargando.value = true
  try {
    const fuente = padron.value.requiere_fuente_demostracion ? FUENTE_DEMOSTRACION_M08 : undefined
    const res = await confirmarPadronAporte(
      padron.value.id,
      EVIDENCIA_PADRON_M08,
      `m08-ui-padron-${padron.value.id}`,
      fuente,
    )
    padron.value = res.data
    mensajeExito.value = 'Padrón congelado.'
  } catch (err) {
    mensajeError.value = traducir(err)
  } finally {
    cargando.value = false
  }
}

async function simular() {
  if (!padron.value || padron.value.estado !== 'CONGELADO') {
    mensajeError.value = 'Congele el padrón antes de simular.'
    return
  }
  mensajeError.value = ''
  mensajeExito.value = ''
  cargando.value = true
  try {
    const res = await simularAporteMunicipal(padron.value.id, mesUtm.value, valorUtm.value)
    simulacion.value = res.data
    mensajeExito.value = res.data.etiqueta_sintetica
  } catch (err) {
    mensajeError.value = traducir(err)
    simulacion.value = null
  } finally {
    cargando.value = false
  }
}

onMounted(() => void refrescar())
</script>

<template>
  <PageHeader
    descripcion="Subvención municipal: padrón histórico al corte, congelación y simulación HU-08 (sin movimiento de caja)."
  />

  <p v-if="modoSintetico" class="note" data-testid="m08-sintetico-aviso">
    UTM y padrón <strong>sintéticos</strong> (local/testing). Siguiente etapa: confirmación del cálculo y recepción en
    M09.
  </p>

  <section class="panel" data-testid="m08-aporte-panel">
    <div class="panel__body stack">
      <label class="field">
        <span>Año presupuestario</span>
        <input v-model.number="anio" type="number" data-testid="m08-anio" min="2020" max="2100" />
      </label>
      <p class="muted">
        Corte automático: 31/12 del año anterior (ej. {{ anio - 1 }}-12-31 para ejercicio {{ anio }}).
      </p>
      <div class="actions">
        <button
          type="button"
          class="btn btn-secondary"
          data-testid="m08-refrescar"
          :disabled="cargando"
          @click="refrescar"
        >
          Refrescar
        </button>
        <button
          type="button"
          class="btn btn-primary"
          data-testid="m08-generar-padron"
          :disabled="cargando"
          @click="generar"
        >
          {{ cargando ? 'Procesando…' : 'Generar padrón' }}
        </button>
        <button
          type="button"
          class="btn btn-primary"
          data-testid="m08-congelar-padron"
          :disabled="!padron || padron.estado === 'CONGELADO'"
          @click="congelar"
        >
          Congelar padrón
        </button>
      </div>
      <p v-if="padron?.requiere_fuente_demostracion" class="note" data-testid="m08-requiere-fuente">
        Evidencia M02 incompleta: la confirmación usará la fuente certificada de demostración (#{{ FUENTE_DEMOSTRACION_M08 }}).
      </p>
      <p v-if="mensajeError" class="form-error" role="alert" data-testid="m08-error">{{ mensajeError }}</p>
      <p v-if="mensajeExito" class="note" role="status" data-testid="m08-exito">{{ mensajeExito }}</p>
    </div>
  </section>

  <template v-if="padron">
    <StatStrip :items="statsPadron" />
    <p class="muted" data-testid="m08-formula">{{ padron.formula_referencia }}</p>
    <div v-if="padron.miembros?.length" class="table-wrap table-wrap--hero" data-testid="m08-miembros">
      <table class="data">
        <thead>
          <tr>
            <th>ID</th>
            <th>Identificación histórica</th>
            <th>Ingreso</th>
            <th>Cese ref.</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="m in padron.miembros.slice(0, 8)" :key="m.socio_id">
            <td>{{ m.socio_id }}</td>
            <td>{{ m.identificacion_historica }}</td>
            <td>{{ m.fecha_ingreso_ref }}</td>
            <td>{{ m.fecha_cese_ref ?? '—' }}</td>
          </tr>
        </tbody>
      </table>
      <p v-if="(padron.miembros?.length ?? 0) > 8" class="muted">
        … y {{ padron.miembros!.length - 8 }} socios más.
      </p>
    </div>
  </template>

  <section class="panel" style="margin-top: 0.75rem" data-testid="m08-simular-panel">
    <div class="panel__body stack">
      <h3 class="panel__title">Simular aporte municipal</h3>
      <label class="field">
        <span>Mes referencia UTM (AAAA-MM)</span>
        <input v-model="mesUtm" type="month" data-testid="m08-mes-utm" />
      </label>
      <label class="field">
        <span>Valor UTM (CLP, sintético)</span>
        <input v-model="valorUtm" type="text" data-testid="m08-valor-utm" inputmode="numeric" />
      </label>
      <button
        type="button"
        class="btn btn-primary"
        data-testid="m08-simular"
        :disabled="cargando || padron?.estado !== 'CONGELADO'"
        @click="simular"
      >
        Simular cálculo
      </button>
      <template v-if="simulacion">
        <p class="note" data-testid="m08-simulacion-resumen">
          {{ simulacion.cantidad_socios }} × {{ simulacion.factor_utm }} UTM ×
          {{ clp(Number(simulacion.valor_utm)) }} = {{ clp(Number(simulacion.monto_calculado)) }}
          ({{ simulacion.total_utm }} UTM)
        </p>
        <p class="muted" data-testid="m08-monto-total">
          Total simulado: <strong>{{ clp(Number(simulacion.monto_calculado)) }}</strong>
        </p>
      </template>
    </div>
  </section>
</template>