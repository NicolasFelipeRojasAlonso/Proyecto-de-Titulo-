<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { onMounted, ref } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import StatStrip from '../../components/StatStrip.vue'
import {
  fetchCartola,
  fetchCartolaAportes,
  fetchCartolaAyudas,
  fetchCartolaResumen,
  type CartolaAporteFila,
  type CartolaAyudaFila,
} from '../../api/reembolso'
import { consultarReporteSocio, descargarReporteSocio, solicitarCartolaSocio } from '../../api/reportes'
import { ApiError } from '../../api/client'
import StatusBadge from '../../components/StatusBadge.vue'
import type { Tono } from '../../types'
import { clp, fechaCorta } from '../../utils/formato'

const anioCartola = new Date().getFullYear()

const cargando = ref(true)
const error = ref('')
const anual = ref(150_000)
const utilizado = ref(0)
const disponible = ref(150_000)
const reservado = ref(0)
const movimientos = ref<
  {
    movimiento_id?: string
    fecha: string
    tipo: string
    medio: string
    referencia?: string
    monto: number
    saldo: number | null
    saldo_historico_etiqueta?: string | null
    recepcion?: string
  }[]
>([])

const aportesCargando = ref(true)
const aportesError = ref('')
const aportesIntegracion = ref<'DISPONIBLE' | 'INTEGRACION_DESHABILITADA' | 'DESCONOCIDO'>('DESCONOCIDO')
const filasAportes = ref<CartolaAporteFila[]>([])
const revisionAportes = ref<string | null>(null)
const revisionSaludExport = ref<string | null>(null)
const exportando = ref(false)
const exportEstado = ref('')
const ayudasCargando = ref(true)
const ayudasError = ref('')
const filasAyudas = ref<CartolaAyudaFila[]>([])

function etiquetaMontoAporte(fila: CartolaAporteFila): string {
  if (fila.estado_cartola === 'EN_REVISION' && fila.monto_ultimo_publicado_clp != null) {
    return `${clp(fila.monto_ultimo_publicado_clp)} (último publicado)`
  }
  if (fila.monto_propio_clp != null) return clp(fila.monto_propio_clp)
  return '—'
}

function tonoAporte(estado: CartolaAporteFila['estado_cartola']): Tono {
  if (estado === 'PUBLICADO') return 'naturaleza'
  if (estado === 'EN_REVISION') return 'energia'
  return 'neutral'
}

async function cargarAyudas() {
  ayudasCargando.value = true
  ayudasError.value = ''
  try {
    const res = await fetchCartolaAyudas(anioCartola)
    filasAyudas.value = res.data
  } catch {
    ayudasError.value = 'No fue posible cargar las ayudas acreditadas.'
  } finally {
    ayudasCargando.value = false
  }
}

async function cargarAportes(page = 1, revision?: string | null) {
  aportesCargando.value = true
  aportesError.value = ''
  try {
    const res = await fetchCartolaAportes({
      anio: anioCartola,
      page,
      per_page: 24,
      revision_cartola: revision ?? revisionAportes.value ?? undefined,
    })
    aportesIntegracion.value = res.meta.estado
    revisionAportes.value = res.meta.revision_cartola
    if (page === 1) {
      filasAportes.value = res.data
    } else {
      filasAportes.value = [...filasAportes.value, ...res.data]
    }
  } catch (e) {
    if (e instanceof ApiError && e.status === 503) {
      aportesIntegracion.value = 'INTEGRACION_DESHABILITADA'
      filasAportes.value = []
    } else if (e instanceof ApiError && e.status === 409 && e.code === 'CARTOLA_ACTUALIZADA') {
      await cargarAportes(1, null)
      return
    } else {
      aportesError.value = 'No fue posible cargar los aportes.'
    }
  } finally {
    aportesCargando.value = false
  }
}

async function esperarReporteListo(reporteId: string) {
  for (let intento = 0; intento < 40; intento += 1) {
    const st = await consultarReporteSocio(reporteId)
    exportEstado.value = st.data.estado_etiqueta
    if (st.data.resultado_codigo === 'CAMBIO_DATOS') {
      exportEstado.value = 'Los datos cambiaron; exporte de nuevo.'
      return
    }
    if (st.data.descarga_disponible) {
      await descargarReporteSocio(reporteId, `cartola-socio-${anioCartola}.xlsx`)
      exportEstado.value = 'Archivo descargado.'
      return
    }
    await new Promise((resolve) => setTimeout(resolve, 250))
  }
  exportEstado.value = 'La generación está tardando; intente más tarde.'
}

async function exportarExcel() {
  if (!revisionSaludExport.value) {
    exportEstado.value = 'No hay revisión de cartola para exportar.'
    return
  }
  exportando.value = true
  exportEstado.value = 'Solicitando exportación…'
  try {
    const secciones = ['salud'] as string[]
    const payload: {
      anio: number
      secciones: string[]
      revision_cartola: string
      revision_cartola_aportes?: string
    } = {
      anio: anioCartola,
      secciones,
      revision_cartola: revisionSaludExport.value,
    }
    if (aportesIntegracion.value === 'DISPONIBLE' && revisionAportes.value) {
      secciones.push('aportes')
      payload.revision_cartola_aportes = revisionAportes.value
    }
    const res = await solicitarCartolaSocio(
      payload,
      `cartola-export-${anioCartola}-${revisionSaludExport.value.slice(0, 8)}`,
    )
    await esperarReporteListo(res.data.reporte_id)
  } catch (e) {
    if (e instanceof ApiError && e.status === 409) {
      exportEstado.value = 'La cartola se actualizó; recargue la página e intente de nuevo.'
    } else if (e instanceof ApiError && e.status === 503) {
      exportEstado.value = 'Exportación no habilitada en este entorno.'
    } else {
      exportEstado.value = 'No fue posible exportar la cartola.'
    }
  } finally {
    exportando.value = false
  }
}

onMounted(async () => {
  try {
    const [data, resumen] = await Promise.all([
      fetchCartola(anioCartola),
      fetchCartolaResumen(anioCartola),
    ])
    revisionSaludExport.value = resumen.data.revision_cartola
    anual.value = data.anual
    utilizado.value = data.utilizado
    disponible.value = data.disponible
    reservado.value = data.reservado ?? 0
    movimientos.value = data.movimientos
  } catch {
    error.value = 'No fue posible cargar la cartola.'
  } finally {
    cargando.value = false
  }
  void cargarAportes(1)
  void cargarAyudas()
})

function etiquetaMedio(medio: string, referencia?: string) {
  if (referencia && referencia.length > 0) return `${medio} · ${referencia}`
  return medio
}
</script>

<template>
  <PageHeader descripcion="Cupo anual de salud y beneficios sociales del socio." />

  <p v-if="cargando" class="loading-state muted" role="status">Cargando cartola…</p>
  <p v-else-if="error" class="form-error" role="alert">{{ error }}</p>

  <template v-else>
    <StatStrip
      :items="[
        { label: 'Cupo anual salud', value: clp(anual) },
        { label: 'Reservado', value: clp(reservado) },
        { label: 'Consumo neto', value: clp(utilizado) },
        { label: 'Disponible', value: clp(disponible) },
      ]"
    />

    <div class="cartola-export panel" data-testid="cartola-export-panel">
      <button
        type="button"
        class="btn"
        data-testid="cartola-exportar-excel"
        :disabled="exportando || !revisionSaludExport"
        @click="exportarExcel"
      >
        Exportar Excel
      </button>
      <p v-if="exportEstado" class="muted" data-testid="cartola-export-estado">{{ exportEstado }}</p>
    </div>

    <div class="section-head" data-testid="cartola-salud-section"><h2>Movimientos salud</h2></div>
    <p v-if="movimientos.length === 0" class="muted">Aún no hay movimientos registrados en el año en curso.</p>

    <template v-else>
      <TableScroll class="table-wrap table-wrap--hero solo-tabla">
        <table class="data">
          <thead>
            <tr>
              <th>Fecha</th>
              <th>Concepto</th>
              <th>Medio / referencia</th>
              <th>Monto</th>
              <th>Saldo tras pago</th>
              <th>Recepción</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(movimiento, idx) in movimientos" :key="`${movimiento.fecha}-${idx}`">
              <td>{{ fechaCorta(movimiento.fecha) }}</td>
              <td>{{ movimiento.tipo }}</td>
              <td>{{ etiquetaMedio(movimiento.medio, movimiento.referencia) }}</td>
              <td>{{ clp(movimiento.monto) }}</td>
              <td>
                {{
                  movimiento.saldo_historico_etiqueta ??
                    (movimiento.saldo !== null ? clp(movimiento.saldo) : 'Saldo histórico no disponible')
                }}
              </td>
              <td>{{ movimiento.recepcion ?? '—' }}</td>
            </tr>
          </tbody>
        </table>
      </TableScroll>

      <div class="solo-tarjetas">
        <article v-for="(movimiento, idx) in movimientos" :key="`card-${idx}`" class="record">
          <header>
            <strong>{{ movimiento.tipo }}</strong>
            <span>{{ clp(movimiento.monto) }}</span>
          </header>
          <dl>
            <div>
              <dt>Fecha</dt>
              <dd>{{ fechaCorta(movimiento.fecha) }}</dd>
            </div>
            <div>
              <dt>Medio</dt>
              <dd>{{ etiquetaMedio(movimiento.medio, movimiento.referencia) }}</dd>
            </div>
            <div>
              <dt>Saldo tras pago</dt>
              <dd>
                {{
                  movimiento.saldo_historico_etiqueta ??
                    (movimiento.saldo !== null ? clp(movimiento.saldo) : 'Saldo histórico no disponible')
                }}
              </dd>
            </div>
            <div>
              <dt>Recepción</dt>
              <dd>{{ movimiento.recepcion ?? '—' }}</dd>
            </div>
          </dl>
        </article>
      </div>
    </template>

    <section class="cartola-aportes" data-testid="cartola-aportes-section">
      <div class="section-head"><h2>Aportes</h2></div>
      <p v-if="aportesCargando" class="loading-state muted" role="status">Cargando aportes…</p>
      <p v-else-if="aportesError" class="form-error" role="alert">{{ aportesError }}</p>
      <p
        v-else-if="aportesIntegracion === 'INTEGRACION_DESHABILITADA'"
        class="muted"
        data-testid="cartola-aportes-integracion-off"
      >
        La consulta de aportes no está habilitada en este entorno.
      </p>
      <p v-else-if="filasAportes.length === 0" class="muted" data-testid="cartola-aportes-vacio">
        No hay períodos de aportes para el año consultado.
      </p>
      <template v-else>
        <TableScroll class="table-wrap">
          <table class="data" data-testid="cartola-aportes-tabla">
            <thead>
              <tr>
                <th>Período</th>
                <th>Monto propio</th>
                <th>Estado</th>
                <th>Detalle individual</th>
                <th>Versión</th>
                <th>Publicado</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="fila in filasAportes"
                :key="fila.periodo"
                data-testid="cartola-aporte-fila"
              >
                <td>{{ fila.periodo }}</td>
                <td data-testid="cartola-aporte-monto">{{ etiquetaMontoAporte(fila) }}</td>
                <td>
                  <StatusBadge
                    :texto="fila.estado_etiqueta"
                    :tono="tonoAporte(fila.estado_cartola)"
                    data-testid="cartola-aporte-estado"
                  />
                </td>
                <td>{{ fila.estado_individual ?? '—' }}</td>
                <td>{{ fila.version_publicada ?? '—' }}</td>
                <td>{{ fila.publicado_at ? fechaCorta(fila.publicado_at) : '—' }}</td>
              </tr>
            </tbody>
          </table>
        </TableScroll>
      </template>
    </section>

    <div class="section-head"><h2>Ayudas (beneficios acreditados)</h2></div>
    <p v-if="ayudasCargando" class="loading-state muted" role="status">Cargando ayudas…</p>
    <p v-else-if="ayudasError" class="form-error" role="alert">{{ ayudasError }}</p>
    <TableScroll v-else class="table-wrap">
      <table class="data" data-testid="cartola-ayudas">
        <thead>
          <tr>
            <th>Concepto</th>
            <th>Folio</th>
            <th>Fecha</th>
            <th>Estado</th>
            <th>Monto</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="filasAyudas.length === 0">
            <td colspan="5" class="muted">Sin pagos acreditados en este año.</td>
          </tr>
          <tr v-for="fila in filasAyudas" :key="fila.movimiento_id" data-testid="cartola-ayuda-fila">
            <td>{{ fila.concepto }}</td>
            <td>{{ fila.folio_origen }}</td>
            <td>{{ fechaCorta(fila.fecha_efectiva) }}</td>
            <td><StatusBadge :texto="fila.estado_etiqueta" tono="naturaleza" /></td>
            <td>{{ clp(fila.importe_clp) }}</td>
          </tr>
        </tbody>
      </table>
    </TableScroll>
  </template>
</template>

<style scoped>
.note-proto {
  font-size: 0.875rem;
  margin-bottom: 0.75rem;
}
.cartola-aportes {
  margin-top: 1.25rem;
}
.cartola-export {
  padding: var(--space-4);
  margin: 0.75rem 0 1rem;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
}
</style>