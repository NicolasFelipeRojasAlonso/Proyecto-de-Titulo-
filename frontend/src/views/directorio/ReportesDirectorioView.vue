<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { computed, onMounted, ref, watch } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import StatStrip from '../../components/StatStrip.vue'
import { fetchSociosDirectorio, type SocioDirectorio } from '../../api/socios'
import {
  fetchCartolaDirectorioAportes,
  fetchCartolaDirectorioMovimientos,
  fetchCartolaDirectorioResumen,
} from '../../api/cartolaDirectorio'
import type { CartolaAporteFila } from '../../api/reembolso'
import { exportarCartolaDirectorioConEspera } from '../../api/reportesDirectorio'
import { useCapacidadesM11 } from '../../composables/useCapacidadesM11'
import { clp, fechaCorta } from '../../utils/formato'

type SeccionCartola = 'salud' | 'ayudas' | 'aportes'

const catalogo = [
  {
    codigo: 'CARTOLA_SOCIO',
    etiqueta: 'Cartola de socio (M10)',
    disponible: true,
    nota: 'RF-18 · PB-16. Un socio y un año; movimientos de salud, ayudas acreditadas o aportes.',
  },
  {
    codigo: 'SOCIOS_VIGENCIA',
    etiqueta: 'Socios y vigencia (M02)',
    disponible: false,
    nota: 'Catálogo [T] M13 p.3 — requiere acuerdo municipal sobre columnas y corte.',
  },
  {
    codigo: 'SOLICITUDES',
    etiqueta: 'Solicitudes (M02/M04/M05)',
    disponible: false,
    nota: 'Catálogo [T] — fuentes y alcance pendientes de validación del Comité.',
  },
  {
    codigo: 'BONOS_NOMINA',
    etiqueta: 'Bonos y nómina (M06/M09)',
    disponible: false,
    nota: 'Catálogo [T] — exportación por lote; decisión municipal distinta de la cartola individual.',
  },
  {
    codigo: 'BITACORA',
    etiqueta: 'Bitácora (M12)',
    disponible: false,
    nota: 'Consulta en menú Auditoría; exportación masiva [T] sujeta a política de retención.',
  },
] as const

const informe = ref<(typeof catalogo)[number]['codigo']>('CARTOLA_SOCIO')
const socioId = ref<number | null>(null)
const anio = ref(new Date().getFullYear())
const mes = ref<number | ''>('')
const bonoOrdenId = ref<number | ''>('')
const opcionesBonos = ref<{ orden_id: number; etiqueta: string }[]>([])
const seccion = ref<SeccionCartola>('salud')

const socios = ref<SocioDirectorio[]>([])
const cargandoSocios = ref(true)

const consultado = ref(false)
const cargandoVista = ref(false)
const error = ref('')
const mensaje = ref('')

const revisionSalud = ref('')
const revisionAportes = ref('')
const revisionAyudas = ref('')
const saludResumen = ref<{
  tope_clp: number
  consumo_neto_clp: number
  disponible_clp: number
  reservado_clp: number
} | null>(null)

const filasSaludAyudas = ref<{ fecha?: string; concepto?: string; importe_clp?: number; folio?: string }[]>([])
const filasAportes = ref<CartolaAporteFila[]>([])
const totalFilas = ref(0)
const aportesEstado = ref<string>('')

const { codigos } = useCapacidadesM11()
const puedeConsultar = computed(() => codigos.value.has('cartola.cartola.consultar'))
const puedeMovimientos = computed(() => codigos.value.has('cartola.movimiento.consultar'))
const puedeExportar = computed(() => codigos.value.has('reportes.reporte.exportar'))

const informeActivo = computed(() => catalogo.find((c) => c.codigo === informe.value))

const socioSeleccionado = computed(() => socios.value.find((s) => s.id === socioId.value))

const totalesVista = computed(() => {
  if (seccion.value === 'aportes') {
    const suma = filasAportes.value.reduce((acc, f) => acc + (f.monto_propio_clp ?? 0), 0)
    return { etiqueta: 'Suma montos propios listados', valor: clp(suma) }
  }
  const suma = filasSaludAyudas.value.reduce((acc, f) => acc + (f.importe_clp ?? 0), 0)
  return {
    etiqueta: seccion.value === 'ayudas' ? 'Suma ayudas listadas' : 'Suma movimientos listados',
    valor: clp(suma),
  }
})

const puedeExportarSeccion = computed(
  () => puedeExportar.value && (seccion.value === 'salud' || seccion.value === 'ayudas' || seccion.value === 'aportes'),
)

const statsCupo = computed(() => {
  if (!saludResumen.value || seccion.value === 'aportes') return []
  const s = saludResumen.value
  return [
    { label: 'Tope anual', value: clp(s.tope_clp) },
    { label: 'Consumo neto', value: clp(s.consumo_neto_clp) },
    { label: 'Disponible', value: clp(s.disponible_clp) },
  ]
})

watch(seccion, () => {
  bonoOrdenId.value = ''
  opcionesBonos.value = []
})

onMounted(async () => {
  try {
    socios.value = await fetchSociosDirectorio()
    if (socios.value.length === 1) socioId.value = socios.value[0].id
  } catch {
    error.value = 'No fue posible cargar la nómina de socios.'
  } finally {
    cargandoSocios.value = false
  }
})

function limpiarFiltros() {
  socioId.value = socios.value[0]?.id ?? null
  anio.value = new Date().getFullYear()
  mes.value = ''
  bonoOrdenId.value = ''
  opcionesBonos.value = []
  seccion.value = 'salud'
  consultado.value = false
  filasSaludAyudas.value = []
  filasAportes.value = []
  saludResumen.value = null
  error.value = ''
  mensaje.value = ''
}

async function consultar() {
  if (!puedeConsultar.value || informe.value !== 'CARTOLA_SOCIO' || socioId.value == null) return
  cargandoVista.value = true
  error.value = ''
  mensaje.value = ''
  consultado.value = true
  try {
    const resumen = await fetchCartolaDirectorioResumen(socioId.value, anio.value)
    revisionSalud.value = resumen.revision_cartola
    revisionAyudas.value = resumen.ayudas?.revision_cartola ?? ''
    saludResumen.value = resumen.salud

    if (seccion.value === 'aportes') {
      if (!puedeMovimientos.value) {
        error.value = 'Sin permiso cartola.movimiento.consultar para el detalle de aportes.'
        return
      }
      const mesNum = mes.value === '' ? undefined : Number(mes.value)
      const ap = await fetchCartolaDirectorioAportes(socioId.value, {
        anio: anio.value,
        mes: mesNum,
        page: 1,
      })
      aportesEstado.value = ap.meta.estado
      revisionAportes.value = ap.meta.revision_cartola
      filasAportes.value = ap.data
      totalFilas.value = ap.meta.total
      filasSaludAyudas.value = []
      return
    }

    if (!puedeMovimientos.value) {
      error.value = 'Sin permiso cartola.movimiento.consultar.'
      return
    }
    const mesNum = mes.value === '' ? undefined : Number(mes.value)
    const bonoFiltro =
      seccion.value === 'ayudas' && bonoOrdenId.value !== '' ? Number(bonoOrdenId.value) : undefined
    const mov = await fetchCartolaDirectorioMovimientos(socioId.value, {
      anio: anio.value,
      seccion: seccion.value,
      mes: mesNum,
      bono_orden_id: bonoFiltro,
      per_page: 50,
    })
    type FilaAyudaApi = {
      fecha_efectiva?: string
      concepto?: string
      importe_clp?: number
      folio?: string
      folio_origen?: string
      orden_id?: number
      beneficio_codigo?: string
    }
    const datos = mov.data as FilaAyudaApi[]
    if (seccion.value === 'ayudas' && bonoFiltro === undefined) {
      opcionesBonos.value = datos
        .filter((m) => m.orden_id != null)
        .map((m) => ({
          orden_id: m.orden_id as number,
          etiqueta: `${m.beneficio_codigo ?? m.concepto ?? 'Bono'} · ${clp(m.importe_clp ?? 0)}`,
        }))
    }
    filasSaludAyudas.value = datos.map((m) => ({
      fecha: m.fecha_efectiva,
      concepto: m.concepto ?? m.folio_origen ?? m.folio,
      importe_clp: m.importe_clp,
      folio: m.folio_origen ?? m.folio,
    }))
    totalFilas.value = mov.meta?.total ?? filasSaludAyudas.value.length
    filasAportes.value = []
  } catch {
    error.value = 'No fue posible consultar con los filtros indicados (permisos M10/M11 o alcance).'
  } finally {
    cargandoVista.value = false
  }
}

async function generarExcel() {
  if (!puedeExportarSeccion.value || socioId.value == null || !consultado.value) return
  mensaje.value = ''
  error.value = ''
  try {
    const mesNum = mes.value === '' ? undefined : Number(mes.value)
    const payload =
      seccion.value === 'aportes'
        ? {
            tipo: 'CARTOLA_SOCIO',
            anio: anio.value,
            secciones: ['aportes'],
            revision_cartola_aportes: revisionAportes.value,
            mes: mesNum,
          }
        : seccion.value === 'ayudas'
          ? {
              tipo: 'CARTOLA_SOCIO',
              anio: anio.value,
              secciones: ['ayudas'],
              revision_cartola_ayudas: revisionAyudas.value,
              mes: mesNum,
              ...(bonoOrdenId.value !== '' ? { bono_orden_id: Number(bonoOrdenId.value) } : {}),
            }
          : {
              tipo: 'CARTOLA_SOCIO',
              anio: anio.value,
              secciones: ['salud'],
              revision_cartola: revisionSalud.value,
              mes: mesNum,
            }
    const idem = `dir-reportes-${socioId.value}-${crypto.randomUUID()}`
    const reporteId = await exportarCartolaDirectorioConEspera(socioId.value, payload, idem)
    mensaje.value = `Excel generado (${reporteId.slice(0, 8)}…). Mismos filtros de período y sección que la vista previa.`
  } catch {
    error.value = 'No fue posible exportar (permiso reportes.reporte.exportar, revisión obsoleta o cola).'
  }
}
</script>

<template>
  <PageHeader
    descripcion="Centro de reportes del directorio (M13 · RF-18). Consulta con vista previa y exportación XLSX según permisos."
  />

  <p v-if="!puedeConsultar && !puedeExportar" class="form-error" role="alert" data-testid="reportes-sin-permiso">
    Sin permisos de cartola ni exportación. Requiere cartola.cartola.consultar y/o reportes.reporte.exportar.
  </p>

  <template v-else>
    <section class="card stack" data-testid="reportes-centro">
      <h2 class="h3">Informes disponibles</h2>
      <ul class="stack muted">
        <li v-for="item in catalogo" :key="item.codigo">
          <label class="row">
            <input
              v-model="informe"
              type="radio"
              name="informe"
              :value="item.codigo"
              :disabled="!item.disponible"
            />
            <span>
              <strong>{{ item.etiqueta }}</strong>
              <span v-if="!item.disponible"> — pendiente municipal</span>
              <br />
              <small>{{ item.nota }}</small>
            </span>
          </label>
        </li>
      </ul>
    </section>

    <section v-if="informe === 'CARTOLA_SOCIO'" class="card stack" data-testid="reportes-filtros">
      <h2 class="h3">Filtros · {{ informeActivo?.etiqueta }}</h2>
      <div class="filters filters--wrap">
        <label class="field">
          <span>Socio</span>
          <select v-model.number="socioId" :disabled="cargandoSocios" data-testid="reportes-socio">
            <option :value="null">Seleccione…</option>
            <option v-for="s in socios" :key="s.id" :value="s.id">{{ s.nombre }} · {{ s.run }}</option>
          </select>
        </label>
        <label class="field">
          <span>Año (período)</span>
          <input v-model.number="anio" type="number" min="2000" max="2100" data-testid="reportes-anio" />
        </label>
        <label class="field">
          <span>Mes (opcional)</span>
          <select v-model="mes" data-testid="reportes-mes" @change="bonoOrdenId = ''">
            <option value="">Año completo</option>
            <option v-for="m in 12" :key="m" :value="m">{{ m }}</option>
          </select>
        </label>
        <label v-if="seccion === 'ayudas' && opcionesBonos.length > 0" class="field">
          <span>Bono (opcional)</span>
          <select v-model="bonoOrdenId" data-testid="reportes-bono">
            <option value="">Todos los bonos del período</option>
            <option v-for="b in opcionesBonos" :key="b.orden_id" :value="b.orden_id">{{ b.etiqueta }}</option>
          </select>
        </label>
        <fieldset class="field" data-testid="reportes-seccion">
          <legend>Movimiento / sección</legend>
          <label><input v-model="seccion" type="radio" value="salud" /> Salud (reembolsos)</label>
          <label><input v-model="seccion" type="radio" value="ayudas" /> Ayudas y bonos acreditados</label>
          <label><input v-model="seccion" type="radio" value="aportes" /> Aportes municipales</label>
        </fieldset>
      </div>
      <div class="actions">
        <button type="button" class="btn btn-primary" data-testid="reportes-consultar" :disabled="!socioId || cargandoVista" @click="consultar">
          {{ cargandoVista ? 'Consultando…' : 'Consultar' }}
        </button>
        <button type="button" class="btn btn-secondary" @click="limpiarFiltros">Limpiar filtros</button>
        <button
          type="button"
          class="btn btn-primary"
          data-testid="reportes-exportar"
          :disabled="!puedeExportarSeccion || !consultado || cargandoVista"
          @click="generarExcel"
        >
          Generar Excel
        </button>
      </div>
      <p v-if="!puedeExportar" class="muted">Puede consultar la vista previa; la descarga requiere reportes.reporte.exportar.</p>
    </section>

    <p v-if="error" class="form-error" role="alert">{{ error }}</p>
    <p v-if="mensaje" class="muted" role="status">{{ mensaje }}</p>

    <section v-if="consultado && !cargandoVista && !error" class="panel stack" data-testid="reportes-vista-previa">
      <header class="panel__head">
        <div>
          <h2 class="h3">Vista previa</h2>
          <p class="muted">
            {{ socioSeleccionado?.nombre ?? 'Socio' }} · {{ anio }}
            <span v-if="mes !== ''"> · mes {{ mes }}</span>
            <span v-if="seccion === 'ayudas' && bonoOrdenId !== ''"> · bono #{{ bonoOrdenId }}</span>
            · {{ seccion === 'salud' ? 'Salud' : seccion === 'ayudas' ? 'Ayudas/bonos' : 'Aportes' }}
            · {{ totalFilas }} fila(s) en origen
          </p>
        </div>
      </header>
      <StatStrip v-if="statsCupo.length" :items="statsCupo" />
      <p class="muted"><strong>{{ totalesVista.etiqueta }}:</strong> {{ totalesVista.valor }}</p>

      <TableScroll v-if="seccion !== 'aportes' && filasSaludAyudas.length" class="table-wrap">
        <table class="data">
          <thead>
            <tr>
              <th>Fecha</th>
              <th>Concepto</th>
              <th>Monto</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(f, i) in filasSaludAyudas" :key="i">
              <td>{{ f.fecha ? fechaCorta(f.fecha) : '—' }}</td>
              <td>{{ f.concepto ?? '—' }}</td>
              <td>{{ f.importe_clp != null ? clp(f.importe_clp) : '—' }}</td>
            </tr>
          </tbody>
        </table>
      </TableScroll>

      <TableScroll v-else-if="seccion === 'aportes' && filasAportes.length" class="table-wrap">
        <table class="data">
          <thead>
            <tr>
              <th>Período</th>
              <th>Monto propio</th>
              <th>Estado</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="f in filasAportes" :key="f.periodo">
              <td>{{ f.periodo }}</td>
              <td>{{ f.monto_propio_clp != null ? clp(f.monto_propio_clp) : '—' }}</td>
              <td>{{ f.estado_cartola ?? '—' }}</td>
            </tr>
          </tbody>
        </table>
      </TableScroll>
      <p v-else class="muted">Sin filas para los filtros aplicados.</p>
      <p v-if="seccion === 'aportes' && aportesEstado === 'INTEGRACION_DESHABILITADA'" class="muted">
        Integración de aportes deshabilitada en este entorno (M07).
      </p>
    </section>
  </template>
</template>

<style scoped>
.row {
  display: flex;
  gap: 0.5rem;
  align-items: flex-start;
}
fieldset.field {
  border: none;
  padding: 0;
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
}
</style>