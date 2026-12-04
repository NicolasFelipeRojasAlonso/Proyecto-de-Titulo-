<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import PageHeader from '../../components/PageHeader.vue'
import { fetchBandejaAntiguedad, type FilaAntiguedad } from '../../api/alertasAntiguedad'

const filas = ref<FilaAntiguedad[]>([])
const total = ref(0)
const politicaVigente = ref(true)
const tipo = ref('')
const nivel = ref('')
const cargando = ref(false)

const contadorExpedientes = computed(() => total.value)

function claseNivel(nivel: string | null): string {
  if (!nivel) return 'nivel--neutro'
  if (nivel === 'REZAGO') return 'nivel--rezago'
  if (nivel === 'ATENCION') return 'nivel--atencion'
  if (nivel === 'SEGUIMIENTO') return 'nivel--seguimiento'
  return 'nivel--neutro'
}

async function cargar() {
  cargando.value = true
  try {
    const res = await fetchBandejaAntiguedad({
      tipo: tipo.value || undefined,
      nivel: nivel.value || undefined,
    })
    filas.value = res.data
    total.value = res.meta.total_expedientes
    politicaVigente.value = res.meta.politica_antiguedad_vigente
  } finally {
    cargando.value = false
  }
}

onMounted(() => void cargar())
</script>

<template>
  <PageHeader
    :descripcion="`Bandeja de antigüedad · ${contadorExpedientes} expediente(s) pendiente(s) · actualizado al consultar`"
    data-testid="m15-bandeja-header"
  />

  <div class="panel">
    <div class="panel__body stack filtros">
      <label>
        Tipo
        <select v-model="tipo" data-testid="m15-filtro-tipo" @change="cargar">
          <option value="">Todos</option>
          <option value="SALUD">Salud (M04)</option>
          <option value="BENEFICIO">Beneficios (M05)</option>
          <option value="INCORPORACION">Incorporación (M02)</option>
        </select>
      </label>
      <label>
        Nivel
        <select v-model="nivel" data-testid="m15-filtro-nivel" @change="cargar">
          <option value="">Todos</option>
          <option value="SIN_NIVEL">Sin nivel</option>
          <option value="SEGUIMIENTO">Seguimiento</option>
          <option value="ATENCION">Atención</option>
          <option value="REZAGO">Rezago</option>
        </select>
      </label>
      <p v-if="!politicaVigente" class="muted" data-testid="m15-sin-politica">
        Política RF-20 no publicada: se muestran días verificables sin nivel.
      </p>
    </div>
  </div>

  <div class="stack" data-testid="m15-bandeja-lista">
    <article v-for="f in filas" :key="f.folio" class="panel" :data-testid="'m15-fila-' + f.folio">
      <div class="panel__body fila">
        <div>
          <strong>{{ f.folio }}</strong>
          <span class="muted"> · {{ f.tipo }} · {{ f.estado }}</span>
          <p>
            <span :class="['nivel', claseNivel(f.nivel)]" data-testid="m15-nivel-texto">{{ f.nivel_texto }}</span>
            <span v-if="f.antiguedad_disponible" class="muted"> · {{ f.dias_pendientes }} días</span>
          </p>
        </div>
        <RouterLink v-if="f.destino.path" class="btn btn-secondary btn-sm" :to="f.destino.path">Revisar</RouterLink>
      </div>
    </article>
    <p v-if="!cargando && filas.length === 0" class="muted">No hay expedientes pendientes en su ámbito.</p>
  </div>
</template>

<style scoped>
.filtros {
  display: flex;
  flex-wrap: wrap;
  gap: 1rem;
}
.fila {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  flex-wrap: wrap;
}
.nivel--seguimiento {
  color: var(--brand-primary);
}
.nivel--atencion {
  color: #c77800;
}
.nivel--rezago {
  color: #b42318;
}
.nivel--neutro {
  color: inherit;
}
</style>