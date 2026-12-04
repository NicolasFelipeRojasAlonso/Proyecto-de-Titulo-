<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { computed, onMounted, ref } from 'vue'
import { ApiError } from '../../api/client'
import {
  ANIO_DEMO_M08,
  EVIDENCIA_PADRON_M08,
  FUENTE_DEMOSTRACION_M08,
  CUENTA_DEMO_ID,
  DOC_TRANSFERENCIA_1,
  DOC_TRANSFERENCIA_2,
  confirmarAporteMunicipal,
  confirmarPadronAporte,
  fetchAporteMunicipal,
  fetchPadronAporte,
  generarPadronAporte,
  guardarAporteMunicipal,
  listarAportesMunicipales,
  registrarTransferenciaMunicipal,
  simularAporteMunicipal,
  type AporteMunicipal,
  type PadronAporte,
  type SimulacionAporte,
} from '../../api/aporteMunicipal'
import PageHeader from '../../components/PageHeader.vue'
import StatStrip from '../../components/StatStrip.vue'
import { clp } from '../../utils/formato'

const anio = ref(ANIO_DEMO_M08)
const padron = ref<PadronAporte | null>(null)
const simulacion = ref<SimulacionAporte | null>(null)
const aporte = ref<AporteMunicipal | null>(null)
const listado = ref<AporteMunicipal[]>([])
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

async function cargarListado() {
  try {
    const res = await listarAportesMunicipales()
    listado.value = res.data
    if (res.data[0]) {
      const det = await fetchAporteMunicipal(res.data[0].id)
      aporte.value = det.data
    }
  } catch {
    listado.value = []
  }
}

async function guardarCalculoAnual() {
  if (!padron.value || padron.value.estado !== 'CONGELADO') return
  cargando.value = true
  mensajeError.value = ''
  try {
    const res = await guardarAporteMunicipal(padron.value.id, mesUtm.value, valorUtm.value)
    aporte.value = res.data
    mensajeExito.value = 'Cálculo anual guardado.'
    await cargarListado()
  } catch (err) {
    mensajeError.value = traducir(err)
  } finally {
    cargando.value = false
  }
}

async function confirmarCalculoAnual() {
  if (!aporte.value) return
  cargando.value = true
  try {
    const res = await confirmarAporteMunicipal(
      aporte.value.id,
      aporte.value.version,
      EVIDENCIA_PADRON_M08,
      `m08-ui-confirm-${aporte.value.id}`,
    )
    aporte.value = res.data
    mensajeExito.value = 'Cálculo anual confirmado (caja sin movimiento).'
    await cargarListado()
  } catch (err) {
    mensajeError.value = traducir(err)
  } finally {
    cargando.value = false
  }
}

async function registrarRecepcion(monto: number, ref: string, docId: number, testKey: string) {
  if (!aporte.value || aporte.value.estado !== 'CONFIRMADO') return
  cargando.value = true
  try {
    await registrarTransferenciaMunicipal(
      aporte.value.id,
      {
        cuenta_id: CUENTA_DEMO_ID,
        medio: 'TRANSFERENCIA',
        fecha_efectiva: '2027-08-15',
        monto_clp: monto,
        referencia: ref,
        documento_id: docId,
      },
      testKey,
    )
    const det = await fetchAporteMunicipal(aporte.value.id)
    aporte.value = det.data
    mensajeExito.value = 'Recepción registrada en Finanzas.'
    await cargarListado()
  } catch (err) {
    mensajeError.value = traducir(err)
  } finally {
    cargando.value = false
  }
}

onMounted(() => {
  void refrescar()
  void cargarListado()
})
</script>

<template>
  <PageHeader
    descripcion="Subvención municipal: padrón, cálculo anual confirmado, recepciones en Finanzas (política sintética PV-M08)."
  />

  <p v-if="modoSintetico" class="note" data-testid="m08-sintetico-aviso">
    UTM y padrón <strong>sintéticos</strong>. Diferencia recibido vs cálculo es informativa mientras PV-M08 siga pendiente.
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
    <TableScroll v-if="padron.miembros?.length" class="table-wrap table-wrap--hero" data-testid="m08-miembros">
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
    </TableScroll>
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

  <section class="panel" style="margin-top: 0.75rem" data-testid="m08-aporte-anual-panel">
    <div class="panel__body stack">
      <h3 class="panel__title">Cálculo anual</h3>
      <div class="actions">
        <button
          type="button"
          class="btn btn-secondary"
          data-testid="m08-guardar-calculo"
          :disabled="cargando || padron?.estado !== 'CONGELADO'"
          @click="guardarCalculoAnual"
        >
          Guardar cálculo
        </button>
        <button
          type="button"
          class="btn btn-primary"
          data-testid="m08-confirmar-calculo"
          :disabled="cargando || !aporte || aporte.estado === 'CONFIRMADO'"
          @click="confirmarCalculoAnual"
        >
          Confirmar cálculo
        </button>
      </div>
      <template v-if="aporte">
        <p data-testid="m08-calculo-resumen">
          Anual {{ clp(aporte.monto_calculado_clp) }} · Recibido {{ clp(aporte.total_recibido_clp) }} · Diferencia
          {{ clp(aporte.diferencia_clp) }}
        </p>
      </template>
      <ul v-if="listado.length" class="muted" data-testid="m08-listado-aportes">
        <li v-for="f in listado" :key="f.id">
          #{{ f.id }} {{ f.estado }} · {{ clp(f.monto_calculado_clp) }} · recibido {{ clp(f.total_recibido_clp) }}
        </li>
      </ul>
    </div>
  </section>

  <section v-if="aporte?.estado === 'CONFIRMADO'" class="panel" style="margin-top: 0.75rem" data-testid="m08-recepciones-panel">
    <div class="panel__body stack">
      <h3 class="panel__title">Recepciones efectivas (M09)</h3>
      <div class="actions">
        <button
          type="button"
          class="btn btn-primary"
          data-testid="m08-recepcion-1"
          :disabled="cargando"
          @click="registrarRecepcion(8_000_000, 'M08-E2E-A', DOC_TRANSFERENCIA_1, 'm08-e2e-t1')"
        >
          Registrar $8.000.000
        </button>
        <button
          type="button"
          class="btn btn-primary"
          data-testid="m08-recepcion-2"
          :disabled="cargando"
          @click="registrarRecepcion(7_000_000, 'M08-E2E-B', DOC_TRANSFERENCIA_2, 'm08-e2e-t2')"
        >
          Registrar $7.000.000
        </button>
        <button
          type="button"
          class="btn btn-secondary"
          data-testid="m08-recepcion-dup"
          :disabled="cargando"
          @click="registrarRecepcion(8_000_000, 'M08-E2E-A', DOC_TRANSFERENCIA_1, 'm08-e2e-t1')"
        >
          Reintentar idempotente
        </button>
      </div>
      <p v-if="aporte" data-testid="m08-totales-recepcion">
        Cálculo anual {{ clp(aporte.monto_calculado_clp) }} · Total recibido {{ clp(aporte.total_recibido_clp) }}
      </p>
    </div>
  </section>
</template>