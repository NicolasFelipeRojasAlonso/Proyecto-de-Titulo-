import { apiFetch } from './client'

export interface LiquidacionBono {
  liquidacion_id: number
  beneficio_codigo: string
  periodo_clave: string
  estado: string
  version: number
  revision_activa_id?: number | null
}

export interface RevisionBono {
  revision_id: number
  estado: string
  huella?: string | null
  total_clp: number
  incluidas: number
  excluidas: number
  partidas?: PartidaBono[]
}

export async function crearLiquidacionInvierno(payload: {
  periodo_clave: string
  fecha_corte: string
  fecha_referencia_regla: string
  respaldo_documento_id: number
}): Promise<{ data: LiquidacionBono }> {
  return apiFetch('/directorio/bonos-masivos/liquidaciones', {
    method: 'POST',
    body: JSON.stringify({ beneficio_codigo: 'INVIERNO', ...payload }),
  })
}

export async function crearLiquidacionNavidad(payload: {
  periodo_clave: string
  fecha_corte: string
  fecha_referencia_regla: string
  respaldo_documento_id: number
}): Promise<{ data: LiquidacionBono }> {
  return apiFetch('/directorio/bonos-masivos/liquidaciones', {
    method: 'POST',
    body: JSON.stringify({ beneficio_codigo: 'NAVIDAD', ...payload }),
  })
}

export async function crearLiquidacionVacaciones(payload: {
  periodo_clave: string
  fecha_corte: string
  fecha_referencia_regla: string
  respaldo_documento_id: number
}): Promise<{ data: LiquidacionBono }> {
  return apiFetch('/directorio/bonos-masivos/liquidaciones', {
    method: 'POST',
    body: JSON.stringify({ beneficio_codigo: 'VACACIONES', ...payload }),
  })
}

export interface ImportacionBonosResumen {
  importacion_id: number
  estado: string
  filas_incluidas: number
  incidencias_bloqueantes: number
  incidencias?: Array<{
    hoja: string
    numero_fila: number
    columna: string | null
    codigo: string
    mensaje: string
    bloqueante: boolean
  }>
}

export async function importarExcelLote(
  liquidacionId: number,
  archivo: File,
  perfilCodigo: string,
  perfilVersion = 1,
): Promise<{ data: ImportacionBonosResumen }> {
  const form = new FormData()
  form.append('perfil_codigo', perfilCodigo)
  form.append('perfil_version', String(perfilVersion))
  form.append('archivo', archivo)
  return apiFetch(`/directorio/bonos-masivos/liquidaciones/${liquidacionId}/importaciones`, {
    method: 'POST',
    body: form,
  })
}

/** @deprecated Use importarExcelLote */
export const importarExcelNavidad = (liquidacionId: number, archivo: File) =>
  importarExcelLote(liquidacionId, archivo, 'NAVIDAD_LOTE_SYNTH', 1)

export interface PadronLiquidacionResumen {
  liquidacion_id: number
  incluidos: number
  excluidos: number
}

export async function cargarPadronLiquidacion(
  liquidacionId: number,
): Promise<{ data: PadronLiquidacionResumen }> {
  return apiFetch(`/directorio/bonos-masivos/liquidaciones/${liquidacionId}/fuentes`, {
    method: 'POST',
    body: '{}',
  })
}

export async function calcularLiquidacion(liquidacionId: number): Promise<{ data: RevisionBono }> {
  return apiFetch(`/directorio/bonos-masivos/liquidaciones/${liquidacionId}/calcular`, {
    method: 'POST',
    body: '{}',
  })
}

export async function validarLiquidacion(
  liquidacionId: number,
  revisionId: number,
  versionEsperada: number,
): Promise<{ data: RevisionBono }> {
  return apiFetch(`/directorio/bonos-masivos/liquidaciones/${liquidacionId}/validar`, {
    method: 'POST',
    body: JSON.stringify({ revision_id: revisionId, version_esperada: versionEsperada }),
  })
}

export async function confirmarLiquidacion(
  liquidacionId: number,
  payload: { revision_id: number; version_esperada: number; huella: string; evidencia_acuerdo_id: number },
  idempotencyKey: string,
) {
  return apiFetch(`/directorio/bonos-masivos/liquidaciones/${liquidacionId}/confirmar`, {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify(payload),
  })
}

export interface PartidaBono {
  partida_id: number
  socio_id: number
  nombre: string
  decision: string
  motivo: string | null
  importe_clp: number
}

export async function listarPartidas(
  liquidacionId: number,
  revisionId: number,
): Promise<{ data: PartidaBono[] }> {
  return apiFetch(`/directorio/bonos-masivos/liquidaciones/${liquidacionId}/partidas?revision_id=${revisionId}`)
}

export interface AvanceLiquidacion {
  liquidacion_id: number
  estado: string
  importe_total_clp: number
  importe_acreditado_clp: number
  importe_pendiente_clp: number
  partidas: Array<{
    partida_id: number
    nombre: string
    importe_clp: number
    entrega_id: number | null
    orden_id: number | null
    orden_estado: string | null
    acreditado: boolean
    importe_acreditado_clp: number
  }>
}

export async function obtenerAvanceLiquidacion(liquidacionId: number): Promise<{ data: AvanceLiquidacion }> {
  return apiFetch(`/directorio/bonos-masivos/liquidaciones/${liquidacionId}/avance`)
}

export async function despacharLiquidacion(liquidacionId: number, idempotencyKey: string): Promise<{ data: AvanceLiquidacion }> {
  return apiFetch(`/directorio/bonos-masivos/liquidaciones/${liquidacionId}/procesar`, {
    method: 'POST',
    headers: { 'Idempotency-Key': idempotencyKey },
    body: '{}',
  })
}