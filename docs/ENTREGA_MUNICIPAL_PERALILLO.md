# Entrega municipal — Portal Comité de Bienestar Peralillo

**Ámbito:** piloto local / defensa EA3 · datos **ficticios** · **no** despliegue productivo.  
**Especificaciones:** `modulos/M01–M15_*_Especificacion_Integral.pdf` (referencia documental).  
**Matriz demo:** [`ESTADO_CIERRE_MODULOS.md`](ESTADO_CIERRE_MODULOS.md) · **15/15 módulos completos** en `local`/`testing` sintético.  
**Integración:** [`MATRIZ_CIERRE_INT.md`](MATRIZ_CIERRE_INT.md) · **12 V** (INT-01…INT-12).

## EA1 / EA2 / EA3 (requisitos comprometidos en título)

| Fuente | Alcance verificado en código |
|--------|------------------------------|
| EA1 (20 RF, informe inicial) | Trazado en [`EA2_EVIDENCIA_IMPLEMENTACION.md`](../EA2_EVIDENCIA_IMPLEMENTACION.md) (RF-01, 05–10, 18…) + ampliación EA3 (incorporación, M11, beneficios, reportes) |
| EA2 | Núcleo reembolso + cartola; evidencias visuales `docs/evidencias-ea2/` |
| EA3 | Flujo guion 14:30: reembolso → aprobación → pago → cartola; demo SQLite [`GUION_DEFENSA_EA3_14m30.md`](GUION_DEFENSA_EA3_14m30.md) |
| RF-19 (configuración) | M14 operativo en demo; validación municipal pendiente |
| RF-18 (reportes / filtro bono) | **CARTOLA_SOCIO** + filtro `bono_orden_id`; ver M13 en matriz |

Lo **no** comprometido como productivo en esta entrega está en [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md).

## Paquete para correo

| Ítem | Ruta |
|------|------|
| Generar `.tar.gz` | `./deploy/paquete-municipal/generar-paquete-correo.sh` |
| Instalación limpia | `./deploy/paquete-municipal/instalar-demo-limpia.sh <carpeta>` |
| Instructivo | `deploy/paquete-municipal/INSTRUCTIVO_DEMO_MUNICIPAL.md` |
| Variables demo | `deploy/paquete-municipal/configuracion-demo.env.example` |
| Verificación automática | `./deploy/paquete-municipal/verificar-entrega-municipal.sh <carpeta-instalada>` |

## Flujos críticos acreditados en el paquete

1. Login directorio / socio (cuentas instructivo).
2. Cartola salud demo (consumo **18.500 CLP** María Venegas).
3. Reportes **CARTOLA_SOCIO**: salud, ayudas (**2 bonos** mismo mes), filtro bono, export Excel (Administración).
4. Tesorería: consulta cartola; **export API 403**.
5. Regeneración SQLite: `php scripts/prepare_demo_municipal_sqlite.php`.

Salida esperada verify: `VERIFY_DEMO_MUNICIPAL_REPORTES_OK` con `bono_filtro_ok=1`.

## M13 · SOCIOS_VIGENCIA y BONOS_NOMINA

**Estado:** no habilitados en catálogo Reportes ([T] M13).  
**Motivo:** falta definición municipal de columnas y plantillas — ver [`PREGUNTAS_ALCANCE_M13_REPORTES.md`](PREGUNTAS_ALCANCE_M13_REPORTES.md).  
**Alternativa demo:** bonos por lote en **Bonos masivos**; vigencias en ficha socio / M03 directorio.

## Hash probado

Actualizar tras cada corte: campo en `INSTRUCTIVO_DEMO_MUNICIPAL.md` y `database/.demo_municipal_peralillo_meta.json` (`git_ref`).

## Pendientes que requieren municipio (resumen)

- Publicación matriz M11 **PV-01**, delegaciones, HTTPS/correo/session **productivos** (M01).
- Informes M13 **[T]**: SOCIOS_VIGENCIA, SOLICITUDES, BONOS_NOMINA (centro reportes), BITACORA export.
- Plantillas Excel institucionales M06/M13 (acta 23-10-2026).
- PV-M03, PV-02, FV-04, FV-05, backfills en fuentes reales.

Detalle completo: [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md).