<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { onMounted, ref } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import { fetchEventoAuditoria, fetchEventosAuditoria, type EventoAuditoriaResumen } from '../../api/auditoria'
import { usuario } from '../../composables/useSession'

const fechaDesde = ref('')
const fechaHasta = ref('')
const accion = ref('')
const modulo = ref('')
const eventos = ref<EventoAuditoriaResumen[]>([])
const cursor = ref<string | null>(null)
const nextCursor = ref<string | null>(null)
const detalle = ref<Awaited<ReturnType<typeof fetchEventoAuditoria>> | null>(null)
const cargando = ref(false)
const error = ref('')

const puedeConsultar = () =>
  (usuario.value?.capacidades_m11?.permisos ?? []).some((p) => p.codigo === 'auditoria.evento.consultar')

async function buscar(reset = true) {
  if (!puedeConsultar()) return
  cargando.value = true
  error.value = ''
  try {
    const resp = await fetchEventosAuditoria({
      fecha_desde: fechaDesde.value || undefined,
      fecha_hasta: fechaHasta.value || undefined,
      accion: accion.value || undefined,
      modulo: modulo.value || undefined,
      cursor: reset ? undefined : cursor.value ?? undefined,
      per_page: 20,
    })
    eventos.value = reset ? resp.data : [...eventos.value, ...resp.data]
    nextCursor.value = resp.meta.next_cursor
    cursor.value = resp.meta.next_cursor
    if (reset) detalle.value = null
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'No se pudo consultar la bitácora.'
  } finally {
    cargando.value = false
  }
}

async function abrirDetalle(id: string) {
  detalle.value = await fetchEventoAuditoria(id)
}

onMounted(() => {
  if (puedeConsultar()) void buscar(true)
})
</script>

<template>
  <PageHeader descripcion="Consulta de eventos M12 (solo lectura). Fechas civiles America/Santiago." />

  <p v-if="!puedeConsultar()" class="muted">Sin permiso auditoria.evento.consultar.</p>
  <p v-if="error" class="form-error" role="alert">{{ error }}</p>

  <section v-if="puedeConsultar()" class="card stack" data-testid="seccion-auditoria">
    <div class="filters filters--wrap">
      <label class="field">
        <span>Desde</span>
        <input v-model="fechaDesde" type="date" data-testid="filtro-auditoria-desde" />
      </label>
      <label class="field">
        <span>Hasta</span>
        <input v-model="fechaHasta" type="date" data-testid="filtro-auditoria-hasta" />
      </label>
      <label class="field">
        <span>Módulo</span>
        <input v-model="modulo" type="text" maxlength="8" data-testid="filtro-auditoria-modulo" />
      </label>
      <label class="field">
        <span>Acción</span>
        <input v-model="accion" type="search" data-testid="filtro-auditoria-accion" />
      </label>
      <button type="button" class="btn btn-primary" data-testid="auditoria-buscar" :disabled="cargando" @click="buscar(true)">
        Buscar
      </button>
    </div>

    <TableScroll acciones-fijas>
      <table class="table-compact">
      <thead>
        <tr>
          <th>Registrado</th>
          <th>Módulo</th>
          <th>Acción</th>
          <th></th>
        </tr>
      </thead>
      <tbody data-testid="auditoria-listado">
        <tr v-for="ev in eventos" :key="ev.event_id">
          <td>{{ ev.registrado_at }}</td>
          <td>{{ ev.modulo }}</td>
          <td>{{ ev.accion }}</td>
          <td>
            <button type="button" class="btn btn-secondary btn-sm" data-testid="auditoria-abrir" @click="abrirDetalle(ev.event_id)">
              Detalle
            </button>
          </td>
        </tr>
      </tbody>
    </table>
    </TableScroll>
    <button
      v-if="nextCursor"
      type="button"
      class="btn btn-secondary"
      data-testid="auditoria-siguiente"
      :disabled="cargando"
      @click="buscar(false)"
    >
      Más resultados
    </button>

    <section v-if="detalle" class="panel" data-testid="auditoria-detalle">
      <h3>{{ detalle.data.accion }}</h3>
      <p class="muted">ID {{ detalle.data.event_id }}</p>
      <pre class="code-block">{{ JSON.stringify(detalle.data.cambio, null, 2) }}</pre>
    </section>
  </section>
</template>