<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import PageHeader from '../../components/PageHeader.vue'
import { ApiError } from '../../api/client'
import {
  fetchPoliticaSubsanacion,
  fetchMisSolicitudes,
  previsualizarReembolso,
  reenviarSolicitudReembolso,
  type PoliticaSubsanacionPv10,
  type PrevisualizacionReembolso,
} from '../../api/reembolso'
import { clp } from '../../utils/formato'
const route = useRoute()
const router = useRouter()
const folio = computed(() => String(route.params.folio ?? ''))

const politica = ref<PoliticaSubsanacionPv10 | null>(null)
const monto = ref(25_000)
const revision = ref(1)
const fechaPrestacion = ref('')
const observacion = ref('')
const preview = ref<PrevisualizacionReembolso | null>(null)
const declaracion = ref(false)
const confirmarRecorte = ref(false)
const enviando = ref(false)
const errorEnvio = ref('')
const idemKey = ref(`m04-reenvio-${crypto.randomUUID()}`)

const puedeEnviar = computed(
  () =>
    !enviando.value &&
    declaracion.value &&
    monto.value > 0 &&
    revision.value > 0 &&
    politica.value?.habilitada === true,
)

onMounted(async () => {
  politica.value = await fetchPoliticaSubsanacion()
  const lista = await fetchMisSolicitudes()
  const item = lista.find((s) => s.id === folio.value)
  if (!item || item.estado !== 'observada') {
    errorEnvio.value = 'La solicitud no está disponible para subsanación.'
    return
  }
  revision.value = item.revisionExpediente ?? 1
  fechaPrestacion.value = item.fecha
  observacion.value = item.ultimaObservacion ?? ''
  monto.value = item.monto > 0 ? item.monto : 25_000
})

async function actualizarPreview() {
  if (!fechaPrestacion.value || monto.value <= 0) {
    preview.value = null
    return
  }
  try {
    preview.value = await previsualizarReembolso(fechaPrestacion.value, monto.value)
  } catch {
    preview.value = null
  }
}

async function enviar() {
  errorEnvio.value = ''
  enviando.value = true
  try {
    await actualizarPreview()
    await reenviarSolicitudReembolso(
      folio.value,
      {
        monto_solicitado: monto.value,
        revision_expediente_esperada: revision.value,
        evidencia_declaracion_id: politica.value?.evidencia_declaracion_id ?? 1040,
        declaracion_subsanacion: true,
        confirmar_recorte: confirmarRecorte.value,
        disponible_esperado_clp: preview.value?.disponible_clp,
      },
      {},
      idemKey.value,
    )
    await router.push('/socio/solicitudes')
  } catch (err) {
    errorEnvio.value = err instanceof ApiError ? err.message : 'No fue posible reenviar la solicitud.'
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <PageHeader
    :descripcion="`Subsanación del expediente #${folio}. Mantiene folio, fecha de prestación y antecedentes.`"
  />

  <p v-if="observacion" class="callout">
    <strong>Última observación del Comité</strong>
    {{ observacion }}
  </p>

  <form class="form-panel" @submit.prevent="enviar">
    <label>
      Monto corregido (CLP)
      <input v-model.number="monto" type="number" min="1" step="1000" @change="actualizarPreview" />
    </label>

    <p v-if="preview" class="muted">
      Cupo: disponible {{ clp(preview.disponible_clp) }}, reservable {{ clp(preview.monto_reservable_clp) }}
      <span v-if="preview.requiere_confirmacion_recorte">
        · recorte RN-07 {{ clp(preview.recorte_rn07_clp) }}
      </span>
    </p>

    <label v-if="preview?.requiere_confirmacion_recorte" class="check">
      <input v-model="confirmarRecorte" type="checkbox" />
      Confirmo el recorte RN-07 según el cupo disponible.
    </label>

    <label class="check">
      <input v-model="declaracion" type="checkbox" required />
      Declaro que la información y documentos subsanados son fiel reflejo de la prestación (PV-10 sintético).
    </label>

    <p v-if="errorEnvio" class="form-error" role="alert">{{ errorEnvio }}</p>

    <div class="form-actions">
      <button type="button" class="btn btn-ghost" @click="router.back()">Cancelar</button>
      <button type="submit" class="btn btn-primary" :disabled="!puedeEnviar">Reenviar a revisión</button>
    </div>
  </form>
</template>