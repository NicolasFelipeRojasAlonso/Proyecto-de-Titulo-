<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import EmptyState from '../../components/EmptyState.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { ApiError } from '../../api/client'
import {
  aprobarIncorporacion,
  fetchIncorporacionDirectorio,
  rechazarIncorporacion,
  type Incorporacion,
} from '../../api/incorporacion'
import { etiquetaSolicitud, fechaCorta, tonoSolicitud } from '../../utils/formato'

const route = useRoute()
const item = ref<Incorporacion | null>(null)
const cargando = ref(false)
const panel = ref<'ninguno' | 'rechazo'>('ninguno')
const observacion = ref('')
const fechaEfectivaAfiliacion = ref('')
const causal = ref('')
const mensaje = ref('')
const error = ref('')
const procesando = ref(false)

async function cargar(folio: string) {
  cargando.value = true
  item.value = null
  panel.value = 'ninguno'
  observacion.value = ''
  fechaEfectivaAfiliacion.value = ''
  causal.value = ''
  mensaje.value = ''
  error.value = ''
  try {
    item.value = await fetchIncorporacionDirectorio(folio)
  } catch {
    item.value = null
  } finally {
    cargando.value = false
  }
}

watch(
  () => route.params.id,
  (id) => cargar(String(id ?? '')),
  { immediate: true },
)

const puedeResolver = computed(() => item.value?.estado === 'pendiente')

async function aprobar() {
  if (!item.value) return
  procesando.value = true
  error.value = ''
  try {
    item.value = await aprobarIncorporacion(item.value.id, {
      observacion: observacion.value.trim() || undefined,
      fecha_efectiva: fechaEfectivaAfiliacion.value || undefined,
    })
    mensaje.value = 'Incorporación aprobada. El socio queda activo con periodo de carencia.'
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'No fue posible aprobar.'
  } finally {
    procesando.value = false
  }
}

async function rechazar() {
  if (!item.value) return
  if (causal.value.trim().length < 8) {
    error.value = 'Indique una causal de al menos 8 caracteres.'
    return
  }
  procesando.value = true
  error.value = ''
  try {
    item.value = await rechazarIncorporacion(item.value.id, causal.value.trim())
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
  <p class="muted">
    <RouterLink to="/directorio/incorporaciones">← Volver a incorporaciones</RouterLink>
  </p>

  <p v-if="cargando" class="loading-state muted" role="status">Cargando solicitud…</p>
  <EmptyState v-else-if="!item" titulo="Solicitud no encontrada" descripcion="Verifique el folio en la bandeja." />

  <template v-else>
    <header class="revision-head">
      <div>
        <h1>Incorporación #{{ item.id }}</h1>
        <p class="muted">{{ item.nombre }} · {{ item.run }}</p>
      </div>
      <StatusBadge :texto="etiquetaSolicitud(item.estado)" :tono="tonoSolicitud(item.estado)" />
    </header>

    <p v-if="mensaje" class="callout callout--ok">{{ mensaje }}</p>
    <p v-if="error" class="form-error" role="alert">{{ error }}</p>

    <section class="panel">
      <div class="panel__body stack">
        <dl class="ficha">
          <dt>Grado</dt>
          <dd>{{ item.grado }}</dd>
          <dt>Calidad contractual</dt>
          <dd>{{ item.calidad_contractual === 'planta' ? 'Planta' : 'Contrata' }}</dd>
          <dt>Aceptación 4%</dt>
          <dd>{{ item.acepta_descuento_4 ? 'Sí' : 'No' }}</dd>
          <dt>Fecha solicitud</dt>
          <dd>{{ fechaCorta(item.fecha_solicitud ?? item.fecha) }}</dd>
          <dt v-if="item.fecha_resolucion_sesion">Fecha sesión / resolución</dt>
          <dd v-if="item.fecha_resolucion_sesion">{{ fechaCorta(item.fecha_resolucion_sesion) }}</dd>
        </dl>

        <div v-if="item.cargas.length">
          <h2 class="h3">Cargas familiares</h2>
          <ul class="list-plain">
            <li v-for="(carga, i) in item.cargas" :key="i">{{ carga.nombre }} · {{ carga.run }}</li>
          </ul>
        </div>
        <p v-else class="muted">Sin cargas familiares declaradas.</p>

        <ol v-if="item.timeline.length" class="timeline">
          <li v-for="(paso, i) in item.timeline" :key="i">
            <strong>{{ paso.titulo }}</strong> · {{ fechaCorta(paso.fecha) }}
            <span v-if="paso.detalle"> — {{ paso.detalle }}</span>
          </li>
        </ol>

        <template v-if="item.socio">
          <p><strong>Ingreso:</strong> {{ fechaCorta(item.socio.fecha_ingreso) }}</p>
          <p>
            <strong>Habilitación de beneficios:</strong>
            {{ fechaCorta(item.socio.fecha_habilitacion_beneficios) }}
          </p>
        </template>
      </div>
    </section>

    <div v-if="puedeResolver" class="stack" style="margin-top: 1rem">
      <label class="field">
        <span>Fecha efectiva de afiliación</span>
        <input v-model="fechaEfectivaAfiliacion" type="date" data-testid="inc-fecha-efectiva-afiliacion" />
        <span class="muted">Primer día de vigencia del socio y cargas (distinto de la fecha de sesión al aprobar).</span>
      </label>
      <label class="field">
        <span>Observación (opcional, al aprobar)</span>
        <textarea v-model="observacion" rows="2" />
      </label>
      <div class="actions">
        <button type="button" class="btn btn-primary" data-testid="incorporacion-aprobar" :disabled="procesando" @click="aprobar">
          Aprobar
        </button>
        <button type="button" class="btn btn-secondary" data-testid="incorporacion-rechazar" @click="panel = panel === 'rechazo' ? 'ninguno' : 'rechazo'">
          Rechazar
        </button>
      </div>
      <form v-if="panel === 'rechazo'" class="stack" @submit.prevent="rechazar">
        <label class="field">
          <span>Causal de rechazo</span>
          <textarea v-model="causal" data-testid="incorporacion-causal" required minlength="8" rows="3" />
        </label>
        <button type="submit" class="btn btn-secondary" data-testid="incorporacion-confirmar-rechazo" :disabled="procesando">Confirmar rechazo</button>
      </form>
    </div>
  </template>
</template>