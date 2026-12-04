<script setup lang="ts">
import PageHeader from '../../components/PageHeader.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import CambioContrasenaPanel from '../../components/CambioContrasenaPanel.vue'
import { socioSesion } from '../../mocks/socios'
import { etiquetaAporte, etiquetaSocio, fechaCorta, tonoAporte, tonoSocio } from '../../utils/formato'
</script>

<template>
  <PageHeader descripcion="Datos personales y laborales registrados en el comité." />

  <section class="panel">
    <div class="panel__body perfil">
      <div class="perfil__titulo">
        <h2>{{ socioSesion.nombre }}</h2>
        <StatusBadge :texto="etiquetaSocio(socioSesion.estado)" :tono="tonoSocio(socioSesion.estado)" />
      </div>
      <dl class="ficha">
        <dt>RUN</dt>
        <dd>{{ socioSesion.run }}</dd>
        <dt>Correo</dt>
        <dd>{{ socioSesion.correo }}</dd>
        <dt>Unidad</dt>
        <dd>{{ socioSesion.unidad }}</dd>
        <dt>Calidad</dt>
        <dd>{{ socioSesion.calidad }}</dd>
        <dt>Ingreso al comité</dt>
        <dd>{{ fechaCorta(socioSesion.ingreso) }}</dd>
        <dt>Antigüedad</dt>
        <dd>{{ socioSesion.antiguedad }}</dd>
        <dt>Previsión</dt>
        <dd>{{ socioSesion.prevision }}</dd>
        <dt>Aportes</dt>
        <dd>
          <StatusBadge :texto="etiquetaAporte(socioSesion.aportes)" :tono="tonoAporte(socioSesion.aportes)" />
        </dd>
      </dl>
    </div>
  </section>

  <CambioContrasenaPanel />
</template>

<style scoped>
.perfil {
  display: grid;
  gap: 1rem;
}

.perfil__titulo {
  display: flex;
  justify-content: space-between;
  gap: 0.75rem;
  align-items: center;
  flex-wrap: wrap;
}
</style>
