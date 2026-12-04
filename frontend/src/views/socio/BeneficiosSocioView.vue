<script setup lang="ts">
import TableScroll from '../../components/TableScroll.vue'
import { computed, onMounted, ref } from 'vue'
import PageHeader from '../../components/PageHeader.vue'
import {
  actualizarBorradorBeneficio,
  adjuntarDocumentoBeneficio,
  crearBorradorBeneficio,
  enviarBeneficio,
  fetchBeneficiosCatalogo,
  fetchCargasFamiliares,
  previsualizarBeneficio,
  type BeneficioCatalogoItem,
  type BeneficioSolicitud,
  type PrevisualizarBeneficio,
} from '../../api/beneficios'
import { ApiError } from '../../api/client'

const catalogo = ref<BeneficioCatalogoItem[]>([])
const cargas = ref<{ id: number; nombre: string; run: string }[]>([])
const cargando = ref(true)
const error = ref('')

const beneficioSel = ref<BeneficioCatalogoItem | null>(null)
const solicitud = ref<BeneficioSolicitud | null>(null)
const fechaEvento = ref('')
const periodoEscolar = ref('2026')
const categoriaEstudio = ref('superior')
const cargaId = ref<number | null>(null)
const archivo = ref<File | null>(null)

const codigoBeneficio = computed(() => beneficioSel.value?.codigo ?? solicitud.value?.beneficio_codigo ?? '')
const esEscolaridad = computed(() => codigoBeneficio.value === 'ESCOLARIDAD')
const esFallecimiento = computed(() => codigoBeneficio.value === 'FALLECIMIENTO_FAMILIAR')
const esEnfermedad = computed(() => codigoBeneficio.value === 'ENFERMEDAD_CATASTROFICA')
const esCatastrofe = computed(() => codigoBeneficio.value === 'CATASTROFE_SINIESTRO')
const requiereCarga = computed(
  () => !esEnfermedad.value && !esCatastrofe.value && beneficioSel.value?.requiere_carga !== false,
)
const eventoCatastrofe = ref('INCENDIO_ESTRUCTURAL')
const fuenteInforme = ref('FIBE')
const afectacion = ref('Vivienda principal')
const propositoDocumento = computed(
  () => beneficioSel.value?.requisitos_documento?.[0] ?? 'certificado_nacimiento',
)
const preview = ref<PrevisualizarBeneficio | null>(null)
const folioOk = ref('')
const conflicto = ref('')

const paso = computed(() => {
  if (folioOk.value) return 'folio'
  if (preview.value) return 'envio'
  if (solicitud.value) return 'borrador'
  if (beneficioSel.value) return 'elegir'
  return 'catalogo'
})

async function cargar() {
  cargando.value = true
  error.value = ''
  try {
    catalogo.value = await fetchBeneficiosCatalogo()
    cargas.value = (await fetchCargasFamiliares()).filter((c) => c.estado === 'vigente')
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'No se pudo cargar el catálogo.'
  } finally {
    cargando.value = false
  }
}

async function iniciar(item: BeneficioCatalogoItem) {
  beneficioSel.value = item
  folioOk.value = ''
  preview.value = null
  conflicto.value = ''
  try {
    solicitud.value = await crearBorradorBeneficio(item.codigo)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'No se pudo crear el borrador.'
  }
}

async function guardarBorrador() {
  if (!solicitud.value) return
  if (requiereCarga.value && !cargaId.value) return
  if (!esEscolaridad.value && !esCatastrofe.value && !esEnfermedad.value && !fechaEvento.value) return
  if ((esEnfermedad.value || esCatastrofe.value) && !fechaEvento.value) return
  try {
    const payload: Parameters<typeof actualizarBorradorBeneficio>[1] = {
      version_esperada: solicitud.value.revision,
    }
    if (requiereCarga.value) payload.carga_id = cargaId.value
    if (esEscolaridad.value) {
      payload.periodo_escolar = periodoEscolar.value
      payload.categoria_estudio = categoriaEstudio.value
      payload.fecha_referencia_regla = '2026-03-15'
    } else if (esCatastrofe.value) {
      payload.fecha_evento = fechaEvento.value
      payload.evento_catastrofe = eventoCatastrofe.value
      payload.fuente_informe = fuenteInforme.value
      payload.afectacion_acreditada = afectacion.value
    } else {
      payload.fecha_evento = fechaEvento.value
    }
    solicitud.value = await actualizarBorradorBeneficio(solicitud.value.id, payload)
    conflicto.value = ''
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Error al guardar.'
  }
}

async function subirCertificado() {
  if (!solicitud.value || !archivo.value) return
  await adjuntarDocumentoBeneficio(solicitud.value.id, propositoDocumento.value, archivo.value)
  solicitud.value = { ...solicitud.value, revision: solicitud.value.revision + 1 }
}

async function irPrevisualizar() {
  if (!solicitud.value) return
  await guardarBorrador()
  if (archivo.value) await subirCertificado()
  preview.value = await previsualizarBeneficio(solicitud.value.id)
  conflicto.value = ''
}

async function confirmarEnvio() {
  if (!solicitud.value || !preview.value) return
  try {
    const enviado = await enviarBeneficio(
      solicitud.value.id,
      {
        version_esperada: preview.value.revision,
        regla_version_esperada_id: preview.value.regla_version_id,
        base_version_esperada_id: preview.value.base_version_id,
        documento_ids: preview.value.documento_ids,
      },
      `ui-ben-${solicitud.value.id}-${Date.now()}`,
    )
    folioOk.value = enviado.folio ?? ''
  } catch (e) {
    if (e instanceof ApiError && e.code === 'REGLA_CAMBIADA') {
      conflicto.value = 'La configuración cambió. Vuelva a previsualizar el importe.'
      preview.value = null
      return
    }
    error.value = e instanceof Error ? e.message : 'No se pudo enviar.'
  }
}

function reiniciar() {
  beneficioSel.value = null
  solicitud.value = null
  preview.value = null
  folioOk.value = ''
  fechaEvento.value = ''
  periodoEscolar.value = '2026'
  categoriaEstudio.value = 'superior'
  cargaId.value = null
  archivo.value = null
  conflicto.value = ''
}

onMounted(cargar)
</script>

<template>
  <PageHeader descripcion="Consulte los beneficios disponibles y presente una solicitud." />

  <p v-if="error" class="error" role="alert">{{ error }}</p>
  <p v-if="cargando" class="loading-state muted" role="status">Cargando catálogo…</p>

  <TableScroll acciones-fijas v-if="paso === 'catalogo' && !cargando" class="table-wrap">
    <table class="data">
      <thead>
        <tr>
          <th>Beneficio</th>
          <th>Estado</th>
          <th>Tasa ref.</th>
          <th>Acción</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in catalogo" :key="item.codigo">
          <td>{{ item.etiqueta }}</td>
          <td>{{ item.estado_efectivo ?? 'VIGENTE' }}</td>
          <td>{{ item.calculo_resumen?.tasa_pct ?? '—' }} %</td>
          <td>
            <button
              v-if="item.puede_postular !== false"
              class="btn btn-secondary btn-sm"
              type="button"
              @click="iniciar(item)"
            >
              Solicitar
            </button>
            <span v-else class="muted">Postulación cerrada</span>
          </td>
        </tr>
      </tbody>
    </table>
    <p v-if="catalogo.length === 0" class="muted">No hay beneficios configurados para mostrar.</p>
  </TableScroll>

  <section v-else-if="solicitud && paso !== 'folio'" class="panel stack">
    <h2 class="panel__title">{{ beneficioSel?.etiqueta ?? solicitud.beneficio_codigo }}</h2>

    <template v-if="!preview">
      <template v-if="esEscolaridad">
        <label>
          Período escolar
          <input v-model="periodoEscolar" class="input" type="text" data-testid="periodo-escolar" />
        </label>
        <label>
          Categoría de estudio
          <select v-model="categoriaEstudio" class="input" data-testid="categoria-estudio">
            <option value="basica">Básica</option>
            <option value="media">Media</option>
            <option value="superior">Superior</option>
          </select>
        </label>
      </template>
      <label v-else>
        Fecha del evento {{ esFallecimiento ? '(defunción)' : '(nacimiento)' }}
        <input v-model="fechaEvento" class="input" type="date" data-testid="fecha-evento" />
      </label>
      <label>
        Carga reconocida
        <select v-model="cargaId" class="input" data-testid="carga-select">
          <option :value="null">Seleccione…</option>
          <option v-for="c in cargas" :key="c.id" :value="c.id">{{ c.nombre }} ({{ c.run }})</option>
        </select>
      </label>
      <label>
        Documento respaldo (privado)
        <input type="file" accept=".pdf,image/*" data-testid="certificado-input" @change="archivo = ($event.target as HTMLInputElement).files?.[0] ?? null" />
      </label>
      <div class="actions">
        <button class="btn btn-primary" type="button" data-testid="btn-preview" @click="irPrevisualizar">Previsualizar</button>
        <button class="btn btn-secondary" type="button" @click="reiniciar">Cancelar</button>
      </div>
    </template>

    <template v-else>
      <p v-if="conflicto" class="warning" role="status">{{ conflicto }}</p>
      <p class="muted">
        Base {{ preview.calculo.base_clp.toLocaleString('es-CL') }} CLP × {{ preview.calculo.tasa_pct }} % =
        <strong data-testid="importe-preview">{{ preview.calculo.importe_redondeado_clp.toLocaleString('es-CL') }} CLP</strong>
      </p>
      <div class="actions">
        <button class="btn btn-primary" type="button" data-testid="btn-enviar" @click="confirmarEnvio">Confirmar envío</button>
        <button class="btn btn-secondary" type="button" @click="preview = null">Volver</button>
      </div>
    </template>
  </section>

  <section v-if="paso === 'folio'" class="panel success" role="status">
    <p data-testid="folio-ok">Solicitud <strong>{{ folioOk }}</strong> en estado PENDIENTE.</p>
    <button class="btn btn-secondary" type="button" @click="reiniciar">Nueva solicitud</button>
  </section>
</template>