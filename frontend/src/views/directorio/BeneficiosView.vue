<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import {
  confirmarVacacionesActo,
  listarBeneficiosDirectorio,
  type BeneficioBandejaItem,
} from '../../api/beneficiosDirectorio'
import { ApiError } from '../../api/client'
import { fetchSociosDirectorio, type SocioDirectorio } from '../../api/socios'
import { clp, fechaCorta } from '../../utils/formato'

const items = ref<BeneficioBandejaItem[]>([])
const socios = ref<SocioDirectorio[]>([])
const cargando = ref(true)
const error = ref('')
const vacacionesSocioId = ref<number | ''>('')
const vacacionesDecretoRef = ref('DEC-VAC-2026-01')
const vacacionesRespaldoId = ref(7101)
const vacacionesMensaje = ref('')
const vacacionesError = ref('')
const vacacionesDuplicado = ref('')
const vacacionesImporte = ref<number | null>(null)
const IMPORTE_REF_VAC = 60_151

onMounted(async () => {
  try {
    const [res, listaSocios] = await Promise.all([listarBeneficiosDirectorio(1), fetchSociosDirectorio()])
    items.value = res.data
    socios.value = listaSocios
    const elena = listaSocios.find((s) => s.run === '12.345.678-5')
    if (elena) vacacionesSocioId.value = elena.id
    actualizarImporteReferencia()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Error al cargar bandeja.'
  } finally {
    cargando.value = false
  }
})

function actualizarImporteReferencia() {
  vacacionesImporte.value = vacacionesRespaldoId.value === 7103 ? null : IMPORTE_REF_VAC
}

async function confirmarVacaciones() {
  vacacionesError.value = ''
  vacacionesDuplicado.value = ''
  vacacionesMensaje.value = ''
  if (vacacionesSocioId.value === '') {
    vacacionesError.value = 'Seleccione un socio.'
    return
  }
  try {
    const res = await confirmarVacacionesActo(
      {
        socio_id: Number(vacacionesSocioId.value),
        periodo_clave: '2026-01',
        decreto_ref: vacacionesDecretoRef.value.trim(),
        respaldo_documento_id: vacacionesRespaldoId.value,
        fecha_referencia_regla: '2026-01-15',
        evidencia_acta_id: 100,
      },
      `ui-m05-vac-${vacacionesSocioId.value}-${Date.now()}`,
    )
    vacacionesImporte.value = res.data.importe_clp
    vacacionesMensaje.value = `Acto confirmado: ${clp(res.data.importe_clp)} (días hábiles: ${res.data.dias_habiles_continuos}).`
  } catch (e) {
    if (e instanceof ApiError && e.code === 'OTORGAMIENTO_DUPLICADO') {
      vacacionesDuplicado.value = e.message
      return
    }
    vacacionesError.value = e instanceof Error ? e.message : 'No se pudo confirmar el acto.'
  }
}
</script>

<template>
  <PageHeader descripcion="Solicitudes de beneficios y acto individual Vacaciones (Directorio)." />

  <section class="panel panel__body" data-testid="m05-vacaciones-acto-panel">
    <h2 class="h3">Acto individual — Vacaciones</h2>
    <p class="muted">Perfil sintético: decreto autorizado y evidencia privada (local/testing).</p>
    <div class="vacaciones-form">
      <label>
        Socio
        <select v-model="vacacionesSocioId" data-testid="m05-vacaciones-socio">
          <option value="">—</option>
          <option v-for="s in socios" :key="s.id" :value="s.id">{{ s.nombre }} ({{ s.run }})</option>
        </select>
      </label>
      <label>
        Decreto ref.
        <input v-model="vacacionesDecretoRef" type="text" data-testid="m05-vacaciones-decreto" />
      </label>
      <label>
        Respaldo (ID evidencia)
        <input
          v-model.number="vacacionesRespaldoId"
          type="number"
          min="1"
          data-testid="m05-vacaciones-respaldo"
          @change="actualizarImporteReferencia"
        />
      </label>
      <p data-testid="m05-vacaciones-importe" class="muted">
        Importe calculado (servidor, GRADO_15 × 15 %):
        {{ vacacionesImporte != null ? clp(vacacionesImporte) : `referencia ${clp(IMPORTE_REF_VAC)}` }}
      </p>
      <button type="button" class="btn" data-testid="m05-vacaciones-confirmar" @click="confirmarVacaciones">Confirmar acto</button>
    </div>
    <p v-if="vacacionesMensaje" class="muted">{{ vacacionesMensaje }}</p>
    <p v-if="vacacionesError" class="form-error" role="alert">{{ vacacionesError }}</p>
    <p v-if="vacacionesDuplicado" class="form-error" data-testid="m05-vacaciones-duplicado" role="alert">{{ vacacionesDuplicado }}</p>
  </section>

  <p v-if="error" class="error" role="alert">{{ error }}</p>
  <p v-if="cargando" class="loading-state muted" role="status">Cargando bandeja…</p>

  <TableScroll acciones-fijas v-else class="table-wrap">
    <table class="data" data-testid="bandeja-beneficios">
      <thead>
        <tr>
          <th>Folio</th>
          <th>Socio</th>
          <th>Beneficio</th>
          <th>Evento</th>
          <th>Importe</th>
          <th>Estado</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in items" :key="row.id">
          <td>{{ row.folio ?? row.id }}</td>
          <td>{{ row.socio.nombre }}</td>
          <td>{{ row.beneficio_codigo }}</td>
          <td>{{ fechaCorta(row.fecha_evento ?? '') }}</td>
          <td>{{ clp(row.importe_calculado_clp ?? 0) }}</td>
          <td><StatusBadge :texto="row.estado" tono="neutral" /></td>
          <td>
            <RouterLink class="btn btn-secondary btn-sm" :to="`/directorio/beneficios/${row.id}`">Revisar</RouterLink>
          </td>
        </tr>
      </tbody>
    </table>
    <p v-if="items.length === 0" class="muted">No hay solicitudes en bandeja.</p>
  </TableScroll>
</template>

<style scoped>
.vacaciones-form {
  display: grid;
  gap: 0.75rem;
  max-width: 28rem;
  margin-bottom: 1rem;
}
.vacaciones-form label {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  font-size: 0.9rem;
}
.h3 {
  margin: 0 0 0.5rem;
  font-size: 1.05rem;
}
</style>