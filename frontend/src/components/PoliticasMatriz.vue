<script setup lang="ts">
import { onMounted, ref } from 'vue'
import {
  EVIDENCIA_POLITICA_ID,
  crearBorradorPolitica,
  esConflicto409,
  fetchPoliticas,
  previsualizarPolitica,
  publicarPolitica,
  type PoliticaPrevisualizacion,
  type PoliticaResumen,
} from '../api/seguridad'
import { refrescarCapacidadesSesion, usuario } from '../composables/useSession'

const props = defineProps<{ versionControl: number }>()
const emit = defineEmits<{ (e: 'version', v: number): void; (e: 'conflicto', msg: string): void }>()

const politicas = ref<PoliticaResumen[]>([])
const borrador = ref<PoliticaResumen | null>(null)
const previa = ref<PoliticaPrevisualizacion | null>(null)
const cargando = ref(false)
const modalPublicar = ref(false)
const motivoBorrador = ref('Actualización matriz sintética')
const motivoPublicar = ref('Publicación matriz sintética')
const revision = ref(1)
const procesando = ref(false)

const PERMISOS = {
  consultar: 'seguridad.politica.consultar',
  editar: 'seguridad.politica.editar',
  publicar: 'seguridad.politica.publicar',
} as const

function tienePermiso(codigo: string) {
  return (usuario.value?.capacidades_m11?.permisos ?? []).some((p) => p.codigo === codigo)
}

function clave(prefijo: string) {
  return `${prefijo}-${crypto.randomUUID()}`
}

async function recargar() {
  if (!tienePermiso(PERMISOS.consultar)) return
  cargando.value = true
  try {
    const resp = await fetchPoliticas()
    politicas.value = resp.data
    borrador.value = resp.data.find((p) => p.estado === 'BORRADOR') ?? null
    if (borrador.value) revision.value = borrador.value.revision
    emit('version', resp.meta.version_control)
  } finally {
    cargando.value = false
  }
}

onMounted(recargar)

async function crearBorrador() {
  if (!tienePermiso(PERMISOS.editar)) return
  procesando.value = true
  try {
    await crearBorradorPolitica(
      { version_control: props.versionControl, motivo: motivoBorrador.value },
      clave('pol-borrador'),
    )
    await recargar()
    await refrescarCapacidadesSesion()
  } catch (err) {
    if (esConflicto409(err)) emit('conflicto', err.message)
    else throw err
  } finally {
    procesando.value = false
  }
}

async function abrirPublicar() {
  if (!borrador.value) return
  previa.value = null
  modalPublicar.value = true
  const prev = await previsualizarPolitica(borrador.value.id)
  previa.value = prev.data
  revision.value = prev.data.revision
  emit('version', prev.meta.version_control)
}

async function confirmarPublicar() {
  if (!borrador.value) return
  procesando.value = true
  try {
    await publicarPolitica(
      borrador.value.id,
      {
        version_control: props.versionControl,
        revision: revision.value,
        evidencia_id: EVIDENCIA_POLITICA_ID,
        motivo: motivoPublicar.value,
      },
      clave('pol-pub'),
    )
    modalPublicar.value = false
    await recargar()
    await refrescarCapacidadesSesion()
  } catch (err) {
    if (esConflicto409(err)) emit('conflicto', err.message)
    else throw err
  } finally {
    procesando.value = false
  }
}
</script>

<template>
  <section data-testid="seccion-politicas-matriz" class="space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h3 class="text-base font-semibold text-slate-800">Matriz de acceso (política)</h3>
      <div class="flex gap-2">
        <button
          v-if="tienePermiso(PERMISOS.editar) && !borrador"
          type="button"
          data-testid="accion-crear-borrador-politica"
          class="btn btn-secondary text-sm"
          :disabled="procesando"
          @click="crearBorrador"
        >
          Crear borrador
        </button>
        <button
          v-if="tienePermiso(PERMISOS.publicar) && borrador"
          type="button"
          data-testid="accion-publicar-politica"
          class="btn btn-primary text-sm"
          :disabled="procesando"
          @click="abrirPublicar"
        >
          Publicar borrador
        </button>
      </div>
    </div>
    <p v-if="!tienePermiso(PERMISOS.consultar)" class="text-sm text-slate-500">Sin permiso para consultar políticas.</p>
    <ul v-else class="divide-y rounded border border-slate-200 bg-white text-sm">
      <li v-for="p in politicas" :key="p.id" class="flex justify-between px-3 py-2">
        <span>Versión {{ p.version }} · {{ p.estado }}</span>
        <span v-if="p.es_vigente" class="font-medium text-emerald-700">Vigente</span>
      </li>
    </ul>

    <div
      v-if="modalPublicar"
      data-testid="modal-politica-publicar"
      class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4"
    >
      <div class="max-h-[90vh] w-full max-w-lg overflow-auto rounded-lg bg-white p-4 shadow-lg">
        <h4 class="mb-2 font-semibold">Confirmar publicación</h4>
        <p class="mb-2 text-sm text-slate-600">Revise diferencias y delegaciones que dejarán de aplicar.</p>
        <div v-if="previa" class="mb-3 max-h-48 overflow-auto rounded border p-2 text-xs">
          <p class="font-medium">Diferencias</p>
          <ul>
            <li v-for="(a, i) in previa.diferencias.agregados" :key="'a' + i">+ {{ a.rol_codigo }} / {{ a.permiso_codigo }}</li>
            <li v-for="(q, i) in previa.diferencias.quitados" :key="'q' + i">− {{ q.rol_codigo }} / {{ q.permiso_codigo }}</li>
          </ul>
          <p class="mt-2 font-medium">Delegaciones que dejarán de aplicar</p>
          <ul>
            <li v-for="d in previa.delegaciones_que_dejan_aplicar" :key="d.delegacion_id">
              {{ d.destinatario }} · {{ d.permiso_codigo }}
            </li>
          </ul>
          <p v-if="!previa.delegaciones_que_dejan_aplicar.length" class="text-slate-500">Ninguna delegación activa afectada.</p>
        </div>
        <textarea v-model="motivoPublicar" class="input mb-3 w-full text-sm" rows="2" />
        <div class="flex justify-end gap-2">
          <button type="button" class="btn btn-secondary text-sm" @click="modalPublicar = false">Cancelar</button>
          <button
            type="button"
            data-testid="confirmar-publicar-politica"
            class="btn btn-primary text-sm"
            :disabled="procesando"
            @click="confirmarPublicar"
          >
            Confirmar publicación
          </button>
        </div>
      </div>
    </div>
  </section>
</template>