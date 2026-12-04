<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { fetchCupoSalud, fetchMisSolicitudes } from '../../api/reembolso'
import type { Solicitud } from '../../types'
import { clp, etiquetaSolicitud, fechaCorta, tonoSolicitud } from '../../utils/formato'

const solicitudes = ref<Solicitud[]>([])
const disponible = ref(150_000)
const utilizado = ref(0)
const anual = ref(150_000)
const fechaIngreso = ref('')
const cargando = ref(true)

const ultimas = computed(() => solicitudes.value.slice(0, 5))
const usoPct = computed(() => (anual.value > 0 ? Math.round((utilizado.value / anual.value) * 100) : 0))

onMounted(async () => {
  try {
    const [cupo, mis] = await Promise.all([fetchCupoSalud(), fetchMisSolicitudes()])
    disponible.value = cupo.disponible
    utilizado.value = cupo.utilizado
    anual.value = cupo.anual
    fechaIngreso.value = cupo.fecha_ingreso
    solicitudes.value = mis
  } finally {
    cargando.value = false
  }
})
</script>

<template>
  <PageHeader descripcion="Resumen de su participación en el Comité de Bienestar." />

  <p v-if="cargando" class="loading-state muted" role="status">Cargando resumen…</p>

  <template v-else>
    <div class="meta-row" aria-label="Antigüedad">
      <span>Ingreso al comité: <strong>{{ fechaIngreso || '—' }}</strong></span>
    </div>

    <section class="finance-block" aria-labelledby="salud-title">
      <h2 id="salud-title" class="finance-block__title">Reembolso de salud {{ new Date().getFullYear() }}</h2>
      <dl class="finance-grid">
        <div>
          <dt>Disponible</dt>
          <dd>{{ clp(disponible) }}</dd>
        </div>
        <div>
          <dt>Utilizado</dt>
          <dd>{{ clp(utilizado) }}</dd>
        </div>
        <div>
          <dt>Tope anual</dt>
          <dd>{{ clp(anual) }}</dd>
        </div>
      </dl>
      <div class="progress" role="progressbar" :aria-valuenow="usoPct" aria-valuemin="0" aria-valuemax="100">
        <span :style="{ width: `${usoPct}%` }" />
      </div>
    </section>

    <div class="section-head">
      <h2>Acciones</h2>
    </div>
    <div class="actions">
      <RouterLink class="btn btn-primary" to="/socio/reembolsos">Solicitar reembolso</RouterLink>
      <RouterLink class="btn btn-secondary" to="/socio/cartola">Ver cartola</RouterLink>
    </div>

    <div class="section-head">
      <h2>Últimas solicitudes</h2>
      <RouterLink class="btn btn-secondary btn-sm" to="/socio/solicitudes">Ver todas</RouterLink>
    </div>

    <p v-if="ultimas.length === 0" class="muted">Aún no registra solicitudes de reembolso.</p>

    <TableScroll v-else class="table-wrap solo-tabla">
      <table class="data">
        <thead>
          <tr>
            <th>Tipo</th>
            <th>Fecha</th>
            <th>Monto</th>
            <th>Estado</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in ultimas" :key="item.id">
            <td>{{ item.tipo }}</td>
            <td>{{ fechaCorta(item.fecha) }}</td>
            <td>{{ clp(item.monto) }}</td>
            <td>
              <StatusBadge :texto="etiquetaSolicitud(item.estado)" :tono="tonoSolicitud(item.estado)" />
            </td>
          </tr>
        </tbody>
      </table>
    </TableScroll>

    <div v-if="ultimas.length" class="solo-tarjetas">
      <article v-for="item in ultimas" :key="item.id" class="record">
        <header>
          <strong>{{ item.tipo }}</strong>
          <StatusBadge :texto="etiquetaSolicitud(item.estado)" :tono="tonoSolicitud(item.estado)" />
        </header>
        <dl>
          <div>
            <dt>Fecha</dt>
            <dd>{{ fechaCorta(item.fecha) }}</dd>
          </div>
          <div>
            <dt>Monto</dt>
            <dd>{{ clp(item.monto) }}</dd>
          </div>
        </dl>
      </article>
    </div>
  </template>
</template>