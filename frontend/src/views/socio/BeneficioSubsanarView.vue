<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import PageHeader from '../../components/PageHeader.vue'
import { ApiError } from '../../api/client'
import {
  adjuntarDocumentoSubsanacionBeneficio,
  fetchBeneficioPoliticaSubsanacion,
  fetchBeneficiosSolicitudes,
  reenviarBeneficioSolicitud,
  type BeneficioSolicitud,
  type PoliticaSubsanacionBeneficio,
} from '../../api/beneficios'
import { clp } from '../../utils/formato'

const route = useRoute()
const router = useRouter()
const solicitudId = computed(() => Number(route.params.id))

const politica = ref<PoliticaSubsanacionBeneficio | null>(null)
const solicitud = ref<BeneficioSolicitud | null>(null)
const observacion = ref('')
const archivo = ref<File | null>(null)
const declaracion = ref(false)
const enviando = ref(false)
const errorEnvio = ref('')
const idemKey = ref(`m05-reenvio-${crypto.randomUUID()}`)

const puedeEnviar = computed(
  () =>
    !enviando.value &&
    declaracion.value &&
    archivo.value !== null &&
  solicitud.value?.estado?.toUpperCase() === 'OBSERVADA' &&
    politica.value?.habilitada === true,
)

onMounted(async () => {
  politica.value = await fetchBeneficioPoliticaSubsanacion()
  const lista = await fetchBeneficiosSolicitudes()
  const item = lista.find((s) => s.id === solicitudId.value)
  if (!item || item.estado.toUpperCase() !== 'OBSERVADA') {
    errorEnvio.value = 'La solicitud no está disponible para subsanación.'
    return
  }
  solicitud.value = item
  observacion.value = item.mensaje_socio ?? ''
})

async function enviar() {
  if (!solicitud.value || !archivo.value) return
  errorEnvio.value = ''
  enviando.value = true
  try {
    const proposito =
      solicitud.value.beneficio_codigo === 'ESCOLARIDAD' ? 'certificado_alumno_regular' : 'certificado_nacimiento'
    const doc = await adjuntarDocumentoSubsanacionBeneficio(solicitud.value.id, proposito, archivo.value)
    await reenviarBeneficioSolicitud(
      solicitud.value.id,
      {
        revision_expediente_esperada: solicitud.value.revision_expediente ?? 1,
        evidencia_declaracion_id: politica.value?.evidencia_declaracion_id ?? 1041,
        declaracion_subsanacion: true,
        documento_ids: [doc.documento_id],
      },
      idemKey.value,
    )
    await router.push('/socio/beneficios/solicitudes')
  } catch (err) {
    errorEnvio.value = err instanceof ApiError ? err.message : 'No fue posible reenviar la solicitud.'
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <PageHeader
    :descripcion="`Subsanación expediente beneficio #${solicitud?.folio ?? solicitudId}. Mantiene folio y regla congelada (PV-10 sintética).`"
  />

  <p v-if="observacion" class="callout">
    <strong>Observación del Comité</strong>
    {{ observacion }}
  </p>

  <p v-if="solicitud?.importe_calculado_clp != null" class="muted">
    Importe congelado: {{ clp(solicitud.importe_calculado_clp) }}
  </p>

  <p v-if="errorEnvio" class="error" role="alert">{{ errorEnvio }}</p>

  <div v-if="solicitud" class="stack">
    <label class="field">
      <span>Documento corregido</span>
      <input type="file" accept="application/pdf" @change="archivo = ($event.target as HTMLInputElement).files?.[0] ?? null" />
    </label>

    <label class="check">
      <input v-model="declaracion" type="checkbox" />
      Declaro que subsano los antecedentes observados según la evidencia PV-10.
    </label>

    <button type="button" class="primary" :disabled="!puedeEnviar" @click="enviar">
      {{ enviando ? 'Enviando…' : 'Reenviar solicitud' }}
    </button>
  </div>
</template>