import { apiFetch } from './client'

export interface BeneficioBandejaItem {
  id: number
  folio: string | null
  beneficio_codigo: string
  estado: string
  revision_expediente: number | null
  importe_calculado_clp: number | null
  fecha_evento: string | null
  socio: { nombre?: string; run?: string }
}

export interface BeneficioExpediente {
  id: number
  folio: string | null
  beneficio_codigo: string
  estado: string
  revision_expediente: number | null
  fecha_evento: string | null
  elegibilidad: Record<string, unknown> | null
  importe_calculado_clp: number | null
  base_clp: number | null
  tasa_pct: string | null
  mensaje_socio: string | null
  nota_interna: string | null
  socio: { id: number; nombre?: string; run?: string }
  documentos: { id: number; proposito: string; nombre_original: string | null; descarga_autorizada?: boolean }[]
  entrega_m09?: { entrega_id: number; estado: string; importe_clp: number } | null
  votacion?: {
    modalidad_resolucion: string
    revision_vigente: number
    quorum_favorables_requerido: number
    favorables_revision_vigente: number
    votos_revision_vigente: {
      id: number
      revision_expediente: number
      posicion: string
      votante?: { id: number; nombre?: string }
    }[]
    historial_por_revision: { revision_expediente: number; votos: unknown[] }[]
  }
}

export async function listarBeneficiosDirectorio(page = 1): Promise<{ data: BeneficioBandejaItem[]; meta: Record<string, unknown> }> {
  return apiFetch(`/directorio/beneficios/solicitudes?page=${page}`)
}

export async function fetchBeneficioExpediente(id: number): Promise<BeneficioExpediente> {
  const res = await apiFetch<{ data: BeneficioExpediente }>(`/directorio/beneficios/solicitudes/${id}`)
  return res.data
}

export async function tomarBeneficio(id: number, revisionExpediente: number): Promise<BeneficioExpediente> {
  const res = await apiFetch<{ data: BeneficioExpediente }>(`/directorio/beneficios/solicitudes/${id}/tomar`, {
    method: 'POST',
    body: JSON.stringify({ revision_expediente_esperada: revisionExpediente }),
  })
  return res.data
}

export interface VacacionesActoConfirmado {
  otorgamiento_id: number
  clave_canonica: string
  socio_id: number
  importe_clp: number
  dias_habiles_continuos: number
}

export async function confirmarVacacionesActo(
  payload: {
    socio_id: number
    periodo_clave: string
    decreto_ref: string
    respaldo_documento_id: number
    fecha_referencia_regla: string
    evidencia_acta_id: number
  },
  idempotencyKey: string,
): Promise<{ data: VacacionesActoConfirmado }> {
  return apiFetch('/directorio/beneficios/vacaciones/actos', {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(payload),
  })
}

export async function votarBeneficio(
  id: number,
  payload: {
    revision_expediente_esperada: number
    posicion: 'favor' | 'contra'
    evidencia_acta_id: number
  },
  idempotencyKey: string,
): Promise<BeneficioExpediente['votacion']> {
  const res = await apiFetch<{ data: { votacion: BeneficioExpediente['votacion'] } }>(
    `/directorio/beneficios/solicitudes/${id}/votar`,
    {
      method: 'POST',
      headers: { 'Idempotency-Key': idempotencyKey },
      body: JSON.stringify(payload),
    },
  )
  return res.data.votacion
}

export async function resolverBeneficio(
  id: number,
  payload: {
    decision: 'observar' | 'rechazar' | 'aprobar'
    revision_expediente_esperada: number
    causal: string
    mensaje_socio: string
    nota_interna?: string
    evidencia_id?: number
  },
  idempotencyKey: string,
): Promise<BeneficioExpediente & { entrega_m09?: BeneficioExpediente['entrega_m09'] }> {
  const res = await apiFetch<{ data: BeneficioExpediente & { entrega_m09?: BeneficioExpediente['entrega_m09'] } }>(
    `/directorio/beneficios/solicitudes/${id}/resolver`,
    {
      method: 'POST',
      headers: { 'Idempotency-Key': idempotencyKey },
      body: JSON.stringify(payload),
    },
  )
  return res.data
}