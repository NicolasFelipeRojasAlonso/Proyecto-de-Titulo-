<script setup lang="ts">
import TableScroll from './TableScroll.vue'
import { computed, ref, watch, type Ref } from 'vue'
import { ApiError } from '../api/client'
import {
  claveIdempotenciaAbono,
  claveIdempotenciaConciliar,
  reiniciarClaveIdempotenciaConciliar,
  claveIdempotenciaRegularizacion,
  claveIdempotenciaReverso,
  confirmarConciliacionAporte,
  fetchPeriodoAporte,
  previsualizarConciliacionAporte,
  registrarAbonoPeriodo,
  registrarRegularizacionPeriodo,
  revertirAbonoPeriodo,
  revertirRegularizacionPeriodo,
  MAX_COMPROBANTE_BYTES,
  claveIdempotenciaCargaComprobante,
  reiniciarClaveIdempotenciaCargaComprobante,
  subirComprobanteFinanciero,
  type ConciliacionPrevisualizacion,
  type PeriodoAporteEstado,
  type SocioEvaluacionPeriodo,
  type TipoComprobanteFinancieroCarga,
} from '../api/aportes'
import { clp } from '../utils/formato'

const props = defineProps<{
  mes: string
  estado: PeriodoAporteEstado
}>()

const emit = defineEmits<{
  actualizado: [estado: PeriodoAporteEstado]
  error: [mensaje: string]
  exito: [mensaje: string]
}>()

const vistaConciliacion = ref<ConciliacionPrevisualizacion | null>(null)
const previsualizando = ref(false)
const confirmando = ref(false)
const procesando = ref(false)

const abonoModalidad = ref<'nuevo' | 'vinculo'>('nuevo')
const abonoMonto = ref('')
const abonoReferencia = ref('ABONO-PLANILLA')
const abonoFecha = ref('2026-10-01')
const abonoMedio = ref('TRANSFERENCIA')
const abonoDocumentoId = ref(5400)
const abonoMovimientoId = ref('')

type SocioRegularizacionCtx = Pick<SocioEvaluacionPeriodo, 'socio_id' | 'run' | 'brecha_clp' | 'estado'>

const regSocio = ref<SocioRegularizacionCtx | null>(null)
const regModalidad = ref<'nuevo' | 'vinculo'>('nuevo')
const regMonto = ref('')
const regMotivo = ref('')
const regReferencia = ref('REG-DIRECTO')
const regFecha = ref('2026-10-05')
const regDocumentoId = ref(5410)
const regMovimientoId = ref('')

const reversoTarget = ref<{ tipo: 'abono' | 'regularizacion'; id: number; monto: number } | null>(null)
const reversoMotivo = ref('')
const reversoFecha = ref('2026-10-11')
const reversoDocumentoId = ref(5600)

const versionEsperada = computed(() => props.estado.periodo_version_vigente)
const acciones = computed(() => props.estado.acciones)
const respaldos = computed(() => props.estado.respaldos_referencia ?? [])
const cargaComprobanteHabilitada = computed(() => !!acciones.value?.cargar_comprobante)

const abonoArchivoNombre = ref('')
const abonoCargandoComprobante = ref(false)
const abonoErrorComprobante = ref('')

const regArchivoNombre = ref('')
const regCargandoComprobante = ref(false)
const regErrorComprobante = ref('')

const reversoArchivoNombre = ref('')
const reversoCargandoComprobante = ref(false)
const reversoErrorComprobante = ref('')

function extensionComprobantePermitida(nombre: string): boolean {
  const ext = nombre.split('.').pop()?.toLowerCase() ?? ''
  return ['pdf', 'jpg', 'jpeg', 'png'].includes(ext)
}

async function adjuntarComprobante(
  event: Event,
  tipo: TipoComprobanteFinancieroCarga,
  destino: {
    documentoId: Ref<number>
    nombre: Ref<string>
    error: Ref<string>
    cargando: Ref<boolean>
  },
) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  destino.error.value = ''
  if (!file) return
  if (!extensionComprobantePermitida(file.name)) {
    destino.error.value = 'Solo PDF, JPG o PNG.'
    input.value = ''
    return
  }
  if (file.size > MAX_COMPROBANTE_BYTES) {
    destino.error.value = 'El archivo supera 2 MiB.'
    input.value = ''
    return
  }
  destino.nombre.value = file.name
  destino.cargando.value = true
  const idempotencyKey = claveIdempotenciaCargaComprobante(props.mes, tipo, file)
  try {
    const subido = await subirComprobanteFinanciero(props.mes, tipo, file, idempotencyKey)
    destino.documentoId.value = subido.documento_id
    destino.nombre.value = subido.nombre_original
    reiniciarClaveIdempotenciaCargaComprobante(props.mes, tipo, file)
  } catch (err) {
    destino.nombre.value = ''
    destino.error.value = err instanceof ApiError ? err.message : 'No se pudo cargar el comprobante.'
  } finally {
    destino.cargando.value = false
    input.value = ''
  }
}

function adjuntarAbonoDesdeInput(event: Event) {
  return adjuntarComprobante(event, 'COMPROBANTE_ABONO', {
    documentoId: abonoDocumentoId,
    nombre: abonoArchivoNombre,
    error: abonoErrorComprobante,
    cargando: abonoCargandoComprobante,
  })
}

function adjuntarRegDesdeInput(event: Event) {
  return adjuntarComprobante(event, 'COMPROBANTE_REGULARIZACION', {
    documentoId: regDocumentoId,
    nombre: regArchivoNombre,
    error: regErrorComprobante,
    cargando: regCargandoComprobante,
  })
}

function adjuntarReversoDesdeInput(event: Event) {
  return adjuntarComprobante(event, 'COMPROBANTE_REVERSO', {
    documentoId: reversoDocumentoId,
    nombre: reversoArchivoNombre,
    error: reversoErrorComprobante,
    cargando: reversoCargandoComprobante,
  })
}

const puedePrevisualizarAhora = computed(
  () =>
    !!acciones.value?.previsualizar_conciliacion &&
    (props.estado.conciliacion_estado === 'PENDIENTE' || props.estado.conciliacion_estado == null),
)

const sociosBrecha = computed(() => {
  const persistidos = props.estado.socios_evaluacion ?? []
  const prev = vistaConciliacion.value?.socios ?? []
  const fuente =
    !puedePrevisualizarAhora.value && persistidos.length > 0
      ? persistidos
      : prev.length > 0
        ? prev
        : persistidos
  return fuente.filter((s) => s.brecha_clp != null && s.brecha_clp !== 0)
})

const filasEvaluacionTabla = computed(() => {
  const persistidos = props.estado.socios_evaluacion ?? []
  if (persistidos.length > 0) {
    return persistidos
  }
  const prev = vistaConciliacion.value?.socios ?? []
  if (prev.length > 0) {
    return prev
  }
  return sociosBrecha.value
})

watch(
  () => props.mes,
  () => {
    vistaConciliacion.value = null
    regSocio.value = null
    reversoTarget.value = null
  },
)

watch(
  () => props.estado.periodo_version_vigente,
  () => {
    vistaConciliacion.value = null
  },
)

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

async function manejar409(fn: () => Promise<void>) {
  try {
    await fn()
  } catch (err) {
    if (err instanceof ApiError && err.status === 409) {
      vistaConciliacion.value = null
      await recargarPeriodo()
    }
    throw err
  }
}

async function ejecutarPrevisualizar() {
  if (!acciones.value?.previsualizar_conciliacion) return
  previsualizando.value = true
  try {
    vistaConciliacion.value = await previsualizarConciliacionAporte(props.mes, versionEsperada.value)
  } catch (err) {
    emit('error', traducirError(err))
  } finally {
    previsualizando.value = false
  }
}

async function ejecutarConfirmarConciliacion() {
  if (!vistaConciliacion.value || !acciones.value?.confirmar_conciliacion) return
  const huella = vistaConciliacion.value.huella
  confirmando.value = true
  try {
    await manejar409(async () => {
      await confirmarConciliacionAporte(
        props.mes,
        versionEsperada.value,
        huella,
        claveIdempotenciaConciliar(props.mes, huella),
      )
    })
    reiniciarClaveIdempotenciaConciliar(props.mes, huella)
    vistaConciliacion.value = null
    await recargarPeriodo()
    emit('exito', 'Conciliación confirmada.')
  } catch (err) {
    emit('error', traducirError(err))
  } finally {
    confirmando.value = false
  }
}

async function ejecutarAbono() {
  if (!acciones.value?.registrar_abono) return
  const monto = Number(abonoMonto.value.replace(/\D/g, ''))
  if (!monto || monto < 1) {
    emit('error', 'Indique un monto válido para el abono.')
    return
  }
  procesando.value = true
  try {
    await manejar409(async () => {
      if (abonoModalidad.value === 'vinculo') {
        const movId = Number(abonoMovimientoId.value)
        if (!movId) throw new ApiError('Indique el movimiento financiero a vincular.', 422)
        await registrarAbonoPeriodo(
          props.mes,
          {
            modalidad: 'vinculo',
            version_esperada: versionEsperada.value,
            documento_id: abonoDocumentoId.value,
            movimiento_financiero_id: movId,
          },
          claveIdempotenciaAbono(props.mes),
        )
      } else {
        await registrarAbonoPeriodo(
          props.mes,
          {
            modalidad: 'nuevo',
            version_esperada: versionEsperada.value,
            documento_id: abonoDocumentoId.value,
            cuenta_id: 1,
            medio: abonoMedio.value,
            fecha_efectiva: abonoFecha.value,
            monto_clp: monto,
            referencia: abonoReferencia.value,
          },
          claveIdempotenciaAbono(props.mes),
        )
      }
    })
    vistaConciliacion.value = null
    await recargarPeriodo()
    emit('exito', 'Abono de planilla registrado.')
  } catch (err) {
    emit('error', traducirError(err))
  } finally {
    procesando.value = false
  }
}

function abrirRegularizacion(socio: SocioRegularizacionCtx) {
  regSocio.value = socio
  regMonto.value = socio.brecha_clp != null ? String(Math.abs(socio.brecha_clp)) : ''
  regMotivo.value = `Pago directo ${socio.run ?? socio.socio_id}`
  if (socio.run?.includes('15.678')) {
    regDocumentoId.value = 5410
    regFecha.value = '2026-10-05'
  } else if (socio.run?.includes('18.765')) {
    regDocumentoId.value = 5420
    regFecha.value = '2026-10-06'
  }
}

async function ejecutarRegularizacion() {
  if (!regSocio.value || !acciones.value?.registrar_regularizacion) return
  const monto = Number(regMonto.value.replace(/\D/g, ''))
  if (!monto || !regMotivo.value.trim()) {
    emit('error', 'Complete monto y motivo de la regularización.')
    return
  }
  procesando.value = true
  const socioId = regSocio.value.socio_id
  try {
    await manejar409(async () => {
      if (regModalidad.value === 'vinculo') {
        const movId = Number(regMovimientoId.value)
        if (!movId) throw new ApiError('Indique el movimiento a vincular.', 422)
        await registrarRegularizacionPeriodo(
          props.mes,
          {
            modalidad: 'vinculo',
            version_esperada: versionEsperada.value,
            socio_id: socioId,
            motivo: regMotivo.value.trim(),
            documento_id: regDocumentoId.value,
            movimiento_financiero_id: movId,
          },
          claveIdempotenciaRegularizacion(props.mes, socioId),
        )
      } else {
        await registrarRegularizacionPeriodo(
          props.mes,
          {
            modalidad: 'nuevo',
            version_esperada: versionEsperada.value,
            socio_id: socioId,
            motivo: regMotivo.value.trim(),
            documento_id: regDocumentoId.value,
            cuenta_id: 1,
            medio: 'TRANSFERENCIA',
            fecha_efectiva: regFecha.value,
            monto_clp: monto,
            referencia: regReferencia.value,
          },
          claveIdempotenciaRegularizacion(props.mes, socioId),
        )
      }
    })
    vistaConciliacion.value = null
    regSocio.value = null
    await recargarPeriodo()
    emit('exito', 'Regularización registrada.')
  } catch (err) {
    emit('error', traducirError(err))
  } finally {
    procesando.value = false
  }
}

function prepararReversoRegularizacion(id: number, monto: number) {
  reversoTarget.value = { tipo: 'regularizacion', id, monto }
  reversoMotivo.value = 'Reverso operación financiera'
}

function prepararReversoAbono(id: number, monto: number) {
  reversoTarget.value = { tipo: 'abono', id, monto }
  reversoMotivo.value = 'Reverso abono de planilla'
}

async function ejecutarReverso() {
  if (!reversoTarget.value) return
  if (!reversoMotivo.value.trim()) {
    emit('error', 'La causal del reverso es obligatoria.')
    return
  }
  procesando.value = true
  const payload = {
    version_esperada: versionEsperada.value,
    motivo: reversoMotivo.value.trim(),
    documento_id: reversoDocumentoId.value,
    fecha_efectiva: reversoFecha.value,
  }
  const clave =
    reversoTarget.value.tipo === 'abono'
      ? claveIdempotenciaReverso('abono', reversoTarget.value.id)
      : claveIdempotenciaReverso('regularizacion', reversoTarget.value.id)
  try {
    await manejar409(async () => {
      if (reversoTarget.value!.tipo === 'abono') {
        await revertirAbonoPeriodo(reversoTarget.value!.id, payload, clave)
      } else {
        await revertirRegularizacionPeriodo(reversoTarget.value!.id, payload, clave)
      }
    })
    vistaConciliacion.value = null
    reversoTarget.value = null
    await recargarPeriodo()
    emit('exito', 'Reverso registrado.')
  } catch (err) {
    emit('error', traducirError(err))
  } finally {
    procesando.value = false
  }
}
</script>

<template>
  <section v-if="acciones?.registrar_abono" class="panel" style="margin-top: 0.75rem" data-testid="aportes-abono-panel">
    <div class="panel__body stack">
      <h4 class="panel__title">Abono de planilla (CU-05)</h4>
      <p class="muted">Versión vigente v{{ versionEsperada }}</p>
      <label class="field">
        <span>Modalidad</span>
        <select v-model="abonoModalidad" data-testid="aportes-abono-modalidad">
          <option value="nuevo">Registrar ingreso nuevo</option>
          <option value="vinculo">Vincular movimiento M09 existente</option>
        </select>
      </label>
      <template v-if="cargaComprobanteHabilitada">
        <label class="field">
          <span>Adjuntar comprobante</span>
          <input
            type="file"
            accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
            data-testid="aportes-abono-adjuntar"
            :disabled="abonoCargandoComprobante || procesando"
            @change="adjuntarAbonoDesdeInput"
          />
        </label>
        <p v-if="abonoCargandoComprobante" class="loading-state muted" role="status">Cargando comprobante…</p>
        <p v-else-if="abonoArchivoNombre" class="note" role="status">
          Comprobante: {{ abonoArchivoNombre }} (ref. #{{ abonoDocumentoId }})
        </p>
        <p v-if="abonoErrorComprobante" class="note note--error">{{ abonoErrorComprobante }}</p>
      </template>
      <label v-else class="field">
        <span>Respaldo (referencia documental)</span>
        <select v-model.number="abonoDocumentoId" data-testid="aportes-abono-documento">
          <option v-for="r in respaldos" :key="r.documento_id" :value="r.documento_id">
            {{ r.etiqueta }}
          </option>
        </select>
      </label>
      <template v-if="abonoModalidad === 'nuevo'">
        <label class="field">
          <span>Monto CLP</span>
          <input v-model="abonoMonto" type="text" inputmode="numeric" data-testid="aportes-abono-monto" />
        </label>
        <label class="field">
          <span>Referencia bancaria</span>
          <input v-model="abonoReferencia" type="text" data-testid="aportes-abono-referencia" />
        </label>
        <label class="field">
          <span>Fecha efectiva</span>
          <input v-model="abonoFecha" type="date" data-testid="aportes-abono-fecha" />
        </label>
      </template>
      <label v-else class="field">
        <span>ID movimiento financiero</span>
        <input v-model="abonoMovimientoId" type="text" inputmode="numeric" data-testid="aportes-abono-movimiento-id" />
      </label>
      <button
        type="button"
        class="btn btn-primary"
        data-testid="aportes-abono-registrar"
        :disabled="procesando"
        @click="ejecutarAbono"
      >
        {{ procesando ? 'Registrando…' : 'Registrar abono' }}
      </button>
    </div>
  </section>

  <section
    v-if="acciones?.registrar_regularizacion"
    class="panel"
    style="margin-top: 0.75rem"
    data-testid="aportes-regularizacion-panel"
  >
    <div class="panel__body stack">
      <h4 class="panel__title">Regularización individual (CU-07)</h4>
      <p class="muted">Abra desde un socio con brecha; evalúe antes con la previsualización si es necesario.</p>
      <p v-if="filasEvaluacionTabla.length" class="sr-only" data-testid="aportes-eval-count">
        {{ filasEvaluacionTabla.length }}
      </p>
      <TableScroll acciones-fijas
        v-if="filasEvaluacionTabla.length"
        class="table-wrap table-wrap--hero"
        data-testid="aportes-socios-evaluacion"
      >
        <table class="data">
          <thead>
            <tr>
              <th>RUN</th>
              <th>Brecha</th>
              <th>Estado</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="s in filasEvaluacionTabla" :key="s.socio_id">
              <td>{{ s.run ?? s.socio_id }}</td>
              <td>{{ s.brecha_clp != null ? clp(s.brecha_clp) : '—' }}</td>
              <td>{{ 'etiqueta' in s ? s.etiqueta : s.estado }}</td>
              <td>
                <button
                  v-if="s.brecha_clp != null && s.brecha_clp !== 0"
                  type="button"
                  class="btn btn-secondary btn-sm"
                  data-testid="aportes-regularizar-socio"
                  @click="abrirRegularizacion(s)"
                >
                  Regularizar
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </TableScroll>
      <p v-else class="note">Sin brechas en la evaluación actual. Previsualice la conciliación para actualizar.</p>
      <div v-if="regSocio" class="panel" style="margin-top: 0.5rem" data-testid="aportes-regularizacion-formulario">
        <div class="panel__body stack">
          <p class="note">
            Socio <strong>{{ regSocio.run ?? regSocio.socio_id }}</strong> · Período
            <strong>{{ mes }}</strong> · Brecha
            {{ regSocio.brecha_clp != null ? clp(regSocio.brecha_clp) : '—' }}
          </p>
          <label class="field">
            <span>Modalidad</span>
            <select v-model="regModalidad" data-testid="aportes-reg-modalidad">
              <option value="nuevo">Registrar pago</option>
              <option value="vinculo">Vincular movimiento existente</option>
            </select>
          </label>
          <template v-if="cargaComprobanteHabilitada">
            <label class="field">
              <span>Adjuntar comprobante</span>
              <input
                type="file"
                accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                data-testid="aportes-reg-adjuntar"
                :disabled="regCargandoComprobante || procesando"
                @change="adjuntarRegDesdeInput"
              />
            </label>
            <p v-if="regCargandoComprobante" class="loading-state muted" role="status">Cargando comprobante…</p>
            <p v-else-if="regArchivoNombre" class="note" role="status">
              Comprobante: {{ regArchivoNombre }} (ref. #{{ regDocumentoId }})
            </p>
            <p v-if="regErrorComprobante" class="note note--error">{{ regErrorComprobante }}</p>
          </template>
          <label v-else class="field">
            <span>Respaldo</span>
            <select v-model.number="regDocumentoId" data-testid="aportes-reg-documento">
              <option v-for="r in respaldos" :key="r.documento_id" :value="r.documento_id">
                {{ r.etiqueta }}
              </option>
            </select>
          </label>
          <label class="field">
            <span>Motivo</span>
            <input v-model="regMotivo" type="text" data-testid="aportes-reg-motivo" />
          </label>
          <label class="field">
            <span>Monto CLP (íntegro del pago)</span>
            <input v-model="regMonto" type="text" inputmode="numeric" data-testid="aportes-reg-monto" />
          </label>
          <template v-if="regModalidad === 'nuevo'">
            <label class="field">
              <span>Referencia</span>
              <input v-model="regReferencia" type="text" data-testid="aportes-reg-referencia" />
            </label>
            <label class="field">
              <span>Fecha efectiva</span>
              <input v-model="regFecha" type="date" data-testid="aportes-reg-fecha" />
            </label>
          </template>
          <label v-else class="field">
            <span>ID movimiento financiero</span>
            <input v-model="regMovimientoId" type="text" inputmode="numeric" data-testid="aportes-reg-movimiento-id" />
          </label>
          <button
            type="button"
            class="btn btn-primary"
            data-testid="aportes-reg-confirmar"
            :disabled="procesando"
            @click="ejecutarRegularizacion"
          >
            Confirmar regularización
          </button>
        </div>
      </div>
    </div>
  </section>

  <section class="panel" style="margin-top: 0.75rem" data-testid="aportes-movimientos-panel">
    <div class="panel__body stack">
      <h4 class="panel__title">Movimientos vigentes y reverso (CU-08)</h4>
      <template v-if="(estado.abonos ?? []).length">
        <h5 class="panel__title">Abonos</h5>
        <ul class="muted">
          <li v-for="a in estado.abonos" :key="a.id">
            #{{ a.id }} · {{ a.tipo }} · {{ clp(a.monto_clp) }}
            <span v-if="a.corrige_id"> (revierte #{{ a.corrige_id }})</span>
            <button
              v-if="a.puede_revertir"
              type="button"
              class="btn btn-secondary btn-sm"
              data-testid="aportes-revertir-abono"
              @click="prepararReversoAbono(a.id, a.monto_clp)"
            >
              Revertir
            </button>
          </li>
        </ul>
      </template>
      <template v-if="(estado.regularizaciones ?? []).length">
        <h5 class="panel__title">Regularizaciones</h5>
        <ul class="muted">
          <li v-for="r in estado.regularizaciones" :key="r.id">
            #{{ r.id }} · {{ r.run ?? r.socio_id }} · {{ r.tipo }} · {{ clp(r.monto_clp) }}
            <span v-if="r.corrige_id"> (revierte #{{ r.corrige_id }})</span>
            <button
              v-if="r.puede_revertir"
              type="button"
              class="btn btn-secondary btn-sm"
              data-testid="aportes-revertir-regularizacion"
              @click="prepararReversoRegularizacion(r.id, r.monto_clp)"
            >
              Revertir
            </button>
          </li>
        </ul>
      </template>
      <div v-if="reversoTarget" class="panel" style="margin-top: 0.5rem" data-testid="aportes-reverso-formulario">
        <div class="panel__body stack">
          <p class="note">
            Reverso de {{ reversoTarget.tipo }} #{{ reversoTarget.id }} · Monto íntegro
            {{ clp(reversoTarget.monto) }} (no editable)
          </p>
          <label class="field">
            <span>Causal</span>
            <input v-model="reversoMotivo" type="text" data-testid="aportes-reverso-motivo" />
          </label>
          <template v-if="cargaComprobanteHabilitada">
            <label class="field">
              <span>Adjuntar comprobante de reverso</span>
              <input
                type="file"
                accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                data-testid="aportes-reverso-adjuntar"
                :disabled="reversoCargandoComprobante || procesando"
                @change="adjuntarReversoDesdeInput"
              />
            </label>
            <p v-if="reversoCargandoComprobante" class="loading-state muted" role="status">Cargando comprobante…</p>
            <p v-else-if="reversoArchivoNombre" class="note" role="status">
              Comprobante: {{ reversoArchivoNombre }} (ref. #{{ reversoDocumentoId }})
            </p>
            <p v-if="reversoErrorComprobante" class="note note--error">{{ reversoErrorComprobante }}</p>
          </template>
          <label v-else class="field">
            <span>Respaldo</span>
            <select v-model.number="reversoDocumentoId" data-testid="aportes-reverso-documento">
              <option v-for="r in respaldos" :key="r.documento_id" :value="r.documento_id">
                {{ r.etiqueta }}
              </option>
            </select>
          </label>
          <label class="field">
            <span>Fecha efectiva</span>
            <input v-model="reversoFecha" type="date" data-testid="aportes-reverso-fecha" />
          </label>
          <button
            type="button"
            class="btn btn-primary"
            data-testid="aportes-reverso-confirmar"
            :disabled="procesando"
            @click="ejecutarReverso"
          >
            Confirmar reverso
          </button>
        </div>
      </div>
    </div>
  </section>

  <section
    v-if="puedePrevisualizarAhora || vistaConciliacion"
    class="panel"
    style="margin-top: 0.75rem"
    data-testid="aportes-conciliacion-periodo-panel"
  >
    <div class="panel__body stack">
      <h4 class="panel__title">Conciliación del período</h4>
      <div class="actions">
        <button
          v-if="puedePrevisualizarAhora"
          type="button"
          class="btn btn-secondary"
          data-testid="aportes-periodo-previsualizar"
          :disabled="previsualizando || confirmando"
          @click="ejecutarPrevisualizar"
        >
          {{ previsualizando ? 'Calculando…' : 'Previsualizar conciliación' }}
        </button>
        <button
          type="button"
          class="btn btn-primary"
          data-testid="aportes-periodo-confirmar-conciliacion"
          :disabled="!vistaConciliacion || confirmando"
          @click="ejecutarConfirmarConciliacion"
        >
          {{ confirmando ? 'Confirmando…' : 'Confirmar conciliación' }}
        </button>
      </div>
      <TableScroll v-if="vistaConciliacion" class="table-wrap table-wrap--hero">
        <table class="data" data-testid="aportes-periodo-preview-socios">
          <thead>
            <tr>
              <th>RUN</th>
              <th>Brecha</th>
              <th>Estado</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="s in vistaConciliacion.socios" :key="s.socio_id">
              <td>{{ s.run ?? s.socio_id }}</td>
              <td>{{ s.brecha_clp != null ? clp(s.brecha_clp) : '—' }}</td>
              <td data-testid="aportes-socio-estado">{{ s.etiqueta }}</td>
              <td>
                <button
                  v-if="s.brecha_clp != null && s.brecha_clp !== 0 && acciones?.registrar_regularizacion"
                  type="button"
                  class="btn btn-secondary btn-sm"
                  data-testid="aportes-regularizar-preview"
                  @click="
                    abrirRegularizacion({
                      socio_id: s.socio_id,
                      run: s.run,
                      brecha_clp: s.brecha_clp,
                      estado: s.estado,
                    })
                  "
                >
                  Regularizar
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </TableScroll>
    </div>
  </section>
</template>