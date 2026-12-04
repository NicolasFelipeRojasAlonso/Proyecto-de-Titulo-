<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import { ApiError } from '../../api/client'
import {
  crearSolicitudReembolso,
  documentosPorTipo,
  fetchCupoSalud,
  previsualizarReembolso,
  type CupoSalud,
  type PrevisualizacionReembolso,
} from '../../api/reembolso'
import { clp, isoDiasAtras } from '../../utils/formato'

const tipos = [
  { id: 'medicamentos', label: 'Medicamentos' },
  { id: 'consulta', label: 'Consulta médica' },
  { id: 'examenes', label: 'Exámenes' },
  { id: 'programa', label: 'Programa médico' },
  { id: 'otros', label: 'Otros' },
]

interface Adjunto {
  requisito: string
  nombre: string
  file: File
}

const datos = reactive({
  tipo: 'medicamentos',
  beneficiario: 'socio',
  fecha: isoDiasAtras(7),
  monto: 25000,
  prevision: 'fonasa',
  declaracion: false,
})

const adjuntos = ref<Adjunto[]>([])
const folio = ref('')
const inputArchivo = ref<HTMLInputElement | null>(null)
const cupo = ref<CupoSalud | null>(null)
const cargandoCupo = ref(true)
const enviando = ref(false)
const errorEnvio = ref('')
const preview = ref<PrevisualizacionReembolso | null>(null)
const confirmarRecorte = ref(false)

const requisitos = computed(() => documentosPorTipo[datos.tipo] ?? [])

watch(
  () => datos.tipo,
  () => {
    adjuntos.value = []
  },
)

onMounted(async () => {
  try {
    cupo.value = await fetchCupoSalud()
  } catch {
    cupo.value = null
  } finally {
    cargandoCupo.value = false
  }
})

function tiene(requisito: string) {
  return adjuntos.value.some((item) => item.requisito === requisito)
}

function quitar(nombre: string) {
  adjuntos.value = adjuntos.value.filter((item) => item.nombre !== nombre)
}

function onArchivos(event: Event) {
  const input = event.target as HTMLInputElement
  const archivos = [...(input.files ?? [])]
  const pendientes = requisitos.value.filter((requisito) => !tiene(requisito))
  archivos.forEach((archivo, indice) => {
    const requisito = pendientes[indice]
    if (!requisito) return
    adjuntos.value = adjuntos.value.filter((a) => a.requisito !== requisito)
    adjuntos.value.push({ requisito, nombre: archivo.name, file: archivo })
  })
  input.value = ''
}

const carenciaOk = computed(() => cupo.value?.carencia_cumplida ?? false)

const fechaOk = computed(() => {
  if (!datos.fecha) return false
  const atencion = new Date(`${datos.fecha}T12:00:00`)
  const hoy = new Date()
  hoy.setHours(12, 0, 0, 0)
  const diff = (hoy.getTime() - atencion.getTime()) / 86400000
  return diff >= 0 && diff <= 30
})

const saldoDisponible = computed(() => cupo.value?.disponible ?? 0)
const saldoOk = computed(() => {
  if (datos.monto <= 0) return false
  if (datos.monto <= saldoDisponible.value) return true
  return preview.value !== null && preview.value.monto_reservable_clp > 0 && confirmarRecorte.value
})
const docsOk = computed(() => requisitos.value.every((requisito) => tiene(requisito)))

const puedeEnviar = computed(
  () =>
    !enviando.value &&
    carenciaOk.value &&
    datos.declaracion &&
    datos.beneficiario !== '' &&
    datos.prevision !== '' &&
    fechaOk.value &&
    saldoOk.value &&
    docsOk.value,
)

watch(
  () => [datos.monto, datos.fecha],
  () => {
    preview.value = null
    confirmarRecorte.value = false
  },
)

async function enviar() {
  if (enviando.value || !carenciaOk.value || !docsOk.value || !fechaOk.value || !datos.declaracion) return
  errorEnvio.value = ''
  enviando.value = true
  const archivos: Record<string, File> = {}
  adjuntos.value.forEach((a) => {
    archivos[a.requisito] = a.file
  })
  try {
  let vista = preview.value
  if (!vista) {
    vista = await previsualizarReembolso(datos.fecha, datos.monto)
    preview.value = vista
  }
  if (vista.requiere_confirmacion_recorte && !confirmarRecorte.value) {
    errorEnvio.value = `El gasto supera el disponible. Se reservarían ${clp(vista.monto_reservable_clp)} (recorte ${clp(vista.recorte_rn07_clp)}). Confirme abajo.`
    enviando.value = false
    return
  }
  if (vista.monto_reservable_clp <= 0) {
    errorEnvio.value = 'No hay cupo disponible para esta solicitud.'
    enviando.value = false
    return
  }
    const creada = await crearSolicitudReembolso(
      {
        tipo_prestacion: datos.tipo,
        fecha_prestacion: datos.fecha,
        monto_solicitado: datos.monto,
        prevision: datos.prevision,
      },
      archivos,
      {
        confirmarRecorte: confirmarRecorte.value || vista.requiere_confirmacion_recorte,
        disponibleEsperadoClp: vista.disponible_clp,
      },
    )
    folio.value = creada.id
    cupo.value = await fetchCupoSalud().catch(() => cupo.value)
  } catch (e) {
    errorEnvio.value = e instanceof ApiError ? e.message : 'No fue posible registrar la solicitud.'
  } finally {
    enviando.value = false
  }
}

function otra() {
  folio.value = ''
  errorEnvio.value = ''
  datos.tipo = 'medicamentos'
  datos.beneficiario = 'socio'
  datos.fecha = isoDiasAtras(7)
  datos.monto = 25000
  datos.prevision = 'fonasa'
  datos.declaracion = false
  adjuntos.value = []
}
</script>

<template>
  <PageHeader descripcion="Solicitud de reembolso de prestaciones de salud." />

  <section v-if="folio" class="success" role="status">
    <p class="muted">Solicitud registrada</p>
    <h2 style="font-size: 18px; font-weight: 600">Solicitud #{{ folio }}</h2>
    <p>La solicitud quedó registrada y será revisada por el directorio del comité.</p>
    <div class="actions">
      <button class="btn btn-primary" type="button" @click="otra">Crear otra solicitud</button>
    </div>
  </section>

  <form v-else class="panel" @submit.prevent="enviar">
    <div class="panel__body stack">
      <p v-if="cargandoCupo" class="loading-state note muted" role="status">Cargando cupo y antigüedad…</p>
      <p v-else-if="cupo" class="note">
        Saldo disponible: <strong>{{ clp(cupo.disponible) }}</strong> de
        {{ clp(cupo.anual) }} anuales
        <template v-if="cupo.reservado"> (reservado {{ clp(cupo.reservado) }})</template>
        · Ingreso: {{ cupo.fecha_ingreso }}.
      </p>
      <p v-else class="form-error" role="alert">No fue posible cargar el cupo. Verifique su conexión con el sistema.</p>

      <div class="form-section">
        <p class="form-section__title">Información de la prestación</p>
        <hr class="form-section__rule" />
      </div>

      <div class="form-grid">
        <label class="field">
          <span>Tipo de prestación</span>
          <select v-model="datos.tipo">
            <option v-for="tipo in tipos" :key="tipo.id" :value="tipo.id">{{ tipo.label }}</option>
          </select>
        </label>
        <label class="field">
          <span>Beneficiario</span>
          <select v-model="datos.beneficiario">
            <option value="socio">Socio</option>
            <option value="carga">Carga familiar</option>
          </select>
        </label>
        <label class="field">
          <span>Fecha de atención</span>
          <input v-model="datos.fecha" type="date" required />
        </label>
        <label class="field">
          <span>Monto pagado</span>
          <input v-model.number="datos.monto" type="number" min="1" step="1" required />
        </label>
        <label class="field">
          <span>Previsión</span>
          <select v-model="datos.prevision">
            <option value="fonasa">Fonasa</option>
            <option value="isapre">Isapre</option>
          </select>
        </label>
      </div>

      <div class="form-section">
        <p class="form-section__title">Documentos requeridos</p>
        <hr class="form-section__rule" />
        <div class="upload">
          <p>Según el tipo de prestación se solicitan estos respaldos (PDF o imagen).</p>
          <ul class="check-list">
            <li v-for="requisito in requisitos" :key="requisito" :class="tiene(requisito) ? 'ok' : ''">
              <span class="check-mark">{{ tiene(requisito) ? '✓' : '·' }}</span>
              <span>{{ requisito }}</span>
            </li>
          </ul>
          <div class="actions">
            <button class="btn btn-secondary" type="button" @click="inputArchivo?.click()">
              Seleccionar archivos
            </button>
            <input
              ref="inputArchivo"
              class="sr-only"
              type="file"
              multiple
              accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
              @change="onArchivos"
            />
          </div>
          <div v-if="adjuntos.length" class="chips">
            <span v-for="adjunto in adjuntos" :key="adjunto.nombre" class="chip">
              {{ adjunto.requisito }}: {{ adjunto.nombre }}
              <button type="button" :aria-label="`Quitar ${adjunto.nombre}`" @click="quitar(adjunto.nombre)">
                ×
              </button>
            </span>
          </div>
        </div>
      </div>

      <div class="form-section">
        <p class="form-section__title">Validaciones</p>
        <hr class="form-section__rule" />
        <ul class="check-list">
          <li :class="carenciaOk ? 'ok' : 'bad'">
            <span class="check-mark">{{ carenciaOk ? '✓' : '!' }}</span>
            Antigüedad mínima (6 meses)
          </li>
          <li :class="fechaOk ? 'ok' : 'bad'">
            <span class="check-mark">{{ fechaOk ? '✓' : '!' }}</span>
            Documento dentro de 30 días
          </li>
          <li :class="saldoOk ? 'ok' : 'bad'">
            <span class="check-mark">{{ saldoOk ? '✓' : '!' }}</span>
            Saldo anual disponible
          </li>
          <li :class="docsOk ? 'ok' : 'bad'">
            <span class="check-mark">{{ docsOk ? '✓' : '!' }}</span>
            Documentos requeridos
          </li>
        </ul>
        <p v-if="!carenciaOk && cupo" class="hint form-error">
          Debe cumplir seis meses continuos de antigüedad para solicitar reembolsos de salud.
        </p>
      </div>

      <label class="declaration">
        <input v-model="datos.declaracion" type="checkbox" />
        <span>Declaro que los antecedentes y documentos presentados son auténticos.</span>
      </label>

      <label
        v-if="preview?.requiere_confirmacion_recorte"
        class="declaration"
        data-testid="confirmar-recorte-rn07"
      >
        <input v-model="confirmarRecorte" type="checkbox" />
        <span>
          Acepto el recorte RN-07: se reservarán {{ clp(preview.monto_reservable_clp) }} de
          {{ clp(preview.gasto_admisible_clp) }} declarados ({{ clp(preview.recorte_rn07_clp) }} no cubiertos).
        </span>
      </label>

      <div class="actions">
        <button class="btn btn-primary" type="submit" :disabled="!puedeEnviar">
          {{ enviando ? 'Enviando…' : 'Enviar solicitud' }}
        </button>
      </div>
      <p v-if="errorEnvio" class="form-error" role="alert">{{ errorEnvio }}</p>
      <p v-else-if="!puedeEnviar && !enviando" class="hint">
        Complete la declaración y deje las validaciones en verde para enviar la solicitud.
      </p>
    </div>
  </form>
</template>

<style scoped>
.check-list li {
  align-items: center;
  flex-wrap: wrap;
}
</style>