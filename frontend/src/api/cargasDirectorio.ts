import { apiFetch } from './client'

export interface VigenciaCargaConsulta {
  acreditada: boolean
  codigo: string
  mensaje: string
  fecha_consulta: string
  vigencia_desde: string | null
  vigencia_hasta_exclusivo: string | null
}

export interface HistorialVigenciaCarga {
  carga_id: number
  revision_identidad: number
  estado: string
  intervalos: {
    desde: string
    hasta_exclusivo: string | null
    fuente: string
    identidad_version_id: number | null
  }[]
  resoluciones: {
    id: number
    tipo: string
    estado: string
    fecha_efectiva: string
    causal: string
    revision_carga: number
    created_at: string
  }[]
  identidades?: {
    version: number
    run_normalizado: string
    acto_ref: string
    created_at: string
  }[]
}

export interface RectificarRunRespuesta {
  carga_id: number
  run: string
  run_normalizado: string
  revision_identidad: number
}

export interface MutacionVigenciaRespuesta {
  revision_identidad: number
  estado_carga: string
  vigencia_en_fecha_efectiva?: VigenciaCargaConsulta
}

function unwrapData<T>(payload: { data: T } | T): T {
  if (payload && typeof payload === 'object' && 'data' in payload) {
    return (payload as { data: T }).data
  }
  return payload as T
}

export async function consultarVigenciaCargaDirectorio(
  socioId: number,
  cargaId: number,
  fecha: string,
): Promise<VigenciaCargaConsulta> {
  const res = await apiFetch<{ data: VigenciaCargaConsulta }>(
    `/directorio/socios/${socioId}/cargas/${cargaId}/vigencia?fecha=${encodeURIComponent(fecha)}`,
  )
  return unwrapData(res)
}

export async function historialVigenciaCargaDirectorio(
  socioId: number,
  cargaId: number,
): Promise<HistorialVigenciaCarga> {
  const res = await apiFetch<{ data: HistorialVigenciaCarga }>(
    `/directorio/socios/${socioId}/cargas/${cargaId}/historial-vigencia`,
  )
  return unwrapData(res)
}

export async function bajaCargaDirectorio(
  socioId: number,
  cargaId: number,
  body: {
    revision_carga_esperada: number
    fecha_efectiva: string
    causal: string
    evidencia_privada: { referencia: string }
  },
  idempotencyKey: string,
): Promise<MutacionVigenciaRespuesta> {
  const res = await apiFetch<{ data: MutacionVigenciaRespuesta }>(
    `/directorio/socios/${socioId}/cargas/${cargaId}/baja`,
    {
      method: 'POST',
      headers: { 'Idempotency-Key': idempotencyKey },
      body: JSON.stringify(body),
    },
  )
  return unwrapData(res)
}

export async function reactivarCargaDirectorio(
  socioId: number,
  cargaId: number,
  body: {
    revision_carga_esperada: number
    fecha_efectiva: string
    causal: string
    evidencia_privada: { referencia: string }
  },
  idempotencyKey: string,
): Promise<MutacionVigenciaRespuesta> {
  const res = await apiFetch<{ data: MutacionVigenciaRespuesta }>(
    `/directorio/socios/${socioId}/cargas/${cargaId}/reactivacion`,
    {
      method: 'POST',
      headers: { 'Idempotency-Key': idempotencyKey },
      body: JSON.stringify(body),
    },
  )
  return unwrapData(res)
}

export interface RechazoCambioRespuesta {
  resolucion_id: number
  estado: string
  revision_identidad: number
  vigencia_conservada?: VigenciaCargaConsulta
}

export async function rechazarCambioCargaDirectorio(
  socioId: number,
  cargaId: number,
  body: {
    revision_carga_esperada: number
    causal: string
    resolucion_pendiente_id?: number
  },
): Promise<RechazoCambioRespuesta> {
  const res = await apiFetch<{ data: RechazoCambioRespuesta }>(
    `/directorio/socios/${socioId}/cargas/${cargaId}/rechazar-cambio`,
    {
      method: 'POST',
      body: JSON.stringify(body),
    },
  )
  return unwrapData(res)
}

export async function rectificarRunCargaDirectorio(
  socioId: number,
  cargaId: number,
  body: {
    revision_carga_esperada: number
    run_nuevo: string
    confirmacion_misma_persona: boolean
    causal: string
    evidencia_privada: { referencia: string }
  },
  idempotencyKey: string,
): Promise<RectificarRunRespuesta> {
  const res = await apiFetch<{ data: RectificarRunRespuesta }>(
    `/directorio/socios/${socioId}/cargas/${cargaId}/rectificar-run`,
    {
      method: 'POST',
      headers: { 'Idempotency-Key': idempotencyKey },
      body: JSON.stringify(body),
    },
  )
  return unwrapData(res)
}