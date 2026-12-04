<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import {
  fetchBeneficioExpediente,
  resolverBeneficio,
  tomarBeneficio,
  votarBeneficio,
  type BeneficioExpediente,
} from '../../api/beneficiosDirectorio'
import { clp } from '../../utils/formato'

const route = useRoute()
const expediente = ref<BeneficioExpediente | null>(null)
const cargando = ref(false)
const error = ref('')
const mensaje = ref('')
const causal = ref('Acta sintética PV-03 · demostración')
const nota = ref('')
const mensajeSocio = ref('Su solicitud de beneficio fue aprobada por el Comité.')
const mensajeObservacion = ref('Adjunte antecedentes corregidos según observación del Comité.')
const procesando = ref(false)

const esColegiada = computed(
  () => expediente.value?.votacion?.modalidad_resolucion === 'COLEGIADA_SYNTH',
)
const quorumOk = computed(() => {
  const v = expediente.value?.votacion
  if (!v || !esColegiada.value) return true
  return v.favorables_revision_vigente >= v.quorum_favorables_requerido
})

const puedeTomar = computed(() => expediente.value?.estado === 'PENDIENTE')
const puedeResolver = computed(() => expediente.value?.estado === 'EN_REVISION')

async function cargar(id: number) {
  cargando.value = true
  error.value = ''
  try {
    expediente.value = await fetchBeneficioExpediente(id)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'No se pudo cargar el expediente.'
    expediente.value = null
  } finally {
    cargando.value = false
  }
}

watch(
  () => route.params.id,
  (id) => cargar(Number(id)),
  { immediate: true },
)

async function tomar() {
  if (!expediente.value?.revision_expediente) return
  procesando.value = true
  try {
    expediente.value = await tomarBeneficio(expediente.value.id, expediente.value.revision_expediente)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Error al tomar.'
  } finally {
    procesando.value = false
  }
}

async function votarFavorable() {
  if (!expediente.value?.revision_expediente) return
  procesando.value = true
  error.value = ''
  try {
    await votarBeneficio(
      expediente.value.id,
      {
        revision_expediente_esperada: expediente.value.revision_expediente,
        posicion: 'favor',
        evidencia_acta_id: 100,
      },
      `voto-${expediente.value.id}-${expediente.value.revision_expediente}-${crypto.randomUUID()}`,
    )
    expediente.value = await fetchBeneficioExpediente(expediente.value.id)
    mensaje.value = `Voto favorable registrado (revisión ${expediente.value.revision_expediente}).`
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'No se pudo registrar el voto.'
  } finally {
    procesando.value = false
  }
}

async function observar() {
  if (!expediente.value?.revision_expediente) return
  procesando.value = true
  try {
    const data = await resolverBeneficio(
      expediente.value.id,
      {
        decision: 'observar',
        revision_expediente_esperada: expediente.value.revision_expediente,
        causal: causal.value,
        mensaje_socio: mensajeObservacion.value,
        nota_interna: nota.value || undefined,
      },
      `ui-obs-${expediente.value.id}`,
    )
    expediente.value = { ...expediente.value, ...data }
    mensaje.value = 'Expediente observado.'
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Error al observar.'
  } finally {
    procesando.value = false
  }
}

async function aprobar() {
  if (!expediente.value?.revision_expediente) return
  procesando.value = true
  mensaje.value = ''
  try {
    const data = await resolverBeneficio(
      expediente.value.id,
      {
        decision: 'aprobar',
        revision_expediente_esperada: expediente.value.revision_expediente,
        causal: causal.value,
        mensaje_socio: mensajeSocio.value,
        nota_interna: nota.value || undefined,
        evidencia_id: 100,
      },
      `ui-apr-${expediente.value.id}-${expediente.value.revision_expediente}`,
    )
    expediente.value = { ...expediente.value, ...data, entrega_m09: data.entrega_m09 ?? null }
    mensaje.value = `Aprobada · ${data.folio} · entrega M09 ${data.entrega_m09?.estado ?? ''}`
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Error al resolver.'
  } finally {
    procesando.value = false
  }
}
</script>

<template>
  <PageHeader descripcion="Revisión de beneficio · importe congelado del envío." />
  <p v-if="error" class="error" role="alert">{{ error }}</p>
  <p v-if="mensaje" class="success" role="status">{{ mensaje }}</p>
  <p v-if="cargando" class="loading-state muted" role="status">Cargando…</p>

  <section v-if="expediente" class="panel stack">
    <header class="panel__head">
      <h2 class="panel__title">{{ expediente.folio ?? expediente.id }}</h2>
      <StatusBadge :texto="expediente.estado" tono="agro" />
    </header>
    <p><strong>Socio:</strong> {{ expediente.socio.nombre }} ({{ expediente.socio.run }})</p>
    <p><strong>Beneficio:</strong> {{ expediente.beneficio_codigo }} · evento {{ expediente.fecha_evento }}</p>
    <p data-testid="importe-congelado">
      Importe congelado: <strong>{{ clp(expediente.importe_calculado_clp ?? 0) }}</strong>
      <span class="muted"> (base {{ clp(expediente.base_clp ?? 0) }} × {{ expediente.tasa_pct }} %)</span>
    </p>
    <p class="muted">Revisión expediente {{ expediente.revision_expediente }}</p>
    <p v-if="esColegiada" data-testid="votacion-colegiada" class="callout">
      Modalidad colegiada (PV-03 sintética). Votos favorables revisión vigente:
      {{ expediente.votacion?.favorables_revision_vigente ?? 0 }} /
      {{ expediente.votacion?.quorum_favorables_requerido ?? 2 }}
    </p>
    <ul v-if="expediente.votacion?.historial_por_revision?.length" data-testid="historial-votos">
      <li v-for="bloque in expediente.votacion.historial_por_revision" :key="bloque.revision_expediente">
        Revisión {{ bloque.revision_expediente }}: {{ bloque.votos.length }} voto(s)
      </li>
    </ul>

    <div class="actions">
      <button v-if="puedeTomar" class="btn btn-secondary" type="button" data-testid="btn-tomar" :disabled="procesando" @click="tomar">
        Tomar para revisión
      </button>
      <button
        v-if="puedeResolver && esColegiada"
        class="btn btn-secondary"
        type="button"
        data-testid="btn-votar-favor"
        :disabled="procesando"
        @click="votarFavorable"
      >
        Registrar voto favorable
      </button>
      <button
        v-if="puedeResolver"
        class="btn btn-secondary"
        type="button"
        data-testid="btn-observar"
        :disabled="procesando"
        @click="observar"
      >
        Observar
      </button>
      <button
        v-if="puedeResolver"
        class="btn btn-primary"
        type="button"
        data-testid="btn-aprobar"
        :disabled="procesando || (esColegiada && !quorumOk)"
        @click="aprobar"
      >
        Aprobar con acta sintética
      </button>
      <RouterLink class="btn btn-secondary" to="/directorio/beneficios">Volver a bandeja</RouterLink>
    </div>
  </section>
</template>