import { apiFetch, ApiError } from './client'

export interface BeneficioCatalogoItem {
  codigo: string
  regla_id: number
  etiqueta: string
  modalidad: string | null
  estado_efectivo?: 'VIGENTE' | 'CERRADO'
  puede_postular?: boolean
  regla_version_id: number
  requisitos_documento: string[]
  requiere_carga: boolean
  calculo_resumen?: { tasa_pct: string; base_codigo: string | null } | null
}

export interface BeneficioSolicitud {
  id: number
  beneficio_codigo: string
  estado: string
  folio: string | null
  revision: number
  revision_expediente: number | null
  fecha_evento: string | null
  carga_id: number | null
  periodo_escolar?: string | null
  categoria_estudio?: string | null
  regla_version_id: number | null
  base_version_id: number | null
  importe_calculado_clp: number | null
  importe_exacto_clp: string | null
  base_clp: number | null
  tasa_pct: string | null
  mensaje_socio?: string | null
  documentos: { id: number; proposito: string; nombre_original: string | null; es_subsanacion?: boolean }[]
}

export interface PoliticaSubsanacionBeneficio {
  habilitada: boolean
  evidencia_declaracion_id: number
  dias_ventana: number
  productiva_pendiente: boolean
}

export interface PrevisualizarBeneficio {
  solicitud_id: number
  revision: number
  regla_version_id: number
  base_version_id: number | null
  calculo: {
    base_clp: number
    tasa_pct: string
    importe_exacto_clp: string
    importe_redondeado_clp: number
  }
  documento_ids: number[]
}

export async function fetchBeneficiosCatalogo(): Promise<BeneficioCatalogoItem[]> {
  const res = await apiFetch<{ data: BeneficioCatalogoItem[] }>('/socio/beneficios/catalogo')
  return res.data
}

export async function crearBorradorBeneficio(beneficioCodigo: string): Promise<BeneficioSolicitud> {
  const res = await apiFetch<{ data: BeneficioSolicitud }>('/socio/beneficios/solicitudes', {
    method: 'POST',
    body: JSON.stringify({ beneficio_codigo: beneficioCodigo }),
  })
  return res.data
}

export async function actualizarBorradorBeneficio(
  id: number,
  payload: {
    version_esperada: number
    fecha_evento?: string
    carga_id?: number | null
    periodo_escolar?: string
    categoria_estudio?: string
    fecha_referencia_regla?: string
    evento_catastrofe?: string
    fuente_informe?: string
    afectacion_acreditada?: string
  },
): Promise<BeneficioSolicitud> {
  const res = await apiFetch<{ data: BeneficioSolicitud }>(`/socio/beneficios/solicitudes/${id}`, {
    method: 'PATCH',
    body: JSON.stringify(payload),
  })
  return res.data
}

export async function adjuntarDocumentoBeneficio(id: number, proposito: string, archivo: File): Promise<void> {
  const body = new FormData()
  body.append('proposito', proposito)
  body.append('archivo', archivo)
  await apiFetch(`/socio/beneficios/solicitudes/${id}/documentos`, { method: 'POST', body })
}

export async function previsualizarBeneficio(id: number): Promise<PrevisualizarBeneficio> {
  const res = await apiFetch<{ data: PrevisualizarBeneficio }>(`/socio/beneficios/solicitudes/${id}/previsualizar`, {
    method: 'POST',
  })
  return res.data
}

export async function enviarBeneficio(
  id: number,
  payload: {
    version_esperada: number
    regla_version_esperada_id: number
    base_version_esperada_id: number | null
    documento_ids?: number[]
  },
  idempotencyKey: string,
): Promise<BeneficioSolicitud> {
  try {
    const res = await apiFetch<{ data: BeneficioSolicitud }>(`/socio/beneficios/solicitudes/${id}/enviar`, {
      method: 'POST',
      headers: { 'Idempotency-Key': idempotencyKey },
      body: JSON.stringify(payload),
    })
    return res.data
  } catch (e) {
    if (e instanceof ApiError && e.code) {
      throw e
    }
    throw e
  }
}

export async function fetchCargasFamiliares(): Promise<{ id: number; nombre: string; run: string; estado: string }[]> {
  const res = await apiFetch<{ cargas: { id: number; nombre: string; run: string; estado: string }[] }>(
    '/socio/cargas-familiares',
  )
  return res.cargas
}

export async function fetchBeneficiosSolicitudes(): Promise<BeneficioSolicitud[]> {
  const res = await apiFetch<{ data: BeneficioSolicitud[] }>('/socio/beneficios/solicitudes')
  return res.data
}

export async function fetchBeneficioPoliticaSubsanacion(): Promise<PoliticaSubsanacionBeneficio> {
  const res = await apiFetch<{ data: PoliticaSubsanacionBeneficio }>('/socio/beneficios/politica-subsanacion')
  return res.data
}

export async function adjuntarDocumentoSubsanacionBeneficio(
  id: number,
  proposito: string,
  archivo: File,
): Promise<{ documento_id: number }> {
  const body = new FormData()
  body.append('proposito', proposito)
  body.append('archivo', archivo)
  const res = await apiFetch<{ data: { documento_id: number } }>(`/socio/beneficios/solicitudes/${id}/subsanacion/documentos`, {
    method: 'POST',
    body,
  })
  return res.data
}

export async function reenviarBeneficioSolicitud(
  id: number,
  payload: {
    revision_expediente_esperada: number
    evidencia_declaracion_id: number
    declaracion_subsanacion: boolean
    documento_ids: number[]
  },
  idempotencyKey: string,
): Promise<BeneficioSolicitud> {
  const res = await apiFetch<{ data: BeneficioSolicitud }>(`/socio/beneficios/solicitudes/${id}/reenviar`, {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(payload),
  })
  return res.data
}