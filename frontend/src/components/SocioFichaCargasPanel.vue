<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import StatusBadge from './StatusBadge.vue'
import {
  bajaCargaDirectorio,
  consultarVigenciaCargaDirectorio,
  historialVigenciaCargaDirectorio,
  reactivarCargaDirectorio,
  rechazarCambioCargaDirectorio,
  rectificarRunCargaDirectorio,
  type HistorialVigenciaCarga,
  type VigenciaCargaConsulta,
} from '../api/cargasDirectorio'
import { ApiError } from '../api/client'
import { useCapacidadesM11 } from '../composables/useCapacidadesM11'
import { fetchSocioDirectorio } from '../api/socios'
import { fechaCorta } from '../utils/formato'

export interface CargaFichaDirectorio {
  id: number
  nombre: string
  run: string
  estado: string
  revision_identidad: number
}

const props = defineProps<{ socioId: number; cargasIniciales: CargaFichaDirectorio[] }>()

const PERM_CONSULTAR = 'cargas.vigencia.consultar'
const PERM_RESOLVER = 'cargas.vigencia.resolver'
const PERM_RECTIFICAR = 'cargas.identidad.rectificar'

const { tieneAlgunPermiso } = useCapacidadesM11()
const puedeConsultar = computed(() => tieneAlgunPermiso([PERM_CONSULTAR]))
const puedeResolver = computed(() => tieneAlgunPermiso([PERM_RESOLVER]))
const puedeRectificar = computed(() => tieneAlgunPermiso([PERM_RECTIFICAR]))

const cargas = ref<CargaFichaDirectorio[]>([...props.cargasIniciales])
const cargaSel = ref<number | null>(props.cargasIniciales[0]?.id ?? null)

const fechaConsulta = ref('2026-09-30')
const vigencia = ref<VigenciaCargaConsulta | null>(null)
const historial = ref<HistorialVigenciaCarga | null>(null)
const cargandoConsulta = ref(false)
const errorConsulta = ref('')

const baja = ref({ fecha_efectiva: '2026-10-01', causal: '', evidencia: '' })
const reac = ref({ fecha_efectiva: '2026-11-10', causal: '', evidencia: '' })
const rectRun = ref({ run_nuevo: '', causal: '', evidencia: '', confirmar: false })
const rechazo = ref({ resolucionId: null as number | null, causal: '' })
const formError = ref('')
const enviando = ref(false)
const conflictoRevision = ref('')

const cargaActiva = computed(() => cargas.value.find((c) => c.id === cargaSel.value) ?? null)
const propuestasPendientes = computed(() =>
  (historial.value?.resoluciones ?? []).filter((r) => r.estado === 'PENDIENTE'),
)

function tonoVigencia(v: VigenciaCargaConsulta | null) {
  if (!v) return 'neutral'
  return v.acreditada ? 'agro' : 'energia'
}

async function recargarCargasDesdeFicha() {
  const ficha = await fetchSocioDirectorio(props.socioId)
  if (ficha.cargas?.length) {
    cargas.value = ficha.cargas.map((c) => ({
      id: c.id ?? 0,
      nombre: c.nombre,
      run: c.run,
      estado: c.estado,
      revision_identidad: c.revision_identidad ?? 1,
    }))
    if (!cargas.value.some((c) => c.id === cargaSel.value)) {
      cargaSel.value = cargas.value[0]?.id ?? null
    }
  }
}

async function consultarVigencia() {
  if (!puedeConsultar.value || !cargaActiva.value) return
  cargandoConsulta.value = true
  errorConsulta.value = ''
  vigencia.value = null
  try {
    vigencia.value = await consultarVigenciaCargaDirectorio(props.socioId, cargaActiva.value.id, fechaConsulta.value)
    historial.value = await historialVigenciaCargaDirectorio(props.socioId, cargaActiva.value.id)
  } catch {
    errorConsulta.value = 'No fue posible consultar vigencia (verifique permisos o fecha).'
  } finally {
    cargandoConsulta.value = false
  }
}

async function enviarRechazoPropuesta() {
  if (!puedeResolver.value || !cargaActiva.value) return
  formError.value = ''
  conflictoRevision.value = ''
  const resolucionId = rechazo.value.resolucionId ?? propuestasPendientes.value[0]?.id ?? null
  if (resolucionId === null) {
    formError.value = 'No hay propuesta pendiente seleccionada.'
    return
  }
  if (rechazo.value.causal.trim().length < 8) {
    formError.value = 'La causal de rechazo debe tener al menos 8 caracteres.'
    return
  }
  enviando.value = true
  const revision = cargaActiva.value.revision_identidad
  try {
    await rechazarCambioCargaDirectorio(props.socioId, cargaActiva.value.id, {
      revision_carga_esperada: revision,
      causal: rechazo.value.causal.trim(),
      resolucion_pendiente_id: resolucionId,
    })
    rechazo.value.causal = ''
    await consultarVigencia()
  } catch (e) {
    if (e instanceof ApiError && e.status === 409 && e.code === 'VERSION_OBSOLETA') {
      conflictoRevision.value = 'La ficha cambió; actualice la revisión e intente de nuevo.'
      await recargarCargasDesdeFicha()
      await consultarVigencia()
    } else if (e instanceof ApiError) {
      formError.value = e.message || 'No se pudo rechazar la propuesta.'
    } else {
      formError.value = 'Error de red al rechazar la propuesta.'
    }
  } finally {
    enviando.value = false
  }
}

async function enviarMutacion(tipo: 'baja' | 'reac') {
  if (!puedeResolver.value || !cargaActiva.value) return
  formError.value = ''
  conflictoRevision.value = ''
  const form = tipo === 'baja' ? baja.value : reac.value
  if (form.causal.trim().length < 8) {
    formError.value = 'La causal debe tener al menos 8 caracteres.'
    return
  }
  if (form.evidencia.trim().length < 3) {
    formError.value = 'Indique referencia de evidencia privada (mínimo 3 caracteres).'
    return
  }
  enviando.value = true
  const revision = cargaActiva.value.revision_identidad
  const body = {
    revision_carga_esperada: revision,
    fecha_efectiva: form.fecha_efectiva,
    causal: form.causal.trim(),
    evidencia_privada: { referencia: form.evidencia.trim() },
  }
  const idem = `m03-ui-${tipo}-${crypto.randomUUID()}`
  try {
    const resp =
      tipo === 'baja'
        ? await bajaCargaDirectorio(props.socioId, cargaActiva.value.id, body, idem)
        : await reactivarCargaDirectorio(props.socioId, cargaActiva.value.id, body, idem)
    const idx = cargas.value.findIndex((c) => c.id === cargaActiva.value!.id)
    if (idx >= 0) {
      cargas.value[idx] = {
        ...cargas.value[idx],
        revision_identidad: resp.revision_identidad,
        estado: resp.estado_carga,
      }
    }
    fechaConsulta.value = form.fecha_efectiva
    await consultarVigencia()
  } catch (e) {
    if (e instanceof ApiError && e.status === 409 && e.code === 'VERSION_OBSOLETA') {
      conflictoRevision.value =
        'La ficha cambió en otra ventana. Actualizamos la revisión y conservamos lo que escribió.'
      const causalBaja = baja.value.causal
      const causalReac = reac.value.causal
      await recargarCargasDesdeFicha()
      baja.value.causal = causalBaja
      reac.value.causal = causalReac
      await consultarVigencia()
    } else if (e instanceof ApiError) {
      formError.value = e.message || 'No se pudo registrar el cambio.'
    } else {
      formError.value = 'Error de red al registrar el cambio.'
    }
  } finally {
    enviando.value = false
  }
}

async function enviarRectificacionRun() {
  if (!puedeRectificar.value || !cargaActiva.value) return
  formError.value = ''
  conflictoRevision.value = ''
  if (!rectRun.value.confirmar) {
    formError.value = 'Debe confirmar que se trata de la misma persona.'
    return
  }
  if (rectRun.value.causal.trim().length < 8) {
    formError.value = 'La causal debe tener al menos 8 caracteres.'
    return
  }
  if (rectRun.value.evidencia.trim().length < 3) {
    formError.value = 'Indique referencia de evidencia privada (mínimo 3 caracteres).'
    return
  }
  enviando.value = true
  const revision = cargaActiva.value.revision_identidad
  const idem = `m03-rect-${crypto.randomUUID()}`
  try {
    const resp = await rectificarRunCargaDirectorio(
      props.socioId,
      cargaActiva.value.id,
      {
        revision_carga_esperada: revision,
        run_nuevo: rectRun.value.run_nuevo.trim(),
        confirmacion_misma_persona: true,
        causal: rectRun.value.causal.trim(),
        evidencia_privada: { referencia: rectRun.value.evidencia.trim() },
      },
      idem,
    )
    const idx = cargas.value.findIndex((c) => c.id === cargaActiva.value!.id)
    if (idx >= 0) {
      cargas.value[idx] = {
        ...cargas.value[idx],
        run: resp.run,
        revision_identidad: resp.revision_identidad,
      }
    }
    rectRun.value.run_nuevo = ''
    await consultarVigencia()
  } catch (e) {
    if (e instanceof ApiError && e.status === 409 && e.code === 'VERSION_OBSOLETA') {
      conflictoRevision.value = 'La ficha cambió en otra ventana; actualizamos la revisión.'
      const causal = rectRun.value.causal
      const evid = rectRun.value.evidencia
      const runNuevo = rectRun.value.run_nuevo
      await recargarCargasDesdeFicha()
      rectRun.value.causal = causal
      rectRun.value.evidencia = evid
      rectRun.value.run_nuevo = runNuevo
      await consultarVigencia()
    } else if (e instanceof ApiError) {
      formError.value = e.message || 'No se pudo rectificar el RUN.'
    } else {
      formError.value = 'Error de red al rectificar el RUN.'
    }
  } finally {
    enviando.value = false
  }
}

watch(
  () => [cargaSel.value, props.socioId] as const,
  () => {
    if (cargaSel.value !== null && puedeConsultar.value) void consultarVigencia()
  },
  { immediate: true },
)

watch(propuestasPendientes, (lista) => {
  if (lista.length && rechazo.value.resolucionId === null) {
    rechazo.value.resolucionId = lista[0].id
  }
})

watch(
  () => props.cargasIniciales,
  (lista) => {
    cargas.value = [...lista]
    if (!lista.some((c) => c.id === cargaSel.value)) cargaSel.value = lista[0]?.id ?? null
  },
)
</script>

<template>
  <section v-if="puedeConsultar && cargas.length" class="panel" data-testid="m03-cargas-panel" aria-labelledby="m03-cargas-titulo">
    <div class="panel__body stack">
      <h2 id="m03-cargas-titulo" class="h3">Cargas familiares · vigencia M03</h2>

      <label class="field">
        <span class="field__label">Carga a revisar</span>
        <select v-model="cargaSel" data-testid="m03-carga-select" class="field__input">
          <option v-for="c in cargas" :key="c.id" :value="c.id">
            {{ c.nombre }} · {{ c.run }} ({{ c.estado }}, rev. {{ c.revision_identidad }})
          </option>
        </select>
      </label>

      <div class="stack" style="gap: 0.75rem">
        <label class="field">
          <span class="field__label">Consultar vigencia a fecha</span>
          <input
            v-model="fechaConsulta"
            type="date"
            class="field__input"
            data-testid="m03-fecha-consulta"
            @change="consultarVigencia"
          />
        </label>
        <button type="button" class="btn btn-secondary" data-testid="m03-consultar-vigencia" :disabled="cargandoConsulta" @click="consultarVigencia">
          {{ cargandoConsulta ? 'Consultando…' : 'Consultar vigencia' }}
        </button>
      </div>

      <p v-if="errorConsulta" class="form-error" role="alert" data-testid="m03-error-consulta">{{ errorConsulta }}</p>
      <div v-if="vigencia" data-testid="m03-vigencia-resultado" tabindex="-1">
        <StatusBadge :texto="vigencia.acreditada ? 'Acreditada' : 'No acreditada'" :tono="tonoVigencia(vigencia)" />
        <p class="muted">{{ vigencia.mensaje }} ({{ vigencia.codigo }})</p>
        <p v-if="vigencia.vigencia_desde" class="muted">
          Intervalo: {{ fechaCorta(vigencia.vigencia_desde) }}
          <template v-if="vigencia.vigencia_hasta_exclusivo"> → {{ fechaCorta(vigencia.vigencia_hasta_exclusivo) }} (excl.)</template>
        </p>
      </div>

      <div v-if="historial?.intervalos?.length" class="stack">
        <h3 class="h4">Historial de intervalos</h3>
        <ul class="list-plain" data-testid="m03-historial-intervalos">
          <li v-for="(intv, i) in historial.intervalos" :key="i">
            {{ fechaCorta(intv.desde) }}
            <template v-if="intv.hasta_exclusivo"> — {{ fechaCorta(intv.hasta_exclusivo) }} (excl.)</template>
            <template v-else> — abierto</template>
            <span class="muted"> · {{ intv.fuente }}</span>
          </li>
        </ul>
      </div>

      <div v-if="historial?.resoluciones?.length" class="stack">
        <h3 class="h4">Resoluciones autorizadas</h3>
        <ul class="list-plain" data-testid="m03-historial-resoluciones">
          <li v-for="r in historial.resoluciones" :key="r.id" :data-estado="r.estado" :data-resolucion-id="r.id">
            {{ r.tipo }} · {{ r.estado }} · {{ fechaCorta(r.fecha_efectiva) }} — {{ r.causal }}
          </li>
        </ul>
      </div>

      <div v-if="propuestasPendientes.length && puedeResolver" class="stack" data-testid="m03-propuestas-pendientes">
        <h3 class="h4">Propuestas pendientes de resolución</h3>
        <ul class="list-plain">
          <li v-for="p in propuestasPendientes" :key="p.id">
            {{ p.tipo }} · {{ fechaCorta(p.fecha_efectiva) }} — {{ p.causal }}
          </li>
        </ul>
        <form class="stack" data-testid="m03-form-rechazo-cambio" @submit.prevent="enviarRechazoPropuesta">
          <label v-if="propuestasPendientes.length > 1" class="field">
            <span class="field__label">Propuesta a rechazar</span>
            <select v-model="rechazo.resolucionId" class="field__input" data-testid="m03-rechazo-propuesta-select">
              <option v-for="p in propuestasPendientes" :key="p.id" :value="p.id">
                #{{ p.id }} · {{ p.tipo }}
              </option>
            </select>
          </label>
          <label class="field">
            <span class="field__label">Causal de rechazo (mín. 8 caracteres)</span>
            <textarea
              v-model="rechazo.causal"
              rows="2"
              class="field__input"
              required
              minlength="8"
              data-testid="m03-rechazo-causal"
            />
          </label>
          <button type="submit" class="btn btn-secondary" data-testid="m03-rechazo-submit" :disabled="enviando">
            Rechazar propuesta sin aplicar cambio
          </button>
        </form>
      </div>

      <div v-if="historial?.identidades?.length" class="stack">
        <h3 class="h4">Versiones de identidad archivadas</h3>
        <ul class="list-plain" data-testid="m03-historial-identidades">
          <li v-for="idn in historial.identidades" :key="idn.version">
            v{{ idn.version }} · RUN {{ idn.run_normalizado }} · {{ idn.acto_ref }}
          </li>
        </ul>
      </div>

      <template v-if="puedeRectificar">
        <h3 class="h4">Rectificar RUN (misma persona)</h3>
        <form class="stack" data-testid="m03-form-rectificar-run" @submit.prevent="enviarRectificacionRun">
          <label class="field">
            <span class="field__label">RUN corregido</span>
            <input v-model="rectRun.run_nuevo" type="text" class="field__input" required data-testid="m03-rect-run" />
          </label>
          <label class="field">
            <span class="field__label">Causal (mín. 8 caracteres)</span>
            <textarea v-model="rectRun.causal" rows="2" class="field__input" required minlength="8" data-testid="m03-rect-causal" />
          </label>
          <label class="field">
            <span class="field__label">Referencia evidencia privada</span>
            <input v-model="rectRun.evidencia" type="text" class="field__input" required minlength="3" data-testid="m03-rect-evidencia" />
          </label>
          <label class="field field--checkbox">
            <input v-model="rectRun.confirmar" type="checkbox" data-testid="m03-rect-confirmar" />
            <span>Confirmo que el RUN corregido corresponde a la misma persona.</span>
          </label>
          <button type="submit" class="btn" data-testid="m03-rect-submit" :disabled="enviando">Confirmar rectificación</button>
        </form>
      </template>

      <template v-if="puedeResolver">
        <h3 class="h4">Registrar baja</h3>
        <form class="stack" data-testid="m03-form-baja" @submit.prevent="enviarMutacion('baja')">
          <label class="field">
            <span class="field__label">Fecha efectiva baja</span>
            <input v-model="baja.fecha_efectiva" type="date" class="field__input" required />
          </label>
          <label class="field">
            <span class="field__label">Causal (mín. 8 caracteres)</span>
            <textarea v-model="baja.causal" rows="2" class="field__input" required minlength="8" data-testid="m03-baja-causal" />
          </label>
          <label class="field">
            <span class="field__label">Referencia evidencia privada</span>
            <input v-model="baja.evidencia" type="text" class="field__input" required minlength="3" data-testid="m03-baja-evidencia" />
          </label>
          <button type="submit" class="btn" data-testid="m03-baja-submit" :disabled="enviando">Confirmar baja</button>
        </form>

        <h3 class="h4">Registrar reactivación</h3>
        <form class="stack" data-testid="m03-form-reac" @submit.prevent="enviarMutacion('reac')">
          <label class="field">
            <span class="field__label">Fecha efectiva reactivación</span>
            <input v-model="reac.fecha_efectiva" type="date" class="field__input" required />
          </label>
          <label class="field">
            <span class="field__label">Causal (mín. 8 caracteres)</span>
            <textarea v-model="reac.causal" rows="2" class="field__input" required minlength="8" data-testid="m03-reac-causal" />
          </label>
          <label class="field">
            <span class="field__label">Referencia evidencia privada</span>
            <input v-model="reac.evidencia" type="text" class="field__input" required minlength="3" data-testid="m03-reac-evidencia" />
          </label>
          <button type="submit" class="btn btn-secondary" data-testid="m03-reac-submit" :disabled="enviando">Confirmar reactivación</button>
        </form>
      </template>
      <p v-else class="muted" data-testid="m03-solo-consulta">
        Su perfil puede consultar vigencia e historial; las acciones de baja, reactivación o rechazo de propuestas requieren capacidad adicional.
      </p>

      <p v-if="conflictoRevision" class="form-error" role="alert" data-testid="m03-conflicto-revision">{{ conflictoRevision }}</p>
      <p v-if="formError" class="form-error" role="alert" data-testid="m03-form-error">{{ formError }}</p>
    </div>
  </section>
</template>