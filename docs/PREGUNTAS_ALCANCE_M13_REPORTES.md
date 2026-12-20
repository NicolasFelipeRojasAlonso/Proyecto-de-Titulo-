# Preguntas municipales — informes M13 [T]

Informes listados en `/directorio/reportes` como **pendiente municipal** (M13 p.3 y p.22-23). Sin acta que fije columnas, cortes y responsables firmantes, **no se implementan** en el centro de reportes (evitar Excel no homologado).

## SOCIOS_VIGENCIA (M02/M03 → M13)

| # | Pregunta exacta | Evidencia o decisión requerida |
|---|-----------------|--------------------------------|
| SV-1 | ¿Qué columnas debe llevar el XLSX? (RUN, nombre, estado socio, fecha ingreso, fecha habilitación beneficios, unidad, cargas vigentes, fecha baja, motivo…) | Acta o matriz de columnas firmada por Administración del Comité |
| SV-2 | ¿Corte por **fecha de consulta** o por **período** (mes/año)? | Definición de “vigencia al cierre” |
| SV-3 | ¿Incluye socios **inactivos** / histórico o solo vigentes? | Alcance FV-02 / certificación histórica |
| SV-4 | ¿Quién puede **exportar** además de `reportes.reporte.exportar`? | Matriz M11 producción PV-01 |

**Implementación parcial existente (fuera del catálogo M13):** ficha socio, vigencias M03 en directorio, E2E `E2E_M03_VIGENCIA_OK`, backfill sintético VIG-10.

## BONOS_NOMINA (M06/M09 → M13)

| # | Pregunta exacta | Evidencia o decisión requerida |
|---|-----------------|--------------------------------|
| BN-1 | ¿El informe es la **nómina por liquidación/lote** (INVIERNO/NAVIDAD/VACACIONES) ya exportada en **Bonos masivos**, o un consolidado multi-lote en Reportes? | Acta: reutilizar `M06ExportacionNominaService` vs nuevo layout M13 |
| BN-2 | ¿Plantilla Excel **institucional** (reunión 23-10-2026) es vinculante para hash de columnas? | Archivo `.xlsx` oficial + versión |
| BN-3 | ¿Filtros obligatorios: beneficio, `periodo_clave`, estado partida, rango fechas acreditación? | Casos LOT/LIQ acordados |
| BN-4 | ¿Debe cuadrar con **cartola individual** (RF-18) y con tesorería (solo consulta)? | Confirmación tesorería vs administración |

**Implementación parcial existente:** `/directorio/bonos-masivos`, export Excel por liquidación (demo synth), acreditación M09; **cartola individual** con filtro `bono_orden_id` (RF-18) operativa en demo.

## SOLICITUDES y BITACORA [T]

| Informe | Pregunta | Decisión |
|---------|----------|----------|
| SOLICITUDES | ¿Alcance: reembolsos, beneficios, incorporaciones; estados; rango fechas? | Catálogo M13 + privacidad (M04 clínico) |
| BITACORA | ¿Export masivo M12 vs consulta en menú Auditoría? | Política retención municipal |

## CARTOLA_SOCIO (cerrado en demo)

Operativo: vista previa + XLSX alineados (salud, ayudas con filtro bono, aportes). Evidencia: `verify_demo_municipal_reportes.php`, `M13CartolaAyudasExportTest`.