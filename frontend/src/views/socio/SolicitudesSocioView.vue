<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import EmptyState from '../../components/EmptyState.vue'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { fetchMisSolicitudes } from '../../api/reembolso'
import type { Solicitud } from '../../types'
import { clp, etiquetaSolicitud, fechaCorta, tonoSolicitud } from '../../utils/formato'

const solicitudes = ref<Solicitud[]>([])
const cargando = ref(true)
const error = ref('')

onMounted(async () => {
  try {
    solicitudes.value = await fetchMisSolicitudes()
  } catch {
    error.value = 'No fue posible cargar sus solicitudes.'
  } finally {
    cargando.value = false
  }
})
</script>

<template>
  <PageHeader descripcion="Historial de solicitudes presentadas por el socio." />

  <p v-if="cargando" class="loading-state muted" role="status">Cargando solicitudes…</p>
  <p v-else-if="error" class="form-error" role="alert">{{ error }}</p>

  <EmptyState
    v-else-if="solicitudes.length === 0"
    titulo="Sin solicitudes"
    descripcion="Aún no ha registrado reembolsos de salud en el sistema."
  />

  <template v-else>
    <TableScroll acciones-fijas class="table-wrap table-wrap--hero solo-tabla">
      <table class="data">
        <thead>
          <tr>
            <th>N°</th>
            <th>Tipo</th>
            <th>Fecha</th>
            <th>Monto</th>
            <th>Estado</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in solicitudes" :key="item.id">
            <td>#{{ item.id }}</td>
            <td>{{ item.tipo }}</td>
            <td>{{ fechaCorta(item.fecha) }}</td>
            <td>{{ clp(item.monto) }}</td>
            <td>
              <StatusBadge :texto="etiquetaSolicitud(item.estado)" :tono="tonoSolicitud(item.estado)" />
            </td>
            <td>
              <RouterLink
                v-if="item.estado === 'observada'"
                class="btn btn-secondary btn-sm"
                :to="`/socio/solicitudes/${item.id}/subsanar`"
              >
                Subsanar
              </RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
    </TableScroll>

    <div class="solo-tarjetas">
      <article v-for="item in solicitudes" :key="item.id" class="record">
        <header>
          <strong>#{{ item.id }} · {{ item.tipo }}</strong>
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
        <RouterLink
          v-if="item.estado === 'observada'"
          class="btn btn-secondary btn-sm"
          :to="`/socio/solicitudes/${item.id}/subsanar`"
        >
          Subsanar y reenviar
        </RouterLink>
      </article>
    </div>
  </template>
</template>