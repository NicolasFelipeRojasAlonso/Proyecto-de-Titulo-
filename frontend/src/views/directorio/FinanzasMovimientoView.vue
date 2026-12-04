<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import StatusBadge from '../../components/StatusBadge.vue'
import {
  ApiError,
  detalleMovimientoFinanzas,
  rectificarReembolsoSalud,
  type FinanzasMovimientoSaludDetalle,
} from '../../api/finanzasDirectorio'
import { clp, fechaCorta, hoyISO } from '../../utils/formato'

const route = useRoute()
const detalle = ref<FinanzasMovimientoSaludDetalle | null>(null)
const cargando = ref(true)
const error = ref('')
const mensaje = ref('')
const panelRectificar = ref(false)
const procesando = ref(false)
const aviso409 = ref('')

const form = reactive({
  causal: 'ERROR_ACREDITACION',
  motivo: '',
  fecha_efectiva: hoyISO(),
  documento_id: 0,
})

const efectoCausal = computed(() => {
  if (!detalle.value) return null
  return detalle.value.efecto_esperado.por_causal.find((c) => c.causal === form.causal) ?? null
})

async function cargar(id: number) {
  cargando.value = true
  error.value = ''
  try {
    const res = await detalleMovimientoFinanzas(id)
    detalle.value = res.data
    if (!form.documento_id && res.data.documentos_respaldo[0]) {
      form.documento_id = res.data.documentos_respaldo[0].documento_id
    }
    if (!res.data.acciones.rectificar) {
      panelRectificar.value = false
    }
  } catch {
    detalle.value = null
    error.value = 'No fue posible cargar el movimiento.'
  } finally {
    cargando.value = false
  }
}

watch(
  () => route.params.id,
  (id) => void cargar(Number(id)),
  { immediate: true },
)

function abrirRectificar() {
  aviso409.value = ''
  mensaje.value = ''
  panelRectificar.value = true
}

async function confirmarRectificacion() {
  if (!detalle.value?.versiones || !detalle.value.pago_original) return
  if (form.motivo.trim().length < 8 || !form.fecha_efectiva || form.documento_id <= 0) {
    error.value = 'Complete causal, motivo (mín. 8 caracteres), fecha y respaldo.'
    return
  }
  const movimientoId = detalle.value.movimiento.movimiento_id
  const versiones = detalle.value.versiones
  const motivoGuardado = form.motivo.trim()
  const causalGuardada = form.causal
  const fechaGuardada = form.fecha_efectiva
  const documentoGuardado = form.documento_id

  procesando.value = true
  error.value = ''
  aviso409.value = ''
  const clave = `ui-rect-m${movimientoId}-${Date.now()}`
  try {
    await rectificarReembolsoSalud(
      movimientoId,
      {
        solicitud_folio: versiones.solicitud_folio,
        version_expediente_esperada: versiones.revision_expediente,
        version_financiera_esperada: versiones.revision_financiera,
        causal: causalGuardada,
        motivo: motivoGuardado,
        documento_id: documentoGuardado,
        fecha_efectiva: fechaGuardada,
      },
      clave,
    )
    mensaje.value = 'Rectificación registrada. El egreso quedó revertido.'
    panelRectificar.value = false
    form.motivo = motivoGuardado
    form.causal = causalGuardada
    form.fecha_efectiva = fechaGuardada
    form.documento_id = documentoGuardado
    await cargar(movimientoId)
  } catch (e) {
    if (e instanceof ApiError && e.status === 409) {
      aviso409.value = `${e.message} Se actualizó la versión del movimiento; revise y confirme de nuevo.`
      form.motivo = motivoGuardado
      form.causal = causalGuardada
      form.fecha_efectiva = fechaGuardada
      form.documento_id = documentoGuardado
      await cargar(movimientoId)
    } else {
      error.value = e instanceof ApiError ? e.message : 'No se pudo registrar la rectificación.'
    }
  } finally {
    procesando.value = false
  }
}
</script>

<template>
  <RouterLink class="btn btn-ghost btn-sm" to="/directorio/finanzas">← Volver a Finanzas</RouterLink>

  <p v-if="cargando" class="loading-state muted" role="status">Cargando movimiento…</p>
  <p v-else-if="error && !detalle" class="form-error" role="alert">{{ error }}</p>

  <template v-else-if="detalle">
    <h1 data-testid="finanzas-movimiento-detalle">Movimiento #{{ detalle.movimiento.movimiento_id }}</h1>
    <p v-if="mensaje" class="success" role="status">{{ mensaje }}</p>
    <p v-if="error" class="form-error" role="alert">{{ error }}</p>
    <p v-if="aviso409" class="note note--warn" role="status">{{ aviso409 }}</p>

    <section class="panel panel__body" style="margin-top: 0.75rem">
      <h2 class="panel__title">Egreso reembolso salud</h2>
      <dl class="ficha">
        <dt>Folio solicitud</dt>
        <dd>{{ detalle.pago_original?.folio ?? '—' }}</dd>
        <dt>Socio</dt>
        <dd>{{ detalle.pago_original?.socio_nombre ?? '—' }}</dd>
        <dt>Importe</dt>
        <dd>{{ clp(detalle.movimiento.importe_clp) }}</dd>
        <dt>Fecha efectiva</dt>
        <dd>{{ fechaCorta(detalle.movimiento.fecha_efectiva) }}</dd>
        <dt>Referencia</dt>
        <dd>{{ detalle.movimiento.referencia }}</dd>
        <dt>Estado</dt>
        <dd>
          <StatusBadge
            :texto="detalle.movimiento.estado_rectificacion === 'REVERTIDO' ? 'Revertido' : 'Vigente'"
            :tono="detalle.movimiento.estado_rectificacion === 'REVERTIDO' ? 'tradicion' : 'naturaleza'"
          />
        </dd>
      </dl>

      <div v-if="detalle.versiones" class="note">
        Versión expediente v{{ detalle.versiones.revision_expediente }} · versión financiera v{{
          detalle.versiones.revision_financiera
        }}
      </div>
    </section>

    <section v-if="detalle.contramovimiento" class="panel panel__body" style="margin-top: 0.75rem" data-testid="finanzas-contramovimiento">
      <h2 class="panel__title">Contramovimiento enlazado</h2>
      <dl class="ficha">
        <dt>ID</dt>
        <dd>#{{ detalle.contramovimiento.movimiento_id }}</dd>
        <dt>Ingreso caja</dt>
        <dd>{{ clp(detalle.contramovimiento.importe_clp) }}</dd>
        <dt>Fecha efectiva</dt>
        <dd>{{ fechaCorta(detalle.contramovimiento.fecha_efectiva) }}</dd>
        <dt>Referencia</dt>
        <dd>{{ detalle.contramovimiento.referencia }}</dd>
        <dt>Egreso original</dt>
        <dd>#{{ detalle.contramovimiento.movimiento_original_id }}</dd>
      </dl>
    </section>

    <section class="panel panel__body" style="margin-top: 0.75rem">
      <h2 class="panel__title">Efecto esperado (reverso)</h2>
      <dl class="ficha">
        <dt>Caja</dt>
        <dd>Ingreso {{ clp(detalle.efecto_esperado.caja_ingreso_clp) }} por contramovimiento</dd>
        <dt>Cupo {{ detalle.efecto_esperado.anio_cupo ?? '—' }}</dt>
        <dd>
          Consumo neto actual {{ clp(detalle.efecto_esperado.consumo_neto_actual_clp ?? 0) }} · disponible
          {{ clp(detalle.efecto_esperado.disponible_actual_clp ?? 0) }}
        </dd>
        <template v-if="efectoCausal?.restituye_cupo">
          <dt>Tras rectificación (causal seleccionada)</dt>
          <dd>
            Consumo {{ clp(efectoCausal.consumo_neto_tras_clp ?? 0) }} · disponible
            {{ clp(efectoCausal.disponible_tras_clp ?? 0) }}
          </dd>
        </template>
      </dl>
    </section>

    <div v-if="detalle.acciones.rectificar && !panelRectificar" style="margin-top: 0.75rem">
      <button type="button" class="btn btn-secondary" data-testid="finanzas-rectificar-abrir" @click="abrirRectificar">
        Rectificar
      </button>
    </div>

    <section
      v-if="panelRectificar && detalle.acciones.rectificar"
      class="panel panel__body"
      style="margin-top: 0.75rem"
      data-testid="finanzas-rectificar-panel"
    >
      <h2 class="panel__title">Rectificación de acreditación (P06)</h2>
      <p class="muted">Se registrará un reverso único; el egreso original se conserva en el historial.</p>

      <label class="field">
        <span>Causal</span>
        <select v-model="form.causal" data-testid="finanzas-rectificar-causal">
          <option v-for="c in detalle.efecto_esperado.por_causal" :key="c.causal" :value="c.causal">
            {{ c.etiqueta }}
          </option>
        </select>
      </label>

      <label class="field">
        <span>Motivo (obligatorio)</span>
        <textarea v-model="form.motivo" rows="3" data-testid="finanzas-rectificar-motivo" />
      </label>

      <label class="field">
        <span>Fecha efectiva</span>
        <input v-model="form.fecha_efectiva" type="date" data-testid="finanzas-rectificar-fecha" />
      </label>

      <label class="field">
        <span>Respaldo autorizado (expediente)</span>
        <select v-model.number="form.documento_id" data-testid="finanzas-rectificar-documento">
          <option v-for="d in detalle.documentos_respaldo" :key="d.documento_id" :value="d.documento_id">
            {{ d.etiqueta }}
          </option>
        </select>
      </label>

      <div class="actions-row">
        <button type="button" class="btn" :disabled="procesando" data-testid="finanzas-rectificar-confirmar" @click="confirmarRectificacion">
          Confirmar reverso
        </button>
        <button type="button" class="btn btn-ghost" :disabled="procesando" @click="panelRectificar = false">Cancelar</button>
      </div>
    </section>
  </template>
</template>