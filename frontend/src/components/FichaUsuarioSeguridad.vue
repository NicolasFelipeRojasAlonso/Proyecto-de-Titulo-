<script setup lang="ts">
import { ref, watch } from 'vue'
import { fetchUsuarioFicha, fetchUsuarioHistorial } from '../api/seguridad'
import { usuario } from '../composables/useSession'

const props = defineProps<{ usuarioId: number | null }>()

const ficha = ref<Awaited<ReturnType<typeof fetchUsuarioFicha>> | null>(null)
const historial = ref<Awaited<ReturnType<typeof fetchUsuarioHistorial>> | null>(null)
const cargando = ref(false)

const puedeHistorial = () =>
  (usuario.value?.capacidades_m11?.permisos ?? []).some((p) => p.codigo === 'seguridad.historial.consultar')

async function cargar(id: number) {
  cargando.value = true
  try {
    ficha.value = await fetchUsuarioFicha(id)
    historial.value = puedeHistorial() ? await fetchUsuarioHistorial(id) : null
  } finally {
    cargando.value = false
  }
}

watch(
  () => props.usuarioId,
  (id) => {
    ficha.value = null
    historial.value = null
    if (id) void cargar(id)
  },
  { immediate: true },
)
</script>

<template>
  <section v-if="usuarioId" data-testid="seccion-ficha-usuario" class="mt-4 rounded border border-slate-200 bg-white p-3 text-sm">
    <h3 class="mb-2 font-semibold">Ficha de acceso</h3>
    <p v-if="cargando" class="loading-state text-slate-500" role="status">Cargando…</p>
    <template v-else-if="ficha">
      <p>{{ ficha.data.usuario.nombre }} · {{ ficha.data.usuario.email }}</p>
      <p v-if="ficha.data.ocupacion" class="text-slate-600">
        Cupo {{ ficha.data.ocupacion.cupo }} · {{ ficha.data.ocupacion.estado }} · roles:
        {{ ficha.data.ocupacion.roles.join(', ') }}
      </p>
      <p class="text-slate-600">Capacidades efectivas: {{ ficha.data.capacidades_efectivas.length }}</p>
      <div v-if="historial" class="mt-3" data-testid="historial-usuario">
        <h4 class="font-medium">Historial M11</h4>
        <ul class="mt-1 max-h-40 overflow-auto text-xs">
          <li v-for="ev in historial.data" :key="ev.id">{{ ev.registrado_at }} — {{ ev.codigo }}</li>
        </ul>
      </div>
    </template>
  </section>
</template>