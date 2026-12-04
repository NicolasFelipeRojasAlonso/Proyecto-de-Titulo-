<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { computed, onMounted, ref } from 'vue'
import { ApiError } from '../../api/client'
import AportesBasePeriodo from '../../components/AportesBasePeriodo.vue'
import AportesOperacionesFinancieras from '../../components/AportesOperacionesFinancieras.vue'
import PageHeader from '../../components/PageHeader.vue'
import StatStrip from '../../components/StatStrip.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import {
  MAX_NOMINA_BYTES,
  PERFIL_NOMINA_SYNTH,
  cargarImportacionNomina,
  claveIdempotenciaConfirmar,
  confirmarImportacionNomina,
  descartarImportacionNomina,
  claveIdempotenciaDescartar,
  claveIdempotenciaConciliar,
  reiniciarClaveIdempotenciaConciliar,
  confirmarConciliacionAporte,
  descargarDocumentoAporte,
  fetchDetalleConciliacion,
  fetchHistorialConciliaciones,
  fetchImportacionNomina,
  fetchListadoPeriodosAporte,
  fetchPeriodoAporte,
  previsualizarConciliacionAporte,
  validarImportacionNomina,
  type ConciliacionHistorialDetalle,
  type ConciliacionHistorialFila,
  type ConciliacionPrevisualizacion,
  type PeriodoAporteEstado,
  type FilaNomina,
  type ImportacionNominaDetalle,
  type ImportacionNominaResumen,
  type PeriodoAporteListadoFila,
  type FiltroEstadoConciliacion,
} from '../../api/aportes'
import type { Tono } from '../../types'
import { clp } from '../../utils/formato'

function periodoActual(): string {
  const ahora = new Date()
  const mes = String(ahora.getMonth() + 1).padStart(2, '0')
  return `${ahora.getFullYear()}-${mes}`
}

const periodo = ref(periodoActual())
const archivoNombre = ref('')
const archivoSeleccionado = ref<File | null>(null)
const inputArchivo = ref<HTMLInputElement | null>(null)

const importacionId = ref<number | null>(null)
const resumen = ref<ImportacionNominaResumen | null>(null)
const detalle = ref<ImportacionNominaDetalle | null>(null)
const pagina = ref(1)
const porPagina = 25

const subiendo = ref(false)
const validando = ref(false)
const confirmando = ref(false)
const previsualizandoConc = ref(false)
const confirmandoConc = ref(false)
const refrescando = ref(false)
const estadoPeriodo = ref<PeriodoAporteEstado | null>(null)
const vistaConciliacion = ref<ConciliacionPrevisualizacion | null>(null)
const mensajeExito = ref('')
const mensajeError = ref('')

const historialMes = ref(periodoActual())
const historialFilas = ref<ConciliacionHistorialFila[]>([])
const historialMeta = ref<{ current_page: number; last_page: number; total: number } | null>(null)
const historialPagina = ref(1)
const historialDetalle = ref<ConciliacionHistorialDetalle | null>(null)
const historialCargando = ref(false)
const historialDetalleCargando = ref(false)
const historialDescargaCargando = ref(false)
const historialDescargaError = ref('')
const historialError = ref('')

const listadoPeriodos = ref<PeriodoAporteListadoFila[]>([])
const listadoMeta = ref<{ current_page: number; last_page: number; total: number } | null>(null)
const listadoPagina = ref(1)
const listadoCargando = ref(false)
const listadoError = ref('')
const filtroDesde = ref('')
const filtroHasta = ref('')
const filtroEstado = ref<FiltroEstadoConciliacion>('')

const mesConsulta = ref<string | null>(null)
const estadoPeriodoConsulta = ref<PeriodoAporteEstado | null>(null)
const consultaCargando = ref(false)
const operacionesError = ref('')
const operacionesExito = ref('')

const motivoDescarte = ref('')
const motivoSustitucion = ref('')
const descartando = ref(false)

const modoSintetico = import.meta.env.DEV

function etiquetaEstado(estado: string, etiqueta?: string): string {
  if (etiqueta === 'Sustituida') return 'Sustituida'
  if (estado === 'DESCARTADA') return 'Descartada'
  if (estado === 'VALIDADA') return 'Nómina validada'
  if (estado === 'CARGADA') return 'Cargada'
  if (estado === 'CONFIRMADA') return 'Nómina confirmada · Pendiente de conciliación'
  return estado
}

function tonoEstado(estado: string, etiqueta?: string): Tono {
  if (estado === 'DESCARTADA') return 'neutral'
  if (etiqueta === 'Sustituida') return 'neutral'
  if (estado === 'VALIDADA') return 'agro'
  if (estado === 'CARGADA') return 'energia'
  if (estado === 'CONFIRMADA') return 'naturaleza'
  return 'neutral'
}

const statItems = computed(() => {
  const conteos = resumen.value?.conteos
  if (!conteos) return []
  return [
    { label: 'Filas leídas', value: String(conteos.total) },
    { label: 'Válidas', value: String(conteos.validas) },
    { label: 'Con error', value: String(conteos.errores) },
    { label: 'Excluidas', value: String(conteos.excluidas) },
    { label: 'Total CLP válido', value: clp(resumen.value?.totales.monto_clp ?? 0) },
  ]
})

const filasPagina = computed<FilaNomina[]>(() => detalle.value?.filas?.data ?? [])
const metaPagina = computed(() => detalle.value?.filas?.meta)

const puedeConfirmar = computed(() => {
  if (!resumen.value) return false
  if (resumen.value.estado !== 'VALIDADA') return false
  const c = resumen.value.conteos
  return (c.bloqueantes ?? 0) === 0 && (c.errores ?? 0) === 0 && (c.validas ?? 0) > 0
})

const puedeDescartar = computed(() => {
  if (!resumen.value) return false
  return resumen.value.estado === 'CARGADA' || resumen.value.estado === 'VALIDADA'
})

const importacionVigenteId = computed(() => estadoPeriodo.value?.importacion_vigente_id ?? null)

const puedeSustituir = computed(() => {
  if (!resumen.value || resumen.value.estado !== 'VALIDADA') return false
  if (!puedeConfirmar.value) return false
  const vigente = importacionVigenteId.value
  if (!vigente || vigente === importacionId.value) return false
  return (estadoPeriodo.value?.periodo_version_vigente ?? 0) > 0
})

const versionPeriodoEsperada = computed(
  () => resumen.value?.periodo_version_vigente ?? 0,
)

const resumenConfirmacion = computed(() => {
  if (!resumen.value || !puedeConfirmar.value) return null
  return {
    periodo: resumen.value.periodo,
    filas: resumen.value.conteos.validas,
    total: clp(resumen.value.totales.monto_clp ?? 0),
  }
})

const puedeConciliar = computed(() => {
  if (resumen.value?.estado !== 'CONFIRMADA') return false
  if (!estadoPeriodo.value) return true
  return estadoPeriodo.value.conciliacion_estado === 'PENDIENTE'
})

const totalesConciliacion = computed(() => {
  const v = vistaConciliacion.value
  if (!v) return null
  return {
    nomina: clp(v.total_nomina_clp),
    abono: clp(v.total_abono_clp),
    diferencia:
      v.diferencia_global_clp === null ? 'Pendiente de evidencia bancaria' : clp(v.diferencia_global_clp),
    resultado: v.resultado_propuesto.replace(/_/g, ' '),
  }
})

const incidenciasVisibles = computed(() =>
  filasPagina.value.flatMap((fila) =>
    (fila.incidencias ?? []).map((inc) => ({
      ...inc,
      fila_excel: fila.numero_fila,
      run: fila.run,
    })),
  ),
)

function limpiarMensajes() {
  mensajeExito.value = ''
  mensajeError.value = ''
}

function traducirError(err: unknown): string {
  if (err instanceof ApiError) {
    if (err.status === 403) {
      return 'Acceso denegado. Verifique su sesión de directorio o el entorno configurado.'
    }
    if (err.status === 409) {
      return err.message
    }
    if (err.status === 422) {
      return err.message
    }
    if (err.status === 401) {
      return 'Sesión expirada. Vuelva a iniciar sesión.'
    }
    return err.message
  }
  return 'Ocurrió un error inesperado.'
}

function onArchivo(event: Event) {
  limpiarMensajes()
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file) {
    archivoNombre.value = ''
    archivoSeleccionado.value = null
    return
  }
  if (!file.name.toLowerCase().endsWith('.xlsx')) {
    mensajeError.value = 'Solo se admiten archivos .xlsx.'
    return
  }
  if (file.size > MAX_NOMINA_BYTES) {
    mensajeError.value = 'El archivo supera el límite de 5 MiB.'
    return
  }
  archivoSeleccionado.value = file
  archivoNombre.value = file.name
}

async function refrescarDetalle(id: number) {
  refrescando.value = true
  try {
    detalle.value = await fetchImportacionNomina(id, pagina.value, porPagina)
    resumen.value = detalle.value
  } catch (err) {
    mensajeError.value = traducirError(err)
  } finally {
    refrescando.value = false
  }
}

async function enviarCarga() {
  if (!archivoSeleccionado.value) {
    mensajeError.value = 'Seleccione un archivo Excel.'
    return
  }
  if (!/^\d{4}-\d{2}$/.test(periodo.value)) {
    mensajeError.value = 'El período debe tener formato AAAA-MM.'
    return
  }

  limpiarMensajes()
  subiendo.value = true
  importacionId.value = null
  resumen.value = null
  detalle.value = null
  pagina.value = 1

  try {
    const cargada = await cargarImportacionNomina(periodo.value, archivoSeleccionado.value)
    importacionId.value = cargada.id
    resumen.value = cargada
    mensajeExito.value = `Lote #${cargada.id} cargado. Puede validar para ver el detalle de filas.`
  } catch (err) {
    mensajeError.value = traducirError(err)
  } finally {
    subiendo.value = false
  }
}

async function ejecutarValidacion() {
  if (importacionId.value === null) return
  limpiarMensajes()
  validando.value = true
  try {
    const validada = await validarImportacionNomina(importacionId.value)
    resumen.value = validada
  } catch (err) {
    mensajeError.value = traducirError(err)
  } finally {
    validando.value = false
  }

  await refrescarDetalle(importacionId.value)
  await refrescarPeriodo()
  if (resumen.value?.estado === 'VALIDADA') {
    mensajeExito.value = 'Nómina validada sin errores bloqueantes.'
  } else if (resumen.value?.estado === 'CARGADA' && (resumen.value.conteos.errores ?? 0) > 0) {
    mensajeError.value =
      'El lote permanece cargado: revise las incidencias bloqueantes antes de continuar.'
  }
}

async function refrescarPeriodo() {
  const mes = resumen.value?.periodo ?? periodo.value
  if (!mes) return
  try {
    estadoPeriodo.value = await fetchPeriodoAporte(mes)
    if (resumen.value) {
      resumen.value.periodo_version_vigente = estadoPeriodo.value.periodo_version_vigente
    }
  } catch {
    estadoPeriodo.value = null
  }
}

async function ejecutarPrevisualizarConciliacion() {
  limpiarMensajes()
  previsualizandoConc.value = true
  try {
    await refrescarPeriodo()
    const mes = resumen.value?.periodo ?? periodo.value
    const version = estadoPeriodo.value?.periodo_version_vigente ?? versionPeriodoEsperada.value
    vistaConciliacion.value = await previsualizarConciliacionAporte(mes, version)
    mensajeExito.value = 'Vista previa de conciliación generada.'
  } catch (err) {
    mensajeError.value = traducirError(err)
    vistaConciliacion.value = null
  } finally {
    previsualizandoConc.value = false
  }
}

async function ejecutarConfirmarConciliacion() {
  if (!vistaConciliacion.value) {
    mensajeError.value = 'Primero previsualice la conciliación.'
    return
  }
  limpiarMensajes()
  confirmandoConc.value = true
  const mes = resumen.value?.periodo ?? periodo.value
  const huella = vistaConciliacion.value.huella
  const clave = claveIdempotenciaConciliar(mes, huella)
  try {
    const version =
      estadoPeriodo.value?.periodo_version_vigente ?? vistaConciliacion.value.version_origen
    const confirmada = await confirmarConciliacionAporte(mes, version, huella, clave)
    reiniciarClaveIdempotenciaConciliar(mes, huella)
    vistaConciliacion.value = { ...vistaConciliacion.value, ...confirmada, resultado_propuesto: confirmada.estado }
    mensajeExito.value = `Conciliación confirmada · ${confirmada.estado.replace(/_/g, ' ')}`
    await refrescarPeriodo()
  } catch (err) {
    if (err instanceof ApiError && err.status === 409) {
      mensajeError.value = `${err.message} Actualice la vista previa antes de confirmar.`
      vistaConciliacion.value = null
      await refrescarPeriodo()
    } else {
      mensajeError.value = traducirError(err)
    }
  } finally {
    confirmandoConc.value = false
  }
}

async function ejecutarConfirmacion() {
  if (importacionId.value === null || !resumen.value) return
  limpiarMensajes()
  confirmando.value = true
  const clave = claveIdempotenciaConfirmar(importacionId.value)
  try {
    const confirmada = await confirmarImportacionNomina(
      importacionId.value,
      versionPeriodoEsperada.value,
      clave,
    )
    resumen.value = {
      ...resumen.value,
      estado: confirmada.estado,
      confirmado_at: confirmada.confirmado_at,
      periodo_version_vigente: confirmada.periodo_version_vigente,
    }
    mensajeExito.value = 'Nómina confirmada · Pendiente de conciliación'
    await refrescarDetalle(importacionId.value)
    await refrescarPeriodo()
  } catch (err) {
    if (err instanceof ApiError && err.status === 409) {
      mensajeError.value = `${err.message} Revise la versión vigente del período.`
      await refrescarDetalle(importacionId.value)
      await refrescarPeriodo()
    } else {
      mensajeError.value = traducirError(err)
    }
  } finally {
    confirmando.value = false
  }
}

async function ejecutarDescarte() {
  if (importacionId.value === null) return
  if (!motivoDescarte.value.trim()) {
    mensajeError.value = 'Indique el motivo del descarte.'
    return
  }
  limpiarMensajes()
  descartando.value = true
  const clave = claveIdempotenciaDescartar(importacionId.value)
  try {
    const descartada = await descartarImportacionNomina(importacionId.value, motivoDescarte.value.trim(), clave)
    resumen.value = { ...resumen.value!, ...descartada, estado: 'DESCARTADA' }
    mensajeExito.value = 'Borrador descartado.'
    await refrescarDetalle(importacionId.value)
  } catch (err) {
    mensajeError.value = traducirError(err)
  } finally {
    descartando.value = false
  }
}

async function ejecutarConfirmacionSustitucion() {
  if (importacionId.value === null || !resumen.value || importacionVigenteId.value === null) return
  if (!motivoSustitucion.value.trim()) {
    mensajeError.value = 'Indique la causal de sustitución.'
    return
  }
  limpiarMensajes()
  confirmando.value = true
  await refrescarPeriodo()
  const clave = claveIdempotenciaConfirmar(importacionId.value)
  try {
    const version = estadoPeriodo.value?.periodo_version_vigente ?? versionPeriodoEsperada.value
    const confirmada = await confirmarImportacionNomina(importacionId.value, version, clave, {
      reemplaza_importacion_id: importacionVigenteId.value,
      motivo: motivoSustitucion.value.trim(),
    })
    resumen.value = {
      ...resumen.value,
      estado: confirmada.estado,
      confirmado_at: confirmada.confirmado_at,
      periodo_version_vigente: confirmada.periodo_version_vigente,
    }
    mensajeExito.value = 'Nómina sustituta confirmada · snapshot pendiente de conciliación'
    await refrescarDetalle(importacionId.value)
    await refrescarPeriodo()
    await cargarListadoPeriodos(listadoPagina.value)
  } catch (err) {
    if (err instanceof ApiError && err.status === 409) {
      mensajeError.value = `${err.message} Actualice el período y verifique el lote vigente (#${importacionVigenteId.value}).`
      await refrescarPeriodo()
    } else {
      mensajeError.value = traducirError(err)
    }
  } finally {
    confirmando.value = false
  }
}

async function irPagina(siguiente: number) {
  if (importacionId.value === null) return
  pagina.value = siguiente
  await refrescarDetalle(importacionId.value)
}

const mesHistorialEfectivo = computed(
  () => historialMes.value || mesConsulta.value || periodo.value,
)

function etiquetaEstadoConciliacion(estado: string | null, snapshot: boolean): string {
  if (!snapshot || !estado) return 'Sin snapshot vigente'
  return estado.replace(/_/g, ' ')
}

function rotuloDiferenciaGlobal(valor: number | null | undefined): string {
  if (valor === null || valor === undefined) return '—'
  return clp(valor)
}

function irAImportar() {
  document.getElementById('aportes-importar-panel')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

async function cargarListadoPeriodos(page = listadoPagina.value) {
  listadoError.value = ''
  listadoCargando.value = true
  try {
    const resp = await fetchListadoPeriodosAporte({
      periodo_desde: filtroDesde.value || undefined,
      periodo_hasta: filtroHasta.value || undefined,
      estado: filtroEstado.value || undefined,
      page,
      per_page: 20,
    })
    listadoPeriodos.value = resp.data
    listadoMeta.value = resp.meta
    listadoPagina.value = resp.meta.current_page
  } catch (err) {
    listadoPeriodos.value = []
    listadoMeta.value = null
    listadoError.value = traducirError(err)
  } finally {
    listadoCargando.value = false
  }
}

function onOperacionesActualizado(estado: PeriodoAporteEstado) {
  estadoPeriodoConsulta.value = estado
  if (mesConsulta.value) {
    void cargarHistorialConciliacion(historialPagina.value)
  }
}

function onBaseVistaInvalidada() {
  vistaConciliacion.value = null
}

function onOperacionesError(mensaje: string) {
  operacionesError.value = mensaje
  operacionesExito.value = ''
}

function onOperacionesExito(mensaje: string) {
  operacionesExito.value = mensaje
  operacionesError.value = ''
}

async function cargarEstadoPeriodoConsulta() {
  if (!mesConsulta.value) {
    estadoPeriodoConsulta.value = null
    return
  }
  consultaCargando.value = true
  try {
    estadoPeriodoConsulta.value = await fetchPeriodoAporte(mesConsulta.value)
  } catch (err) {
    estadoPeriodoConsulta.value = null
    listadoError.value = traducirError(err)
  } finally {
    consultaCargando.value = false
  }
}

async function abrirPeriodoConsulta(mes: string) {
  mesConsulta.value = mes
  historialMes.value = mes
  historialDetalle.value = null
  operacionesError.value = ''
  operacionesExito.value = ''
  await Promise.all([cargarEstadoPeriodoConsulta(), cargarHistorialConciliacion(1)])
}

onMounted(() => {
  void cargarListadoPeriodos(1)
})

async function cargarHistorialConciliacion(page = historialPagina.value) {
  historialError.value = ''
  historialCargando.value = true
  historialDetalle.value = null
  try {
    const resp = await fetchHistorialConciliaciones(mesHistorialEfectivo.value, page, 8)
    historialFilas.value = resp.data
    historialMeta.value = resp.meta
    historialPagina.value = resp.meta.current_page
  } catch (err) {
    historialFilas.value = []
    historialMeta.value = null
    historialError.value = traducirError(err)
  } finally {
    historialCargando.value = false
  }
}

async function abrirVersionHistorial(version: number) {
  historialError.value = ''
  historialDescargaError.value = ''
  historialDetalleCargando.value = true
  try {
    historialDetalle.value = await fetchDetalleConciliacion(mesHistorialEfectivo.value, version)
  } catch (err) {
    historialDetalle.value = null
    historialError.value = traducirError(err)
  } finally {
    historialDetalleCargando.value = false
  }
}

async function descargarRespaldoHistorial() {
  const doc = historialDetalle.value?.respaldo_nomina
  if (!doc) return
  historialDescargaError.value = ''
  historialDescargaCargando.value = true
  try {
    await descargarDocumentoAporte(doc.documento_id, doc.tipo)
  } catch (err) {
    historialDescargaError.value =
      err instanceof ApiError ? err.message : 'No se pudo descargar el respaldo. Intente de nuevo.'
  } finally {
    historialDescargaCargando.value = false
  }
}

const historialFinDescargaId = ref<number | null>(null)

async function descargarComprobanteFinancieroHistorial(
  doc: ConciliacionHistorialDetalle['respaldos_financieros'][number],
) {
  historialDescargaError.value = ''
  historialFinDescargaId.value = doc.documento_id
  try {
    await descargarDocumentoAporte(doc.documento_id, doc.tipo)
  } catch (err) {
    historialDescargaError.value =
      err instanceof ApiError ? err.message : 'No se pudo descargar el comprobante. Intente de nuevo.'
  } finally {
    historialFinDescargaId.value = null
  }
}

function rotuloCambio(fila: ConciliacionHistorialFila): string {
  if (fila.version_anterior == null) return 'Versión inicial'
  return `Reemplaza v${fila.version_anterior}`
}
</script>

<template>
  <PageHeader
    descripcion="Carga, validación y confirmación de nómina RR.HH. (código 47), con previsualización y confirmación de conciliación cuando el período lo permite."
  />

  <p v-if="modoSintetico" class="note">
    Entorno de desarrollo: perfil <strong>{{ PERFIL_NOMINA_SYNTH.codigo }}</strong> v{{ PERFIL_NOMINA_SYNTH.version }}.
  </p>

  <div class="section-head">
    <h2>Períodos de aporte</h2>
  </div>
  <section class="panel" data-testid="aportes-periodos-panel">
    <div class="panel__body stack">
      <div class="actions" style="flex-wrap: wrap; gap: 0.75rem">
        <label class="field">
          <span>Desde (AAAA-MM)</span>
          <input v-model="filtroDesde" type="month" data-testid="aportes-filtro-desde" />
        </label>
        <label class="field">
          <span>Hasta (AAAA-MM)</span>
          <input v-model="filtroHasta" type="month" data-testid="aportes-filtro-hasta" />
        </label>
        <label class="field">
          <span>Estado vigente</span>
          <select v-model="filtroEstado" data-testid="aportes-filtro-estado">
            <option value="">Todos los estados</option>
            <option value="PENDIENTE">Pendiente</option>
            <option value="CONCILIADA">Conciliada</option>
            <option value="CON_DIFERENCIAS">Con diferencias</option>
            <option value="REGULARIZADA">Regularizada</option>
          </select>
        </label>
        <button
          type="button"
          class="btn btn-secondary"
          data-testid="aportes-filtrar"
          :disabled="listadoCargando"
          @click="cargarListadoPeriodos(1)"
        >
          {{ listadoCargando ? 'Filtrando…' : 'Filtrar' }}
        </button>
      </div>
      <p v-if="listadoError" class="form-error" role="alert">{{ listadoError }}</p>
      <p
        v-else-if="!listadoCargando && listadoMeta && listadoPeriodos.length === 0"
        class="muted"
        data-testid="aportes-periodos-vacio"
      >
        No hay períodos para los filtros seleccionados.
        <button type="button" class="btn btn-primary btn-sm" style="margin-left: 0.5rem" @click="irAImportar">
          Importar Excel
        </button>
      </p>
      <template v-if="listadoPeriodos.length">
        <TableScroll acciones-fijas class="table-wrap table-wrap--hero">
          <table class="data">
            <thead>
              <tr>
                <th>Período</th>
                <th>Total planilla</th>
                <th>Abono</th>
                <th>Directos</th>
                <th>Diferencia</th>
                <th>Resultado</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="fila in listadoPeriodos" :key="fila.periodo" data-testid="aportes-periodo-fila">
                <td>{{ fila.periodo }}</td>
                <td>{{ fila.snapshot_disponible && fila.total_nomina_clp != null ? clp(fila.total_nomina_clp) : '—' }}</td>
                <td>{{ fila.snapshot_disponible && fila.total_abono_clp != null ? clp(fila.total_abono_clp) : '—' }}</td>
                <td>
                  {{
                    fila.snapshot_disponible && fila.total_directos_clp != null
                      ? clp(fila.total_directos_clp)
                      : '—'
                  }}
                </td>
                <td>{{ fila.snapshot_disponible ? rotuloDiferenciaGlobal(fila.diferencia_global_clp) : '—' }}</td>
                <td>{{ etiquetaEstadoConciliacion(fila.estado, fila.snapshot_disponible) }}</td>
                <td>
                  <button
                    type="button"
                    class="btn btn-secondary btn-sm"
                    data-testid="aportes-periodo-abrir"
                    @click="abrirPeriodoConsulta(fila.periodo)"
                  >
                    Abrir
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </TableScroll>
        <div v-if="listadoMeta && listadoMeta.last_page > 1" class="pagination" role="group" aria-label="Páginas de períodos">
          <button
            type="button"
            class="btn btn-secondary btn-sm"
            :disabled="listadoCargando || listadoPagina <= 1"
            @click="cargarListadoPeriodos(listadoPagina - 1)"
          >
            Anterior
          </button>
          <button
            type="button"
            class="btn btn-secondary btn-sm"
            :disabled="listadoCargando || listadoPagina >= listadoMeta.last_page"
            @click="cargarListadoPeriodos(listadoPagina + 1)"
          >
            Siguiente
          </button>
        </div>
      </template>
    </div>
  </section>

  <section
    v-if="mesConsulta"
    class="panel"
    style="margin-top: 0.75rem"
    data-testid="aportes-periodo-consulta"
  >
    <div class="panel__body stack">
      <h3 class="panel__title">Período consultado: {{ mesConsulta }}</h3>
      <p v-if="consultaCargando" class="loading-state muted" role="status">Cargando resumen del período…</p>
      <template v-else-if="estadoPeriodoConsulta">
        <p class="muted">
          Versión vigente v{{ estadoPeriodoConsulta.periodo_version_vigente }}
          <span v-if="estadoPeriodoConsulta.conciliacion_estado">
            · {{ estadoPeriodoConsulta.conciliacion_estado.replace(/_/g, ' ') }}
          </span>
        </p>
        <p v-if="estadoPeriodoConsulta.total_nomina_clp != null" class="note">
          Nómina {{ clp(estadoPeriodoConsulta.total_nomina_clp) }}
          <span v-if="estadoPeriodoConsulta.total_abono_clp != null">
            · Abono {{ clp(estadoPeriodoConsulta.total_abono_clp) }}
          </span>
        </p>
        <p v-if="operacionesError" class="form-error" role="alert">{{ operacionesError }}</p>
        <p v-if="operacionesExito" class="note" role="status">{{ operacionesExito }}</p>
        <AportesBasePeriodo
          :mes="mesConsulta"
          :estado="estadoPeriodoConsulta"
          @actualizado="onOperacionesActualizado"
          @error="onOperacionesError"
          @exito="onOperacionesExito"
          @vista-invalidada="onBaseVistaInvalidada"
        />
        <AportesOperacionesFinancieras
          :mes="mesConsulta"
          :estado="estadoPeriodoConsulta"
          @actualizado="onOperacionesActualizado"
          @error="onOperacionesError"
          @exito="onOperacionesExito"
        />
      </template>
    </div>
  </section>

  <div class="section-head">
    <h2>Historial de conciliación</h2>
    <p v-if="mesConsulta" class="muted">Mostrando historial de {{ mesConsulta }}</p>
  </div>
  <section class="panel" data-testid="aportes-historial-panel">
    <div class="panel__body stack">
      <label class="field">
        <span>Período a consultar (AAAA-MM)</span>
        <input v-model="historialMes" type="month" data-testid="aportes-historial-mes" />
      </label>
      <div class="actions">
        <button
          class="btn btn-secondary"
          type="button"
          data-testid="aportes-historial-cargar"
          :disabled="historialCargando"
          @click="cargarHistorialConciliacion(1)"
        >
          {{ historialCargando ? 'Cargando historial…' : 'Ver historial' }}
        </button>
      </div>
      <p v-if="historialError" class="form-error" role="alert">{{ historialError }}</p>
      <p
        v-else-if="!historialCargando && historialMeta && historialFilas.length === 0"
        class="muted"
        data-testid="aportes-historial-vacio"
      >
        No hay versiones registradas para este período.
      </p>
      <template v-if="historialFilas.length">
        <TableScroll acciones-fijas class="table-wrap table-wrap--hero">
          <table class="data">
            <thead>
              <tr>
                <th>Versión</th>
                <th>Estado</th>
                <th>Nómina</th>
                <th>Abono</th>
                <th>Directos</th>
                <th>Evaluación</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="fila in historialFilas" :key="fila.version">
                <td>
                  v{{ fila.version }}
                  <span v-if="fila.es_vigente" class="note">· vigente</span>
                </td>
                <td>{{ fila.estado.replace(/_/g, ' ') }}</td>
                <td>{{ clp(fila.total_nomina_clp) }}</td>
                <td>{{ clp(fila.total_abono_clp) }}</td>
                <td>{{ clp(fila.total_directos_clp) }}</td>
                <td>{{ fila.evaluacion_individual }}</td>
                <td>
                  <button
                    type="button"
                    class="btn btn-secondary btn-sm"
                    :disabled="historialDetalleCargando"
                    @click="abrirVersionHistorial(fila.version)"
                  >
                    Abrir
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </TableScroll>
        <div v-if="historialMeta && historialMeta.last_page > 1" class="pagination" role="group" aria-label="Páginas del historial">
          <button
            type="button"
            class="btn btn-secondary btn-sm"
            :disabled="historialCargando || historialPagina <= 1"
            @click="cargarHistorialConciliacion(historialPagina - 1)"
          >
            Anterior
          </button>
          <button
            type="button"
            class="btn btn-secondary btn-sm"
            :disabled="historialCargando || historialPagina >= historialMeta.last_page"
            @click="cargarHistorialConciliacion(historialPagina + 1)"
          >
            Siguiente
          </button>
        </div>
      </template>
      <section v-if="historialDetalle" class="panel" style="margin-top: 0.5rem" data-testid="aportes-historial-detalle">
        <div class="panel__body stack">
          <h3 class="panel__title">
            Versión {{ historialDetalle.version }}
            <span v-if="historialDetalle.es_vigente">(vigente)</span>
          </h3>
          <p class="muted">
            {{ rotuloCambio(historialDetalle) }} · Estado {{ historialDetalle.estado.replace(/_/g, ' ') }} ·
            Directos {{ clp(historialDetalle.total_directos_clp) }}
          </p>
          <div v-if="historialDetalle.respaldo_nomina" class="actions">
            <button
              type="button"
              class="btn btn-secondary"
              data-testid="aportes-historial-descargar"
              :disabled="historialDescargaCargando"
              @click="descargarRespaldoHistorial"
            >
              {{ historialDescargaCargando ? 'Descargando…' : 'Descargar respaldo nómina' }}
            </button>
            <span class="muted">{{ historialDetalle.respaldo_nomina.nombre }}</span>
          </div>
          <ul
            v-if="historialDetalle.respaldos_financieros?.length"
            class="muted stack"
            data-testid="aportes-historial-comprobantes"
          >
            <li v-for="doc in historialDetalle.respaldos_financieros" :key="`${doc.tipo}-${doc.documento_id}`">
              <button
                type="button"
                class="btn btn-secondary btn-sm"
                data-testid="aportes-historial-descargar-comprobante"
                :disabled="historialFinDescargaId === doc.documento_id"
                @click="descargarComprobanteFinancieroHistorial(doc)"
              >
                {{
                  historialFinDescargaId === doc.documento_id
                    ? 'Descargando…'
                    : `Descargar ${doc.tipo.replace('COMPROBANTE_', '').toLowerCase()}`
                }}
              </button>
              <span class="muted">{{ doc.nombre }}</span>
            </li>
          </ul>
          <p v-if="historialDescargaError" class="note note--error">{{ historialDescargaError }}</p>
          <p v-if="historialDetalle.evaluacion_individual === 'pendiente'" class="note">
            Evaluación individual pendiente en esta versión (sin recálculo en consulta).
          </p>
          <template v-else-if="historialDetalle.socios.length">
            <TableScroll class="table-wrap table-wrap--hero">
              <table class="data">
                <thead>
                  <tr>
                    <th>RUN</th>
                    <th>Esperado</th>
                    <th>Retenido</th>
                    <th>Directo neto</th>
                    <th>Brecha</th>
                    <th>Estado</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="s in historialDetalle.socios" :key="s.socio_id">
                    <td>{{ s.run ?? '—' }}</td>
                    <td>{{ s.esperado_clp != null ? clp(s.esperado_clp) : '—' }}</td>
                    <td>{{ clp(s.retenido_clp) }}</td>
                    <td>{{ clp(s.pago_directo_neto_clp) }}</td>
                    <td>{{ s.brecha_clp != null ? clp(s.brecha_clp) : '—' }}</td>
                    <td>{{ s.estado }}</td>
                  </tr>
                </tbody>
              </table>
            </TableScroll>
          </template>
          <template v-if="historialDetalle.abonos.length">
            <h4 class="panel__title">Abonos en el snapshot</h4>
            <ul class="muted" data-testid="aportes-historial-abonos">
              <li v-for="a in historialDetalle.abonos" :key="a.id">
                #{{ a.id }} · {{ a.tipo }} · {{ clp(a.monto_clp) }}
                <span v-if="a.corrige_id" data-testid="aportes-historial-vinculo-reverso">
                  — vinculado al original #{{ a.corrige_id }}
                </span>
              </li>
            </ul>
          </template>
          <template v-if="historialDetalle.regularizaciones.length">
            <h4 class="panel__title">Regularizaciones en el snapshot</h4>
            <ul class="muted" data-testid="aportes-historial-regularizaciones">
              <li v-for="r in historialDetalle.regularizaciones" :key="r.id">
                #{{ r.id }} · {{ r.tipo }} · {{ clp(r.monto_clp) }}
                <span v-if="r.corrige_id" data-testid="aportes-historial-vinculo-reverso">
                  — vinculado al original #{{ r.corrige_id }}
                </span>
                <span v-if="r.motivo"> — {{ r.motivo }}</span>
              </li>
            </ul>
          </template>
        </div>
      </section>
    </div>
  </section>

  <div class="section-head">
    <h2>Importar nómina</h2>
  </div>
  <section id="aportes-importar-panel" class="panel">
    <div class="panel__body stack">
      <label class="field">
        <span>Período de aporte (AAAA-MM)</span>
        <input v-model="periodo" type="month" data-testid="aportes-import-periodo" />
      </label>
      <p class="muted">Archivo Excel (.xlsx) de hasta 5 MiB con descuentos código 47.</p>
      <div class="actions">
        <button class="btn btn-secondary" type="button" @click="inputArchivo?.click()">
          Seleccionar Excel
        </button>
        <input
          ref="inputArchivo"
          class="sr-only"
          type="file"
          accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
          @change="onArchivo"
        />
        <button
          class="btn btn-primary"
          type="button"
          :disabled="subiendo || !archivoSeleccionado"
          @click="enviarCarga"
        >
          {{ subiendo ? 'Cargando…' : 'Cargar nómina' }}
        </button>
      </div>
      <p v-if="archivoNombre" class="note" role="status">Archivo: {{ archivoNombre }}</p>
      <p v-if="mensajeError" class="form-error" role="alert">{{ mensajeError }}</p>
      <p v-if="mensajeExito" class="note" role="status">{{ mensajeExito }}</p>
    </div>
  </section>

  <template v-if="resumen">
    <div class="section-head">
      <h2>Vista previa del lote</h2>
      <p v-if="importacionId !== null" class="muted">Importación #{{ importacionId }}</p>
    </div>

    <p style="margin: 0 0 0.65rem">
      <StatusBadge
        :texto="etiquetaEstado(resumen.estado, resumen.etiqueta_estado)"
        :tono="tonoEstado(resumen.estado, resumen.etiqueta_estado)"
      />
      <span v-if="resumen.estado === 'CARGADA' && resumen.conteos.errores > 0" class="muted" style="margin-left: 0.5rem">
        Con errores bloqueantes — no es «Confirmada».
      </span>
    </p>

    <StatStrip v-if="statItems.length" :items="statItems" />

    <section v-if="resumenConfirmacion" class="panel" style="margin: 0.75rem 0">
      <div class="panel__body stack">
        <h3 class="panel__title">Confirmar nómina</h3>
        <p class="muted">
          Período <strong>{{ resumenConfirmacion.periodo }}</strong> ·
          {{ resumenConfirmacion.filas }} fila(s) válida(s) · Total {{ resumenConfirmacion.total }}.
        </p>
        <p class="muted">Versión del período esperada: {{ versionPeriodoEsperada }}.</p>
        <button
          v-if="!puedeSustituir"
          class="btn btn-primary"
          type="button"
          :disabled="confirmando || refrescando"
          @click="ejecutarConfirmacion"
        >
          {{ confirmando ? 'Confirmando…' : 'Confirmar nómina' }}
        </button>
      </div>
    </section>

    <section v-if="puedeSustituir" class="panel" style="margin: 0.75rem 0" data-testid="aportes-sustitucion-panel">
      <div class="panel__body stack">
        <h3 class="panel__title">Confirmar como sustitución</h3>
        <p class="muted">
          Reemplaza el lote vigente <strong>#{{ importacionVigenteId }}</strong> en el período
          <strong>{{ resumen?.periodo }}</strong> (versión esperada
          {{ estadoPeriodo?.periodo_version_vigente ?? versionPeriodoEsperada }}).
        </p>
        <label class="field">
          <span>Causal de sustitución</span>
          <input v-model="motivoSustitucion" type="text" data-testid="aportes-motivo-sustitucion" />
        </label>
        <button
          class="btn btn-primary"
          type="button"
          data-testid="aportes-confirmar-sustitucion"
          :disabled="confirmando || refrescando"
          @click="ejecutarConfirmacionSustitucion"
        >
          {{ confirmando ? 'Confirmando…' : 'Confirmar como sustitución' }}
        </button>
      </div>
    </section>

    <section v-if="puedeDescartar" class="panel" style="margin: 0.75rem 0" data-testid="aportes-descarte-panel">
      <div class="panel__body stack">
        <h3 class="panel__title">Descartar borrador</h3>
        <label class="field">
          <span>Motivo</span>
          <input v-model="motivoDescarte" type="text" data-testid="aportes-motivo-descarte" />
        </label>
        <button
          class="btn btn-secondary"
          type="button"
          data-testid="aportes-descartar"
          :disabled="descartando || refrescando"
          @click="ejecutarDescarte"
        >
          {{ descartando ? 'Descartando…' : 'Descartar borrador' }}
        </button>
      </div>
    </section>

    <section v-if="resumen.estado === 'CONFIRMADA' && puedeConciliar" class="panel" style="margin: 0.75rem 0">
      <div class="panel__body stack">
        <h3 class="panel__title">Conciliación del período</h3>
        <p class="muted">
          Versión vigente: {{ estadoPeriodo?.periodo_version_vigente ?? versionPeriodoEsperada }} ·
          Nómina {{ estadoPeriodo?.total_nomina_clp != null ? clp(estadoPeriodo.total_nomina_clp) : '—' }} ·
          Abono {{ estadoPeriodo?.total_abono_clp != null ? clp(estadoPeriodo.total_abono_clp) : '—' }}.
        </p>
        <div class="actions">
          <button
            class="btn btn-secondary"
            type="button"
            :disabled="previsualizandoConc || confirmandoConc"
            @click="ejecutarPrevisualizarConciliacion"
          >
            {{ previsualizandoConc ? 'Calculando…' : 'Previsualizar conciliación' }}
          </button>
          <button
            class="btn btn-primary"
            type="button"
            :disabled="!vistaConciliacion || confirmandoConc || previsualizandoConc"
            @click="ejecutarConfirmarConciliacion"
          >
            {{ confirmandoConc ? 'Confirmando…' : 'Confirmar conciliación' }}
          </button>
        </div>
        <template v-if="vistaConciliacion && totalesConciliacion">
          <p class="note" role="status">
            Resultado propuesto: <strong>{{ totalesConciliacion.resultado }}</strong> ·
            Diferencia global: {{ totalesConciliacion.diferencia }}
          </p>
          <TableScroll class="table-wrap table-wrap--hero">
            <table class="data">
              <thead>
                <tr>
                  <th>RUN</th>
                  <th>Esperado</th>
                  <th>Retenido</th>
                  <th>Brecha</th>
                  <th>Estado</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="fila in vistaConciliacion.socios" :key="fila.socio_id">
                  <td>{{ fila.run ?? '—' }}</td>
                  <td>{{ fila.esperado_clp != null ? clp(fila.esperado_clp) : '—' }}</td>
                  <td>{{ clp(fila.retenido_clp) }}</td>
                  <td>{{ fila.brecha_clp != null ? clp(fila.brecha_clp) : '—' }}</td>
                  <td>{{ fila.etiqueta }}</td>
                </tr>
              </tbody>
            </table>
          </TableScroll>
        </template>
      </div>
    </section>

    <template v-if="importacionId !== null">
      <div class="actions" style="margin: 0.75rem 0">
        <button
          v-if="resumen.estado !== 'CONFIRMADA' && resumen.estado !== 'DESCARTADA'"
          class="btn btn-primary"
          type="button"
          :disabled="validando || refrescando"
          @click="ejecutarValidacion"
        >
          {{ validando ? 'Validando…' : 'Validar nómina' }}
        </button>
        <button
          class="btn btn-secondary"
          type="button"
          :disabled="refrescando"
          @click="refrescarDetalle(importacionId)"
        >
          {{ refrescando ? 'Actualizando…' : 'Actualizar detalle' }}
        </button>
      </div>
    </template>
  </template>

  <template v-if="detalle?.filas">
    <div class="section-head">
      <h2>Filas procesadas</h2>
    </div>
    <div v-if="metaPagina" class="muted" style="margin-bottom: 0.5rem">
      Página {{ metaPagina.current_page }} de {{ metaPagina.last_page }} ({{ metaPagina.total }} filas)
    </div>
    <TableScroll class="table-wrap table-wrap--hero">
      <table class="data">
        <thead>
          <tr>
            <th>Fila</th>
            <th>RUN</th>
            <th>Nombre</th>
            <th>Monto</th>
            <th>Fecha</th>
            <th>Estado</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="fila in filasPagina" :key="fila.id">
            <td>{{ fila.numero_fila }}</td>
            <td>{{ fila.run ?? '—' }}</td>
            <td>{{ [fila.nombre, fila.apellido].filter(Boolean).join(' ') || '—' }}</td>
            <td>{{ fila.monto_clp != null ? clp(fila.monto_clp) : '—' }}</td>
            <td>{{ fila.fecha_pago ?? '—' }}</td>
            <td>{{ fila.estado_fila }}</td>
          </tr>
        </tbody>
      </table>
    </TableScroll>
    <div v-if="metaPagina && metaPagina.last_page > 1" class="actions" style="margin-top: 0.5rem">
      <button
        type="button"
        class="btn btn-secondary btn-sm"
        :disabled="metaPagina.current_page <= 1 || refrescando"
        @click="irPagina(metaPagina.current_page - 1)"
      >
        Anterior
      </button>
      <button
        type="button"
        class="btn btn-secondary btn-sm"
        :disabled="metaPagina.current_page >= metaPagina.last_page || refrescando"
        @click="irPagina(metaPagina.current_page + 1)"
      >
        Siguiente
      </button>
    </div>

    <template v-if="incidenciasVisibles.length">
      <div class="section-head">
        <h2>Incidencias</h2>
      </div>
      <TableScroll class="table-wrap table-wrap--hero">
        <table class="data">
          <thead>
            <tr>
              <th>Hoja</th>
              <th>Fila</th>
              <th>Columna</th>
              <th>Código</th>
              <th>Motivo</th>
              <th>Bloqueante</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(inc, idx) in incidenciasVisibles" :key="`${inc.fila}-${inc.codigo}-${idx}`">
              <td>{{ inc.hoja }}</td>
              <td>{{ inc.fila_excel || inc.fila }}</td>
              <td>{{ inc.columna }}</td>
              <td>{{ inc.codigo }}</td>
              <td>{{ inc.motivo }}</td>
              <td>{{ inc.bloqueante ? 'Sí' : 'No' }}</td>
            </tr>
          </tbody>
        </table>
      </TableScroll>
    </template>
  </template>
</template>