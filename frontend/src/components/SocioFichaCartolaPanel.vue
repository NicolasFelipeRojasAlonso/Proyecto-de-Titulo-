<script setup lang="ts">
import TableScroll from './TableScroll.vue'
import { onMounted, ref, watch } from 'vue'
import {
  fetchCartolaDirectorioMovimientos,
  fetchCartolaDirectorioResumen,
} from '../api/cartolaDirectorio'
import { consultarReporteDirectorio, descargarReporteDirectorio, solicitarCartolaDirectorio } from '../api/reportesDirectorio'
import { clp, fechaCorta } from '../utils/formato'

const props = defineProps<{ socioId: number }>()

const anio = new Date().getFullYear()
const cargando = ref(true)
const error = ref('')
const revision = ref('')
const salud = ref<{ tope_clp: number; consumo_neto_clp: number; disponible_clp: number; reservado_clp: number } | null>(
  null,
)
const movimientos = ref<{ fecha?: string; concepto?: string; importe_clp?: number; folio_origen?: string }[]>([])
const filtroSeccion = ref<'salud' | 'ayudas'>('salud')
const exportando = ref(false)
const exportMensaje = ref('')

async function cargar() {
  cargando.value = true
  error.value = ''
  try {
    const resumen = await fetchCartolaDirectorioResumen(props.socioId, anio)
    revision.value = resumen.revision_cartola
    salud.value = resumen.salud
    const mov = await fetchCartolaDirectorioMovimientos(props.socioId, {
      anio,
      seccion: filtroSeccion.value,
      per_page: 20,
    })
    movimientos.value = (mov.data as { fecha_efectiva?: string; concepto?: string; importe_clp?: number; folio?: string }[]).map(
      (m) => ({
        fecha: m.fecha_efectiva,
        concepto: m.concepto ?? m.folio,
        importe_clp: m.importe_clp,
        folio_origen: m.folio,
      }),
    )
  } catch {
    error.value = 'No fue posible cargar la cartola (verifique permisos M11 y alcance).'
  } finally {
    cargando.value = false
  }
}

async function exportarExcel() {
  if (!revision.value) return
  exportando.value = true
  exportMensaje.value = ''
  try {
    const idem = `dir-cartola-${props.socioId}-${crypto.randomUUID()}`
    const creado = await solicitarCartolaDirectorio(
      props.socioId,
      {
        tipo: 'CARTOLA_SOCIO',
        anio,
        secciones: [filtroSeccion.value === 'ayudas' ? 'ayudas' : 'salud'],
        revision_cartola: revision.value,
      },
      idem,
    )
  let reporteId = creado.reporte_id
    if (creado.estado !== 'LISTO') {
      const poll = await consultarReporteDirectorio(reporteId)
      if (!poll.descarga_disponible) {
        exportMensaje.value = 'El archivo aún no está listo.'
        return
      }
    }
    await descargarReporteDirectorio(reporteId)
    exportMensaje.value = 'Exportación descargada.'
  } catch {
    exportMensaje.value = 'No fue posible exportar (permisos M10/M13 o revisión obsoleta).'
  } finally {
    exportando.value = false
  }
}

watch(() => [props.socioId, filtroSeccion.value], cargar, { immediate: true })
onMounted(cargar)
</script>

<template>
  <section class="panel">
    <header class="panel__head">
      <div>
        <h2 class="h3">Cartola {{ anio }}</h2>
        <p v-if="revision" class="muted">Revisión {{ revision }}</p>
      </div>
      <button type="button" class="btn btn-secondary btn-sm" :disabled="exportando || !revision" @click="exportarExcel">
        {{ exportando ? 'Exportando…' : 'Exportar Excel' }}
      </button>
    </header>
    <p v-if="exportMensaje" class="muted">{{ exportMensaje }}</p>
    <div class="panel__body stack">
      <p v-if="cargando" class="loading-state muted" role="status">Cargando cartola…</p>
      <p v-else-if="error" class="form-error" role="alert">{{ error }}</p>
      <template v-else-if="salud">
        <dl class="ficha">
          <div>
            <dt>Tope anual</dt>
            <dd>{{ clp(salud.tope_clp) }}</dd>
          </div>
          <div>
            <dt>Consumo neto</dt>
            <dd>{{ clp(salud.consumo_neto_clp) }}</dd>
          </div>
          <div>
            <dt>Reservado</dt>
            <dd>{{ clp(salud.reservado_clp) }}</dd>
          </div>
          <div>
            <dt>Disponible</dt>
            <dd>{{ clp(salud.disponible_clp) }}</dd>
          </div>
        </dl>
        <div class="filters" role="group" aria-label="Sección cartola">
          <button type="button" :aria-pressed="filtroSeccion === 'salud'" @click="filtroSeccion = 'salud'">Salud</button>
          <button type="button" :aria-pressed="filtroSeccion === 'ayudas'" @click="filtroSeccion = 'ayudas'">
            Ayudas
          </button>
        </div>
        <TableScroll v-if="movimientos.length" class="table-wrap">
          <table class="data">
            <thead>
              <tr>
                <th>Fecha</th>
                <th>Concepto</th>
                <th>Monto</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(m, i) in movimientos" :key="i">
                <td>{{ m.fecha ? fechaCorta(m.fecha) : '—' }}</td>
                <td>{{ m.concepto ?? '—' }}</td>
                <td>{{ m.importe_clp != null ? clp(m.importe_clp) : '—' }}</td>
              </tr>
            </tbody>
          </table>
        </TableScroll>
        <p v-else class="muted">Sin movimientos en esta sección.</p>
      </template>
    </div>
  </section>
</template>