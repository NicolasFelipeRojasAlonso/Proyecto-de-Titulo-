<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { ApiError } from '../../api/client'
import {
  enviarSolicitudIncorporacion,
  fetchEstadoIncorporacion,
  type CargaIncorporacion,
  type Incorporacion,
} from '../../api/incorporacion'
import { etiquetaSolicitud, fechaCorta, tonoSolicitud } from '../../utils/formato'

const cargando = ref(true)
const puedeSolicitar = ref(false)
const solicitud = ref<Incorporacion | null>(null)
const advertenciaPeriodo = ref<string | null>(null)
const error = ref('')
const erroresCarga = ref<Record<number, string>>({})
const enviando = ref(false)
const folioNuevo = ref('')

const form = reactive({
  nombre: '',
  run: '',
  grado: '',
  calidad_contractual: 'planta' as 'planta' | 'contrata',
  acepta_descuento_4: false,
})

const cargas = ref<CargaIncorporacion[]>([])
const cargaNueva = reactive({ nombre: '', run: '' })

onMounted(async () => {
  try {
    const estado = await fetchEstadoIncorporacion()
    solicitud.value = estado.solicitud
    puedeSolicitar.value = estado.puede_solicitar
    advertenciaPeriodo.value = estado.advertencia_periodo ?? null
    if (estado.solicitud?.estado === 'pendiente' || estado.solicitud?.estado === 'rechazada') {
      puedeSolicitar.value = estado.puede_solicitar
    }
  } catch {
    error.value = 'No fue posible cargar el estado de incorporación.'
  } finally {
    cargando.value = false
  }
})

function agregarCarga() {
  error.value = ''
  const runNuevo = cargaNueva.run.trim()
  if (runNuevo && cargas.value.some((c) => c.run.replace(/\W/g, '') === runNuevo.replace(/\W/g, ''))) {
    error.value = 'Ese RUN ya está en el listado de cargas.'
    return
  }
  cargas.value.push({ nombre: cargaNueva.nombre.trim(), run: runNuevo })
  cargaNueva.nombre = ''
  cargaNueva.run = ''
}

function mapearErroresCarga(errores?: Record<string, string[]>) {
  erroresCarga.value = {}
  if (!errores) return
  for (const [campo, mensajes] of Object.entries(errores)) {
    const m = /^cargas\.(\d+)\./.exec(campo)
    if (m && mensajes[0]) erroresCarga.value[Number(m[1])] = mensajes[0]
  }
}

function quitarCarga(indice: number) {
  cargas.value.splice(indice, 1)
}

async function enviar() {
  error.value = ''
  erroresCarga.value = {}
  if (!form.acepta_descuento_4) {
    error.value = 'Debe aceptar el descuento del 4% por planilla.'
    return
  }
  enviando.value = true
  try {
    const creada = await enviarSolicitudIncorporacion({
      nombre: form.nombre.trim(),
      run: form.run.trim(),
      grado: form.grado.trim(),
      calidad_contractual: form.calidad_contractual,
      acepta_descuento_4: true,
      cargas: cargas.value,
    })
    solicitud.value = creada
    folioNuevo.value = creada.id
    puedeSolicitar.value = false
  } catch (e) {
    if (e instanceof ApiError) {
      mapearErroresCarga(e.errors)
      error.value = Object.keys(erroresCarga.value).length > 0 ? '' : e.message
    } else {
      error.value = 'No fue posible enviar la solicitud.'
    }
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <PageHeader descripcion="Solicitud digital de incorporación al Comité de Bienestar y seguimiento." />

  <p v-if="cargando" class="loading-state muted" role="status">Cargando…</p>
  <p v-else-if="error" class="form-error" role="alert">{{ error }}</p>

  <template v-else>
    <p v-if="advertenciaPeriodo" class="callout callout--info">{{ advertenciaPeriodo }}</p>

    <section v-if="folioNuevo || solicitud" class="card card--hero stack">
      <div class="card__head">
        <h2 class="card__title">Estado de mi incorporación</h2>
        <StatusBadge
          v-if="solicitud"
          :texto="etiquetaSolicitud(solicitud.estado)"
          :tono="tonoSolicitud(solicitud.estado)"
        />
      </div>
      <template v-if="solicitud">
        <p><strong>Folio:</strong> #{{ solicitud.id }}</p>
        <p><strong>Fecha:</strong> {{ fechaCorta(solicitud.fecha) }}</p>
        <p><strong>Calidad contractual:</strong> {{ solicitud.calidad_contractual }}</p>
        <p v-if="solicitud.observacion_resolucion" data-testid="inc-resolucion-causal">
          <strong>Resolución:</strong> {{ solicitud.observacion_resolucion }}
        </p>
        <div v-if="solicitud.cargas.length" class="stack">
          <h3 class="h3">Cargas familiares declaradas</h3>
          <ul class="list-plain">
            <li v-for="(carga, i) in solicitud.cargas" :key="i">{{ carga.nombre }} · {{ carga.run }}</li>
          </ul>
        </div>
        <div v-if="solicitud.socio" class="stack">
          <p><strong>Ingreso al comité:</strong> {{ fechaCorta(solicitud.socio.fecha_ingreso) }}</p>
          <p>
            <strong>Beneficios habilitados desde:</strong>
            {{ fechaCorta(solicitud.socio.fecha_habilitacion_beneficios) }}
          </p>
        </div>
        <ol v-if="solicitud.timeline.length" class="timeline">
          <li v-for="(paso, i) in solicitud.timeline" :key="i">
            <strong>{{ paso.titulo }}</strong> · {{ fechaCorta(paso.fecha) }}
            <span v-if="paso.detalle" class="muted"> — {{ paso.detalle }}</span>
          </li>
        </ol>
      </template>
    </section>

    <form v-if="puedeSolicitar && (!solicitud || solicitud.estado === 'rechazada')" class="card stack" @submit.prevent="enviar">
      <h2 class="card__title">Nueva solicitud</h2>
      <label class="field">
        <span>Nombre completo</span>
        <input v-model="form.nombre" data-testid="inc-nombre" required minlength="3" autocomplete="name" />
      </label>
      <label class="field">
        <span>RUN</span>
        <input v-model="form.run" data-testid="inc-run" required placeholder="12.345.678-5" />
      </label>
      <label class="field">
        <span>Grado</span>
        <input v-model="form.grado" data-testid="inc-grado" required minlength="2" />
      </label>
      <label class="field">
        <span>Calidad contractual</span>
        <select v-model="form.calidad_contractual" data-testid="inc-calidad" required>
          <option value="planta">Planta</option>
          <option value="contrata">Contrata</option>
        </select>
      </label>
      <label class="checkbox">
        <input v-model="form.acepta_descuento_4" type="checkbox" />
        <span>Acepto el descuento mensual del 4% por planilla destinado al Comité de Bienestar.</span>
      </label>

      <div class="stack">
        <h3 class="h3">Cargas familiares (opcional)</h3>
        <div class="filters">
          <label class="field">
            <span>Nombre</span>
            <input v-model="cargaNueva.nombre" />
          </label>
          <label class="field">
            <span>RUN</span>
            <input v-model="cargaNueva.run" />
          </label>
          <button type="button" class="btn btn-secondary" @click="agregarCarga">Agregar carga</button>
        </div>
        <ul v-if="cargas.length" class="list-plain" data-testid="inc-cargas-lista">
          <li v-for="(carga, i) in cargas" :key="i" class="list-row stack" :data-testid="`carga-row-${i}`">
            <span>{{ carga.nombre || '—' }} · {{ carga.run || '—' }}</span>
            <p v-if="erroresCarga[i]" class="form-error" role="alert" :data-testid="`carga-error-${i}`">{{ erroresCarga[i] }}</p>
            <button type="button" class="btn btn-link" @click="quitarCarga(i)">Quitar</button>
          </li>
        </ul>
      </div>

      <p v-if="Object.keys(erroresCarga).length" class="form-error" role="alert">
        Revise las cargas marcadas; el resto del formulario se mantiene.
      </p>
      <button type="submit" class="btn btn-primary" data-testid="inc-enviar" :disabled="enviando">
        {{ enviando ? 'Enviando…' : 'Enviar solicitud' }}
      </button>
    </form>

    <p v-else-if="!puedeSolicitar && !solicitud" class="muted">
      Su cuenta ya cuenta con socio activo o no está habilitada para incorporación.
    </p>
  </template>
</template>