<script setup lang="ts">
import { ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import EmptyState from '../../components/EmptyState.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import SocioFichaCartolaPanel from '../../components/SocioFichaCartolaPanel.vue'
import SocioFichaCargasPanel from '../../components/SocioFichaCargasPanel.vue'
import { fetchSocioDirectorio, type SocioDirectorio } from '../../api/socios'
import { etiquetaSocio, fechaCorta, tonoSocio } from '../../utils/formato'

const route = useRoute()
const socio = ref<SocioDirectorio | null>(null)
const cargando = ref(false)

async function cargar(id: string) {
  cargando.value = true
  socio.value = null
  try {
    socio.value = await fetchSocioDirectorio(Number(id))
  } catch {
    socio.value = null
  } finally {
    cargando.value = false
  }
}

watch(
  () => route.params.id,
  (id) => cargar(String(id ?? '')),
  { immediate: true },
)

function etiquetaCalidad(valor?: string | null) {
  if (valor === 'planta') return 'Planta'
  if (valor === 'contrata') return 'Contrata'
  return valor ?? '—'
}
</script>

<template>
  <p class="muted">
    <RouterLink to="/directorio/socios">← Volver a socios</RouterLink>
  </p>

  <p v-if="cargando" class="loading-state muted" role="status">Cargando ficha…</p>
  <EmptyState v-else-if="!socio" titulo="Socio no encontrado" descripcion="Verifique el identificador en la nómina." />

  <template v-else>
    <header class="revision-head">
      <div>
        <h1>{{ socio.nombre }}</h1>
        <p class="muted">{{ socio.run }}</p>
      </div>
      <div class="stack" style="align-items: flex-end">
        <StatusBadge :texto="etiquetaSocio(socio.estado)" :tono="tonoSocio(socio.estado)" />
        <StatusBadge
          :texto="socio.carencia_estado === 'cumplida' ? 'Carencia cumplida' : 'Carencia vigente'"
          :tono="socio.carencia_cumplida ? 'agro' : 'energia'"
        />
      </div>
    </header>

    <section class="panel">
      <div class="panel__body stack">
        <dl class="ficha">
          <dt>Grado</dt>
          <dd>{{ socio.grado ?? '—' }}</dd>
          <dt>Calidad contractual</dt>
          <dd>{{ etiquetaCalidad(socio.calidad_contractual) }}</dd>
          <dt>Fecha de ingreso</dt>
          <dd>{{ fechaCorta(socio.fecha_ingreso) }}</dd>
          <dt>Habilitación de beneficios</dt>
          <dd>{{ socio.fecha_habilitacion_beneficios ? fechaCorta(socio.fecha_habilitacion_beneficios) : '—' }}</dd>
          <dt>Unidad</dt>
          <dd>{{ socio.unidad ?? '—' }}</dd>
          <dt>Previsión</dt>
          <dd>{{ socio.prevision ?? '—' }}</dd>
          <dt>Correo</dt>
          <dd>{{ socio.email ?? '—' }}</dd>
          <dt>Incorporación origen</dt>
          <dd>
            <RouterLink
              v-if="socio.incorporacion_folio"
              :to="`/directorio/incorporaciones/${socio.incorporacion_folio}`"
            >
              #{{ socio.incorporacion_folio }}
            </RouterLink>
            <span v-else class="muted">Sin solicitud de incorporación vinculada</span>
          </dd>
        </dl>

        <p v-if="!socio.cargas?.length" class="muted">Sin cargas familiares registradas.</p>
      </div>
    </section>

    <SocioFichaCargasPanel
      v-if="socio.id && socio.cargas?.length"
      :socio-id="socio.id"
      :cargas-iniciales="
        socio.cargas.map((c) => ({
          id: c.id ?? 0,
          nombre: c.nombre,
          run: c.run,
          estado: c.estado,
          revision_identidad: c.revision_identidad ?? 1,
        }))
      "
    />

    <SocioFichaCartolaPanel v-if="socio.id" :socio-id="socio.id" />
  </template>
</template>