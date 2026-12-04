<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { computed, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import EmptyState from '../../components/EmptyState.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { ApiError } from '../../api/client'
import {
  aprobarSolicitud,
  fetchSolicitudDirectorio,
  observarSolicitud,
  rechazarSolicitud,
  registrarPagoSolicitud,
} from '../../api/reembolso'
import type { Solicitud } from '../../types'
import { clp, etiquetaSolicitud, fechaCorta, hoyISO, tonoSolicitud } from '../../utils/formato'

const route = useRoute()
const solicitud = ref<Solicitud | null>(null)
const cargando = ref(false)
const panel = ref<'ninguno' | 'pago' | 'observacion' | 'rechazo'>('ninguno')
const mensaje = ref('')
const observacion = ref('')
const motivo = ref('')
const error = ref('')
const procesando = ref(false)

const pago = reactive({
  medio: 'transferencia' as 'cheque' | 'transferencia',
  referencia: '',
  fecha: hoyISO(),
  monto: 0,
})

async function cargar(id: string) {
  cargando.value = true
  solicitud.value = null
  panel.value = 'ninguno'
  mensaje.value = ''
  observacion.value = ''
  motivo.value = ''
  error.value = ''
  try {
    solicitud.value = await fetchSolicitudDirectorio(id)
    pago.medio = 'transferencia'
    pago.referencia = ''
    pago.fecha = hoyISO()
    pago.monto = solicitud.value.monto
  } catch {
    solicitud.value = null
  } finally {
    cargando.value = false
  }
}

watch(
  () => route.params.id,
  (id) => cargar(String(id ?? '')),
  { immediate: true },
)

const puedeResolver = computed(() => {
  const estado = solicitud.value?.estado
  return estado === 'pendiente' || estado === 'en_revision' || estado === 'observada'
})

const puedePagar = computed(() => solicitud.value?.estado === 'pago_pendiente')

function abrirPago() {
  if (!solicitud.value) return
  panel.value = 'pago'
  error.value = ''
  pago.monto = solicitud.value.monto
}

async function registrarPago() {
  if (!solicitud.value) return
  if (!pago.referencia.trim() || !pago.fecha || pago.monto <= 0) {
    error.value = 'Complete la referencia, la fecha y el monto para registrar el pago.'
    return
  }
  procesando.value = true
  error.value = ''
  try {
    solicitud.value = await registrarPagoSolicitud(solicitud.value.id, {
      medio: pago.medio,
      referencia: pago.referencia.trim(),
      fecha_pago: pago.fecha,
      monto: pago.monto,
    })
    panel.value = 'ninguno'
    mensaje.value = 'Pago registrado correctamente.'
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'No fue posible registrar el pago.'
  } finally {
    procesando.value = false
  }
}

async function aprobar() {
  if (!solicitud.value) return
  procesando.value = true
  error.value = ''
  try {
    solicitud.value = await aprobarSolicitud(solicitud.value.id)
    mensaje.value = 'Solicitud aprobada. Queda pendiente el registro de pago.'
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'No fue posible aprobar.'
  } finally {
    procesando.value = false
  }
}

async function devolver() {
  if (!solicitud.value) return
  if (observacion.value.trim().length < 8) {
    error.value = 'Escriba una observación para devolver la solicitud.'
    return
  }
  procesando.value = true
  error.value = ''
  try {
    solicitud.value = await observarSolicitud(solicitud.value.id, observacion.value.trim())
    panel.value = 'ninguno'
    mensaje.value = 'La solicitud quedó observada.'
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'No fue posible devolver la solicitud.'
  } finally {
    procesando.value = false
  }
}

async function rechazar() {
  if (!solicitud.value) return
  if (motivo.value.trim().length < 8) {
    error.value = 'Indique un motivo breve para el rechazo.'
    return
  }
  procesando.value = true
  error.value = ''
  try {
    solicitud.value = await rechazarSolicitud(solicitud.value.id, motivo.value.trim())
    panel.value = 'ninguno'
    mensaje.value = 'La solicitud quedó rechazada.'
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'No fue posible rechazar.'
  } finally {
    procesando.value = false
  }
}
</script>

<template>
  <p v-if="cargando" class="loading-state muted" role="status">Cargando solicitud…</p>

  <EmptyState
    v-else-if="!solicitud"
    titulo="Solicitud no encontrada"
    descripcion="No existe una solicitud con ese número. Verifique e intente nuevamente."
  />

  <template v-else>
    <div class="revision-top">
      <div>
        <RouterLink class="btn btn-ghost btn-sm" to="/directorio/solicitudes">← Volver a solicitudes</RouterLink>
        <h1>Solicitud #{{ solicitud.id }}</h1>
        <div class="revision-top__sub">
          <span>{{ solicitud.tipo }}</span>
          <StatusBadge :texto="etiquetaSolicitud(solicitud.estado)" :tono="tonoSolicitud(solicitud.estado)" />
        </div>
      </div>
    </div>

    <p v-if="mensaje" class="success" role="status">{{ mensaje }}</p>

    <div class="layout-revision">
      <div class="stack">
        <section class="panel">
          <div class="panel__body">
            <h2 class="panel__title">Información de la solicitud</h2>
            <dl class="ficha">
              <dt>Socio</dt>
              <dd>{{ solicitud.socio }}</dd>
              <dt>Fecha</dt>
              <dd>{{ fechaCorta(solicitud.fecha) }}</dd>
              <dt>Tipo</dt>
              <dd>{{ solicitud.tipo }}</dd>
              <dt>Beneficiario</dt>
              <dd>{{ solicitud.beneficiario }}</dd>
              <dt>Monto</dt>
              <dd>{{ clp(solicitud.monto) }}</dd>
              <dt>Previsión</dt>
              <dd>{{ solicitud.prevision }}</dd>
            </dl>
          </div>
        </section>

        <section class="panel">
          <div class="panel__body">
            <h2 class="panel__title">Documentos</h2>
            <TableScroll class="table-wrap">
              <table class="data">
                <thead>
                  <tr>
                    <th>Documento</th>
                    <th>Tipo</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="documento in solicitud.documentos" :key="documento.nombre">
                    <td>{{ documento.nombre }}</td>
                    <td>{{ documento.tipo === 'imagen' ? 'Imagen' : 'PDF' }}</td>
                  </tr>
                </tbody>
              </table>
            </TableScroll>
          </div>
        </section>

        <section class="panel">
          <div class="panel__body">
            <h2 class="panel__title">Historial</h2>
            <ol class="timeline">
              <li v-for="evento in solicitud.timeline" :key="`${evento.titulo}-${evento.fecha}`">
                <strong>{{ evento.titulo }}</strong>
                <span class="muted"> · {{ fechaCorta(evento.fecha) }}</span>
                <p v-if="evento.detalle" class="muted">{{ evento.detalle }}</p>
              </li>
            </ol>
          </div>
        </section>
      </div>

      <aside class="stack">
        <section class="panel panel--inst-top">
          <div class="panel__body">
            <h2 class="panel__title">Cupo del socio</h2>
            <p class="muted">
              Saldo disponible al revisar: <strong>{{ clp(solicitud.saldoDisponible) }}</strong>
            </p>
          </div>
        </section>

        <section class="panel panel--inst-top">
          <div class="panel__body stack">
            <h2 class="panel__title">Acciones</h2>
            <div v-if="puedeResolver" class="stack">
              <button class="btn btn-primary" type="button" :disabled="procesando" @click="aprobar">
                Aprobar solicitud
              </button>
              <button class="btn btn-secondary" type="button" @click="panel = 'observacion'">Devolver</button>
              <button class="btn btn-danger" type="button" @click="panel = 'rechazo'">Rechazar</button>
            </div>
            <button v-else-if="puedePagar" class="btn btn-primary" type="button" @click="abrirPago">
              Registrar pago
            </button>
            <p v-else class="muted">Esta solicitud ya tiene un estado final o no admite más acciones.</p>

            <form v-if="panel === 'pago'" class="stack form-section" @submit.prevent="registrarPago">
              <p class="form-section__title">Registrar pago</p>
              <hr class="form-section__rule" />
              <label class="field">
                <span>Medio de pago</span>
                <select v-model="pago.medio">
                  <option value="cheque">Cheque</option>
                  <option value="transferencia">Transferencia</option>
                </select>
              </label>
              <label class="field">
                <span>Número / referencia</span>
                <input v-model="pago.referencia" type="text" placeholder="Ej. TR-1048" />
              </label>
              <label class="field">
                <span>Fecha</span>
                <input v-model="pago.fecha" type="date" />
              </label>
              <label class="field">
                <span>Monto</span>
                <input v-model.number="pago.monto" type="number" min="1" />
              </label>
              <p v-if="error" class="form-error" role="alert">{{ error }}</p>
              <button class="btn btn-primary" type="submit" :disabled="procesando">
                {{ procesando ? 'Guardando…' : 'Registrar pago' }}
              </button>
            </form>
            <p v-else-if="error" class="form-error" role="alert">{{ error }}</p>
          </div>
        </section>
      </aside>
    </div>

    <div v-if="panel === 'observacion' || panel === 'rechazo'" class="modal-root" @keydown.esc="panel = 'ninguno'">
      <div
        v-focus-dialog
        class="modal"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="panel === 'observacion' ? 'titulo-obs' : 'titulo-rechazo'"
      >
        <h2 :id="panel === 'observacion' ? 'titulo-obs' : 'titulo-rechazo'">
          {{ panel === 'observacion' ? 'Devolver con observaciones' : 'Rechazar solicitud' }}
        </h2>
        <label v-if="panel === 'observacion'" class="field">
          <span>Observación</span>
          <textarea v-model="observacion" placeholder="Indique qué debe corregir el socio" />
        </label>
        <label v-else class="field">
          <span>Motivo</span>
          <textarea v-model="motivo" placeholder="Motivo de la decisión" />
        </label>
        <p v-if="error" class="form-error" role="alert">{{ error }}</p>
        <div class="actions">
          <button
            v-if="panel === 'observacion'"
            class="btn btn-primary"
            type="button"
            :disabled="procesando"
            @click="devolver"
          >
            Devolver
          </button>
          <button v-else class="btn btn-danger" type="button" :disabled="procesando" @click="rechazar">Rechazar</button>
          <button class="btn btn-secondary" type="button" @click="panel = 'ninguno'">Cancelar</button>
        </div>
      </div>
    </div>
  </template>
</template>