<script setup lang="ts">
import { ref } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import {
  calcularLiquidacion,
  cargarPadronLiquidacion,
  confirmarLiquidacion,
  crearLiquidacionInvierno,
  crearLiquidacionNavidad,
  despacharLiquidacion,
  importarExcelNavidad,
  listarPartidas,
  obtenerAvanceLiquidacion,
  validarLiquidacion,
  type AvanceLiquidacion,
  type ImportacionBonosResumen,
  type LiquidacionBono,
  type PartidaBono,
  type RevisionBono,
} from '../../api/bonosMasivos'
import { clp } from '../../utils/formato'

const liquidacion = ref<LiquidacionBono | null>(null)
const revision = ref<RevisionBono | null>(null)
const partidas = ref<PartidaBono[]>([])
const avance = ref<AvanceLiquidacion | null>(null)
const mensaje = ref('')
const error = ref('')
const importacion = ref<ImportacionBonosResumen | null>(null)
const archivoNavidad = ref<File | null>(null)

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

async function crearNavidad() {
  error.value = ''
  mensaje.value = 'Creando liquidación Navidad…'
  try {
    const res = await crearLiquidacionNavidad({
      periodo_clave: '2026-12',
      fecha_corte: '2026-12-15',
      fecha_referencia_regla: '2026-12-01',
      respaldo_documento_id: 9601,
    })
    liquidacion.value = res.data
    importacion.value = null
    revision.value = null
    partidas.value = []
    mensaje.value = `Liquidación Navidad #${res.data.liquidacion_id} creada.`
  } catch {
    error.value = 'No se pudo crear Navidad (verifique respaldo 9601 en entorno E2E).'
    mensaje.value = ''
  }
}

function onArchivoNavidad(ev: Event) {
  const input = ev.target as HTMLInputElement
  archivoNavidad.value = input.files?.item(0) ?? null
}

async function subirNavidad() {
  if (!liquidacion.value || !archivoNavidad.value) return
  error.value = ''
  try {
    const res = await importarExcelNavidad(liquidacion.value.liquidacion_id, archivoNavidad.value)
    importacion.value = res.data
  revision.value = null
    partidas.value = []
    mensaje.value = `Importación: ${res.data.filas_incluidas} filas incluidas, ${res.data.incidencias_bloqueantes} bloqueantes.`
  } catch {
    error.value = 'Falló la importación del Excel.'
  }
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

async function despachar() {
  if (!liquidacion.value) return
  const res = await despacharLiquidacion(liquidacion.value.liquidacion_id, `ui-desp-${liquidacion.value.liquidacion_id}`)
  avance.value = res.data
  mensaje.value = `Despachado a Finanzas. Pendiente: ${clp(res.data.importe_pendiente_clp)}.`
}

async function refrescarAvance() {
  if (!liquidacion.value) return
  const res = await obtenerAvanceLiquidacion(liquidacion.value.liquidacion_id)
  avance.value = res.data
  if (liquidacion.value) liquidacion.value.estado = res.data.estado
}
</script>

<template>
  <PageHeader descripcion="Bonos masivos M06 — Invierno (padrón) y Navidad (importación Excel sintética)." />

  <section class="panel panel__body" data-testid="bonos-masivos-panel">
    <div class="actions">
      <button type="button" class="btn" data-testid="m06-crear" @click="crear">Crear Invierno</button>
      <button type="button" class="btn btn-secondary" data-testid="m06-crear-navidad" @click="crearNavidad">Crear Navidad</button>
      <button type="button" class="btn btn-secondary" data-testid="m06-padron" :disabled="!liquidacion" @click="padron">Cargar padrón</button>
      <label class="btn btn-secondary" data-testid="m06-navidad-archivo">
        Excel Navidad
        <input type="file" accept=".xlsx" hidden data-testid="m06-navidad-input" @change="onArchivoNavidad" />
      </label>
      <button
        type="button"
        class="btn btn-secondary"
        data-testid="m06-navidad-importar"
        :disabled="!liquidacion || !archivoNavidad"
        @click="subirNavidad"
      >
        Importar XLSX
      </button>
      <button type="button" class="btn btn-secondary" data-testid="m06-calcular" :disabled="!liquidacion" @click="calcular">Calcular</button>
      <button type="button" class="btn btn-secondary" data-testid="m06-validar" :disabled="!revision" @click="validar">Validar</button>
      <button
        type="button"
        class="btn"
        data-testid="m06-confirmar"
        :disabled="!revision?.huella || (importacion?.incidencias_bloqueantes ?? 0) > 0"
        @click="confirmar"
      >
        Confirmar
      </button>
      <button type="button" class="btn btn-secondary" data-testid="m06-despachar" :disabled="liquidacion?.estado !== 'CONFIRMADA' && liquidacion?.estado !== 'PROCESADA'" @click="despachar">Despachar a Finanzas</button>
      <button type="button" class="btn btn-secondary" data-testid="m06-avance" :disabled="!liquidacion" @click="refrescarAvance">Ver avance</button>
    </div>
    <p v-if="mensaje" class="muted">{{ mensaje }}</p>
    <p v-if="error" class="form-error">{{ error }}</p>
    <table v-if="importacion?.incidencias?.length" class="data" data-testid="m06-navidad-incidencias">
      <thead>
        <tr>
          <th>Fila</th>
          <th>Código</th>
          <th>Mensaje</th>
          <th>Bloqueante</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(inc, idx) in importacion.incidencias" :key="idx">
          <td>{{ inc.numero_fila }}</td>
          <td>{{ inc.codigo }}</td>
          <td>{{ inc.mensaje }}</td>
          <td>{{ inc.bloqueante ? 'Sí' : 'No' }}</td>
        </tr>
      </tbody>
    </table>
    <p v-if="revision" data-testid="m06-total">Total nómina: {{ clp(revision.total_clp) }}</p>
    <p v-if="avance" data-testid="m06-avance-resumen">
      Avance: {{ clp(avance.importe_acreditado_clp) }} acreditados / {{ clp(avance.importe_pendiente_clp) }} pendientes ({{ avance.estado }})
    </p>
    <table v-if="avance?.partidas?.length" class="data" data-testid="m06-avance-partidas">
      <thead>
        <tr>
          <th>Socio</th>
          <th>Monto</th>
          <th>Entrega</th>
          <th>Orden</th>
          <th>Acreditado</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="p in avance.partidas.filter((x) => x.importe_clp > 0)" :key="String(p.partida_id)">
          <td>{{ p.nombre }}</td>
          <td>{{ clp(p.importe_clp) }}</td>
          <td>{{ p.entrega_id ?? '—' }}</td>
          <td>{{ p.orden_estado ?? (p.orden_id ? '#' + p.orden_id : '—') }}</td>
          <td>{{ p.acreditado ? clp(p.importe_acreditado_clp) : '—' }}</td>
        </tr>
      </tbody>
    </table>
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