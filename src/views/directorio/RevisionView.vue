<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import EmptyState from '../../components/EmptyState.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { solicitudes } from '../../mocks/solicitudes'
import type { Solicitud } from '../../types'
import { clp, etiquetaSolicitud, fechaCorta, hoyISO, tonoSolicitud } from '../../utils/formato'

const route = useRoute()
const solicitud = ref<Solicitud | null>(null)
const panel = ref<'ninguno' | 'pago' | 'observacion' | 'rechazo'>('ninguno')
const mensaje = ref('')
const observacion = ref('')
const motivo = ref('')
const error = ref('')

const pago = reactive({
  medio: 'transferencia' as 'cheque' | 'transferencia',
  referencia: '',
  fecha: hoyISO(),
  monto: 0,
})

function cargar(id: string) {
  const encontrada = solicitudes.find((item) => item.id === id)
  solicitud.value = encontrada ? structuredClone(encontrada) : null
  panel.value = 'ninguno'
  mensaje.value = ''
  observacion.value = ''
  motivo.value = ''
  error.value = ''
  pago.medio = 'transferencia'
  pago.referencia = ''
  pago.fecha = hoyISO()
  pago.monto = encontrada?.monto ?? 0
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

const puedePagar = computed(() => {
  const estado = solicitud.value?.estado
  return puedeResolver.value || estado === 'aprobada' || estado === 'pago_pendiente'
})

function abrirPago() {
  if (!solicitud.value) return
  panel.value = 'pago'
  error.value = ''
  pago.monto = solicitud.value.monto
}

function registrarPago() {
  if (!solicitud.value) return
  if (!pago.referencia.trim() || !pago.fecha || pago.monto <= 0) {
    error.value = 'Complete la referencia, la fecha y el monto para registrar el pago.'
    return
  }
  const medio = pago.medio === 'cheque' ? 'Cheque' : 'Transferencia'
  solicitud.value.estado = 'pagada'
  solicitud.value.timeline.push({
    titulo: 'Pago registrado',
    fecha: pago.fecha,
    detalle: `${medio} ${pago.referencia.trim()}. Monto ${clp(pago.monto)}.`,
  })
  panel.value = 'ninguno'
  mensaje.value = 'Pago registrado correctamente.'
  error.value = ''
}

function devolver() {
  if (!solicitud.value) return
  if (observacion.value.trim().length < 8) {
    error.value = 'Escriba una observación para devolver la solicitud.'
    return
  }
  solicitud.value.estado = 'observada'
  solicitud.value.timeline.push({
    titulo: 'Devuelta con observaciones',
    fecha: hoyISO(),
    detalle: observacion.value.trim(),
  })
  panel.value = 'ninguno'
  mensaje.value = 'La solicitud quedó observada y se notificará al socio.'
  error.value = ''
}

function rechazar() {
  if (!solicitud.value) return
  if (motivo.value.trim().length < 8) {
    error.value = 'Indique un motivo breve para el rechazo.'
    return
  }
  solicitud.value.estado = 'rechazada'
  solicitud.value.timeline.push({
    titulo: 'Solicitud rechazada',
    fecha: hoyISO(),
    detalle: motivo.value.trim(),
  })
  panel.value = 'ninguno'
  mensaje.value = 'La solicitud quedó rechazada.'
  error.value = ''
}
</script>

<template>
  <EmptyState
    v-if="!solicitud"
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
            <div class="table-wrap">
              <table class="data">
                <thead>
                  <tr>
                    <th>Documento</th>
                    <th>Tipo</th>
                    <th>Acción</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="documento in solicitud.documentos" :key="documento.nombre">
                    <td>{{ documento.nombre }}</td>
                    <td>{{ documento.tipo === 'imagen' ? 'Imagen' : 'PDF' }}</td>
                    <td><button class="btn btn-secondary btn-sm" type="button">Ver</button></td>
                  </tr>
                </tbody>
              </table>
            </div>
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
            <h2 class="panel__title">Validaciones</h2>
            <ul class="check-list">
              <li v-for="item in solicitud.validaciones" :key="item.texto" :class="item.ok ? 'ok' : 'bad'">
                <span class="check-mark">{{ item.ok ? '✓' : '!' }}</span>
                <span>{{ item.texto }}</span>
              </li>
            </ul>
            <p class="muted" style="margin-top: 0.75rem">
              Saldo disponible: <strong>{{ clp(solicitud.saldoDisponible) }}</strong>
            </p>
          </div>
        </section>

        <section class="panel panel--inst-top">
          <div class="panel__body stack">
            <h2 class="panel__title">Acciones</h2>
            <div v-if="puedeResolver" class="stack">
              <button class="btn btn-primary" type="button" @click="abrirPago">Aprobar solicitud</button>
              <button class="btn btn-secondary" type="button" @click="panel = 'observacion'">Devolver</button>
              <button class="btn btn-danger" type="button" @click="panel = 'rechazo'">Rechazar</button>
            </div>
            <button v-else-if="puedePagar" class="btn btn-primary" type="button" @click="abrirPago">
              Registrar pago
            </button>
            <p v-else class="muted">Esta solicitud ya tiene un estado final.</p>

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
                <input v-model="pago.referencia" type="text" placeholder="Ej. 1048" />
              </label>
              <label class="field">
                <span>Fecha</span>
                <input v-model="pago.fecha" type="date" />
              </label>
              <label class="field">
                <span>Monto</span>
                <input v-model.number="pago.monto" type="number" min="1" />
              </label>
              <p v-if="error" class="form-error">{{ error }}</p>
              <button class="btn btn-primary" type="submit">Registrar pago</button>
            </form>
          </div>
        </section>
      </aside>
    </div>

    <div v-if="panel === 'observacion' || panel === 'rechazo'" class="modal-root" @keydown.esc="panel = 'ninguno'">
      <div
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
        <p v-if="error" class="form-error">{{ error }}</p>
        <div class="actions">
          <button v-if="panel === 'observacion'" class="btn btn-primary" type="button" @click="devolver">
            Devolver
          </button>
          <button v-else class="btn btn-danger" type="button" @click="rechazar">Rechazar</button>
          <button class="btn btn-secondary" type="button" @click="panel = 'ninguno'">Cancelar</button>
        </div>
      </div>
    </div>
  </template>
</template>

