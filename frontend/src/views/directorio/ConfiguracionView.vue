<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { computed, onMounted, ref } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import {
  crearBorradorConfiguracion,
  crearReglaConfiguracion,
  fetchReglasConfiguracion,
  fetchReglaDetalle,
  programarCierreConfiguracion,
  publicarConfiguracion,
  simularConfiguracion,
  type ReglaResumen,
  type SimulacionRespuesta,
} from '../../api/configuracion'
import { usuario } from '../../composables/useSession'

const reglas = ref<ReglaResumen[]>([])
const simulacion = ref<SimulacionRespuesta | null>(null)
const error = ref('')
const cargando = ref(false)
const mensaje = ref('')
const fechaPublicar = ref('2027-06-01')
const fechaCierre = ref('2027-12-01')
const revisionAgendaNavidad = ref(0)

const permisos = computed(() => new Set((usuario.value?.capacidades_m11?.permisos ?? []).map((p) => p.codigo)))

const puedeConsultar = computed(() => permisos.value.has('configuracion.regla.consultar'))
const puedeEditar = computed(() => permisos.value.has('configuracion.regla.editar'))
const puedeSimular = computed(() => permisos.value.has('configuracion.regla.simular'))
const puedePublicar = computed(() => permisos.value.has('configuracion.regla.publicar'))

const navidad = computed(() => reglas.value.find((r) => r.codigo === 'NAVIDAD'))

async function cargar() {
  if (!puedeConsultar.value) return
  cargando.value = true
  error.value = ''
  try {
    const resp = await fetchReglasConfiguracion()
    reglas.value = resp.data
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'No se pudo cargar el catálogo.'
  } finally {
    cargando.value = false
  }
}

async function asegurarDemo() {
  if (!puedeEditar.value) return
  if (reglas.value.some((r) => r.codigo === 'GRADO_15')) return
  await crearReglaConfiguracion({ codigo: 'GRADO_15', clase: 'BASE', esquema_codigo: 'BASE_GRADO' })
  await crearReglaConfiguracion({ codigo: 'NAVIDAD', clase: 'BENEFICIO', esquema_codigo: 'BENEFICIO_LOTE' })
  await cargar()
}

async function crearBorradorNavidad() {
  const regla = navidad.value
  if (!regla || !puedeEditar.value) return
  mensaje.value = ''
  try {
    await crearBorradorConfiguracion(regla.regla_id)
    await cargar()
    mensaje.value = 'Borrador Navidad creado.'
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'No se pudo crear el borrador.'
  }
}

async function simularNavidad() {
  const regla = navidad.value
  if (!regla?.borrador_version_id || !puedeSimular.value) return
  simulacion.value = null
  try {
    const resp = await simularConfiguracion(regla.regla_id, regla.borrador_version_id, '2026-06-15')
    simulacion.value = resp.data
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Simulación fallida.'
  }
}

async function refrescarAgendaNavidad() {
  const regla = navidad.value
  if (!regla) return
  const det = await fetchReglaDetalle(regla.regla_id)
  revisionAgendaNavidad.value = det.data.revision_agenda
}

async function publicarNavidad() {
  const regla = navidad.value
  if (!regla?.borrador_version_id || !puedePublicar.value) return
  try {
    await refrescarAgendaNavidad()
    await publicarConfiguracion(
      regla.regla_id,
      regla.borrador_version_id,
      {
        revision_esperada: 1,
        revision_agenda_esperada: revisionAgendaNavidad.value,
        fecha_desde: fechaPublicar.value,
        fuente_ref: 'DEMO-CFG-12',
        motivo: 'Acuerdo de demostración',
        evidencia_id: 100,
      },
      `ui-navidad-${fechaPublicar.value}`,
    )
    mensaje.value = 'Publicación registrada.'
    await cargar()
    await refrescarAgendaNavidad()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Publicación fallida.'
  }
}

async function programarCierreNavidad() {
  const regla = navidad.value
  if (!regla || !puedePublicar.value) return
  try {
    await refrescarAgendaNavidad()
    await programarCierreConfiguracion(
      regla.regla_id,
      {
        revision_agenda_esperada: revisionAgendaNavidad.value,
        fecha_desde: fechaCierre.value,
        causal: 'Cierre demostración DEMO-CFG-12',
        evidencia_id: 100,
      },
      `ui-cierre-${fechaCierre.value}`,
    )
    mensaje.value = 'Cierre programado.'
    await cargar()
    await refrescarAgendaNavidad()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'No se pudo programar el cierre.'
  }
}

onMounted(async () => {
  await cargar()
  await asegurarDemo()
  await refrescarAgendaNavidad()
})
</script>

<template>
  <PageHeader descripcion="Catálogo, borrador, simulación y publicación (M14 · demo sintética Grado 15)." />

  <p v-if="!puedeConsultar" class="muted">Sin permiso configuracion.regla.consultar.</p>
  <p v-if="error" class="form-error" role="alert">{{ error }}</p>
  <p v-if="mensaje" class="muted">{{ mensaje }}</p>

  <section v-if="puedeConsultar" class="card stack" data-testid="configuracion-catalogo">
    <div class="filters filters--wrap">
      <button
        v-if="puedeEditar"
        type="button"
        class="btn btn-secondary"
        data-testid="config-crear-borrador-navidad"
        @click="crearBorradorNavidad"
      >
        Borrador Navidad
      </button>
      <button
        v-if="puedeSimular"
        type="button"
        class="btn btn-secondary"
        data-testid="config-simular-navidad"
        :disabled="!navidad?.borrador_version_id"
        @click="simularNavidad"
      >
        Simular
      </button>
      <label v-if="puedePublicar" class="field">
        <span>Fecha efectiva</span>
        <input v-model="fechaPublicar" type="date" data-testid="config-fecha-publicar" />
      </label>
      <button
        v-if="puedePublicar"
        type="button"
        class="btn btn-primary"
        data-testid="config-publicar-navidad"
        :disabled="!navidad?.borrador_version_id"
        @click="publicarNavidad"
      >
        Publicar borrador
      </button>
      <label v-if="puedePublicar" class="field">
        <span>Cierre desde</span>
        <input v-model="fechaCierre" type="date" data-testid="config-fecha-cierre" />
      </label>
      <button
        v-if="puedePublicar"
        type="button"
        class="btn btn-secondary"
        data-testid="config-programar-cierre"
        @click="programarCierreNavidad"
      >
        Programar cierre
      </button>
    </div>

    <TableScroll>
      <table class="table-compact">
      <thead>
        <tr>
          <th>Código</th>
          <th>Clase</th>
          <th>Estado</th>
          <th>Borrador</th>
        </tr>
      </thead>
      <tbody data-testid="config-reglas-listado">
        <tr v-for="r in reglas" :key="r.regla_id">
          <td>{{ r.codigo }}</td>
          <td>{{ r.clase }}</td>
          <td data-testid="config-estado">{{ r.estado_efectivo }}</td>
          <td>{{ r.borrador_version_id ?? '—' }}</td>
        </tr>
      </tbody>
    </table>
    </TableScroll>

    <p class="muted">Grado 15 y tasas son valores sintéticos; PV-04/PV-05 pendientes en producción.</p>
  </section>

  <section v-if="simulacion" class="card stack" data-testid="config-simulacion-resultado">
    <h3 class="h3">Simulación ({{ simulacion.modo }})</h3>
    <p v-if="simulacion.motivos.length">Motivos: {{ simulacion.motivos.join(', ') }}</p>
    <TableScroll v-if="simulacion.calculo">
      <table class="table-compact">
      <tbody>
        <tr>
          <td>Base CLP</td>
          <td data-testid="sim-base-clp">{{ simulacion.calculo.base_clp }}</td>
        </tr>
        <tr>
          <td>Tasa %</td>
          <td data-testid="sim-tasa">{{ simulacion.calculo.tasa_pct }}</td>
        </tr>
        <tr>
          <td>Importe exacto</td>
          <td data-testid="sim-exacto">{{ simulacion.calculo.importe_exacto_clp }}</td>
        </tr>
        <tr>
          <td>Total redondeado</td>
          <td data-testid="sim-total">{{ simulacion.calculo.importe_redondeado_clp }}</td>
        </tr>
      </tbody>
    </table>
    </TableScroll>
  </section>
</template>