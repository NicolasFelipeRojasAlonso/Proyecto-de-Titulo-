<script setup lang="ts">
import { computed, ref } from 'vue'
import EmptyState from '../../components/EmptyState.vue'
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { socios } from '../../mocks/socios'
import type { EstadoSocio, Socio } from '../../types'
import { etiquetaAporte, etiquetaSocio, fechaCorta, tonoAporte, tonoSocio } from '../../utils/formato'

const filtros: { id: 'todos' | EstadoSocio; label: string }[] = [
  { id: 'todos', label: 'Todos' },
  { id: 'activo', label: 'Activos' },
  { id: 'pendiente', label: 'Pendientes' },
  { id: 'inactivo', label: 'Inactivos' },
]

const filtro = ref<(typeof filtros)[number]['id']>('todos')
const busqueda = ref('')
const ficha = ref<Socio | null>(null)

const visibles = computed(() =>
  socios.filter((socio) => {
    const coincideEstado = filtro.value === 'todos' || socio.estado === filtro.value
    const texto = `${socio.nombre} ${socio.run}`.toLowerCase()
    return coincideEstado && texto.includes(busqueda.value.trim().toLowerCase())
  }),
)
</script>

<template>
  <PageHeader descripcion="Nómina de socios afiliados al comité de bienestar." />

  <div class="stack" style="margin-bottom: 0.9rem">
    <label class="field">
      <span>Buscar socio</span>
      <input v-model="busqueda" type="search" placeholder="Nombre o RUN enmascarado" />
    </label>
    <div class="filters" role="group" aria-label="Filtrar socios">
      <button
        v-for="item in filtros"
        :key="item.id"
        type="button"
        :aria-pressed="filtro === item.id"
        @click="filtro = item.id"
      >
        {{ item.label }}
      </button>
    </div>
  </div>

  <EmptyState
    v-if="visibles.length === 0"
    titulo="Sin socios"
    descripcion="No hay coincidencias con la búsqueda o el filtro."
  />

  <template v-else>
    <div class="table-wrap table-wrap--hero solo-tabla">
      <table class="data">
        <thead>
          <tr>
            <th>Nombre</th>
            <th>RUN</th>
            <th>Estado</th>
            <th>Antigüedad</th>
            <th>Aportes</th>
            <th>Acción</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="socio in visibles" :key="socio.id">
            <td>{{ socio.nombre }}</td>
            <td>{{ socio.run }}</td>
            <td>
              <StatusBadge :texto="etiquetaSocio(socio.estado)" :tono="tonoSocio(socio.estado)" />
            </td>
            <td>{{ socio.antiguedad }}</td>
            <td>
              <StatusBadge :texto="etiquetaAporte(socio.aportes)" :tono="tonoAporte(socio.aportes)" />
            </td>
            <td>
              <button class="btn btn-secondary btn-sm" type="button" @click="ficha = socio">Ver ficha</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="solo-tarjetas">
      <article v-for="socio in visibles" :key="socio.id" class="record">
        <header>
          <strong>{{ socio.nombre }}</strong>
          <StatusBadge :texto="etiquetaSocio(socio.estado)" :tono="tonoSocio(socio.estado)" />
        </header>
        <dl>
          <div>
            <dt>RUN</dt>
            <dd>{{ socio.run }}</dd>
          </div>
          <div>
            <dt>Antigüedad</dt>
            <dd>{{ socio.antiguedad }}</dd>
          </div>
          <div>
            <dt>Aportes</dt>
            <dd>{{ etiquetaAporte(socio.aportes) }}</dd>
          </div>
        </dl>
        <button class="btn btn-secondary" type="button" @click="ficha = socio">Ver ficha</button>
      </article>
    </div>
  </template>

  <div v-if="ficha" class="modal-root" @click.self="ficha = null" @keydown.esc="ficha = null">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="titulo-ficha">
      <h2 id="titulo-ficha">{{ ficha.nombre }}</h2>
      <dl class="ficha">
        <dt>RUN</dt>
        <dd>{{ ficha.run }}</dd>
        <dt>Estado</dt>
        <dd>{{ etiquetaSocio(ficha.estado) }}</dd>
        <dt>Antigüedad</dt>
        <dd>{{ ficha.antiguedad }}</dd>
        <dt>Aportes</dt>
        <dd>{{ etiquetaAporte(ficha.aportes) }}</dd>
        <dt>Unidad</dt>
        <dd>{{ ficha.unidad }}</dd>
        <dt>Calidad</dt>
        <dd>{{ ficha.calidad }}</dd>
        <dt>Ingreso</dt>
        <dd>{{ fechaCorta(ficha.ingreso) }}</dd>
        <dt>Previsión</dt>
        <dd>{{ ficha.prevision }}</dd>
        <dt>Correo</dt>
        <dd>{{ ficha.correo }}</dd>
      </dl>
      <p class="muted">Resumen de antecedentes del socio seleccionado.</p>
      <button class="btn btn-secondary" type="button" @click="ficha = null">Cerrar</button>
    </div>
  </div>
</template>
