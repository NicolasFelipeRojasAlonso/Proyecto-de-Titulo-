<script setup lang="ts">
import { ref } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import {
  calcularLiquidacion,
  cargarPadronLiquidacion,
  confirmarLiquidacion,
  crearLiquidacionInvierno,
  listarPartidas,
  validarLiquidacion,
  type LiquidacionBono,
  type PartidaBono,
  type RevisionBono,
} from '../../api/bonosMasivos'
import { clp } from '../../utils/formato'

const liquidacion = ref<LiquidacionBono | null>(null)
const revision = ref<RevisionBono | null>(null)
const partidas = ref<PartidaBono[]>([])
const mensaje = ref('')
const error = ref('')

async function crear() {
  error.value = ''
  mensaje.value = 'Creando liquidación…'
  try {
    const res = await crearLiquidacionInvierno({
      periodo_clave: '2026-07',
      fecha_corte: '2026-07-28',
      fecha_referencia_regla: '2026-07-01',
      respaldo_documento_id: 9600,
    })
    liquidacion.value = res.data
    mensaje.value = `Liquidación #${res.data.liquidacion_id} creada.`
  } catch {
    error.value = 'No se pudo crear la liquidación (verifique respaldo 9600 en entorno E2E).'
    mensaje.value = ''
  }
}

async function padron() {
  if (!liquidacion.value) return
  const res = await cargarPadronLiquidacion(liquidacion.value.liquidacion_id)
  mensaje.value = `Padrón: ${res.data.incluidos} incluidos, ${res.data.excluidos} excluidos.`
}

async function calcular() {
  if (!liquidacion.value) return
  const res = await calcularLiquidacion(liquidacion.value.liquidacion_id)
  revision.value = res.data
  liquidacion.value.version = 1
  if (res.data.partidas?.length) {
    partidas.value = res.data.partidas
  } else {
    const pts = await listarPartidas(liquidacion.value.liquidacion_id, res.data.revision_id)
    partidas.value = pts.data
  }
  mensaje.value = `Calculado: total ${clp(res.data.total_clp)}.`
}

async function validar() {
  if (!liquidacion.value || !revision.value) return
  const res = await validarLiquidacion(liquidacion.value.liquidacion_id, revision.value.revision_id, 1)
  revision.value = res.data
  liquidacion.value.version = 2
  mensaje.value = 'Revisión VALIDADA.'
}

async function confirmar() {
  if (!liquidacion.value || !revision.value?.huella) return
  await confirmarLiquidacion(
    liquidacion.value.liquidacion_id,
    {
      revision_id: revision.value.revision_id,
      version_esperada: liquidacion.value.version,
      huella: revision.value.huella,
      evidencia_acuerdo_id: 100,
    },
    `ui-m06-${liquidacion.value.liquidacion_id}`,
  )
  liquidacion.value.estado = 'CONFIRMADA'
  mensaje.value = 'Liquidación confirmada.'
}
</script>

<template>
  <PageHeader descripcion="Bono Invierno — liquidación masiva (flujo 1 M06)." />

  <section class="panel panel__body" data-testid="bonos-masivos-panel">
    <div class="actions">
      <button type="button" class="btn" data-testid="m06-crear" @click="crear">Crear Invierno</button>
      <button type="button" class="btn btn-secondary" data-testid="m06-padron" :disabled="!liquidacion" @click="padron">Cargar padrón</button>
      <button type="button" class="btn btn-secondary" data-testid="m06-calcular" :disabled="!liquidacion" @click="calcular">Calcular</button>
      <button type="button" class="btn btn-secondary" data-testid="m06-validar" :disabled="!revision" @click="validar">Validar</button>
      <button type="button" class="btn" data-testid="m06-confirmar" :disabled="!revision?.huella" @click="confirmar">Confirmar</button>
    </div>
    <p v-if="mensaje" class="muted">{{ mensaje }}</p>
    <p v-if="error" class="form-error">{{ error }}</p>
    <p v-if="revision" data-testid="m06-total">Total nómina: {{ clp(revision.total_clp) }}</p>
    <table v-if="partidas.length" class="data" data-testid="m06-partidas">
      <thead>
        <tr>
          <th>Socio</th>
          <th>Decisión</th>
          <th>Motivo</th>
          <th>Monto</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="p in partidas" :key="String(p.partida_id)">
          <td>{{ p.nombre }}</td>
          <td>{{ p.decision }}</td>
          <td>{{ p.motivo ?? '—' }}</td>
          <td>{{ clp(Number(p.importe_clp)) }}</td>
        </tr>
      </tbody>
    </table>
  </section>
</template>

<style scoped>
.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-bottom: 0.75rem;
}
</style>