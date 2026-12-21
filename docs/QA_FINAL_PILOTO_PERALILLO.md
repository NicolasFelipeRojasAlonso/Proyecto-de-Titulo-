# QA final — piloto municipal Bienestar Peralillo

**Fecha:** 2026-12-20 (UTC−3) · **Rama:** `feature/roles-permisos` · **Sin push / merge / despliegue.**

## Resumen

| Control | Resultado |
|---------|-----------|
| Paquete base solicitado | `ca69abcdcb1c` (entrega municipal) |
| Corrección QA (E2E RF-18 formato CLP) | Commit **`e7145092ef6dbf09f0cac53207e8c3d321f897ef`** |
| **Paquete final QA** | `deploy/paquete-municipal/dist/peralillo-bienestar-entrega-20261220-e7145092ef6d.tar.gz` |
| Instalación limpia | `/tmp/peralillo-qa-final-e714` (SQLite `demo_municipal_peralillo.sqlite` aislada) |
| PHPUnit completo | **481 OK** / 3636 assertions (reinstalación e714) |
| Build frontend (`npm run build`) | OK |
| `verify_demo_municipal_reportes.php` | `VERIFY_DEMO_MUNICIPAL_REPORTES_OK` · `bono_filtro_ok=1` · `tesoreria_export=403` |
| E2E navegador demo municipal | `E2E_MUNICIPAL_DEMO_REPORTES_OK` (RF-18 filtro bono + permisos Tesorería) |
| Batería INT Playwright (15 scripts) | **No re-certificada en bloque** en esta sesión (orquestación API dedicada + `VITE_DEV_API_TARGET`; evidencia PHPUnit + matriz histórica INT) |

**Nota PHPUnit:** en la primera corrida sobre install `ca69abc` hubo **1 fallo intermitente** (`M11CupoCicloApiTest::idempotencia_misma_clave…`, 409 vs 201); **repetición inmediata: 481 OK**. Mismo test **OK aislado** y en clase completa.

---

## Entorno de prueba

- API demo: `php scripts/serve_e2e_sqlite.php database/demo_municipal_peralillo.sqlite 8010|8012`
- UI: Vite `5173` con `VITE_DEV_API_TARGET` al puerto API activo
- Clave demo: `Peralillo2026` (ver instructivo paquete)
- Fuentes de recorrido: EA1/EA3 ([`GUION_DEFENSA_EA3_14m30.md`](GUION_DEFENSA_EA3_14m30.md)), especificaciones M01–M15 (PDF `modulos/`), [`MATRIZ_CIERRE_INT.md`](MATRIZ_CIERRE_INT.md), [`ESTADO_CIERRE_MODULOS.md`](ESTADO_CIERRE_MODULOS.md)

---

## Matriz breve — integración INT-01 … INT-12

Leyenda: **A** aprobado · **F** falló · **S** sin evidencia en esta corrida · **M** pendiente definición municipal

| ID | Escenario (resumen) | Esperado | Observado | Tipo | Evidencia | Estado |
|----|---------------------|----------|-----------|------|-----------|--------|
| INT-01 | Sesión + capacidades M11 (403) | Navegación coherente; rechazos | Igual que cierre demo | PHPUnit + E2E histórico | `M01M11SesionCapacidadesTest`, `E2E_M11_POLITICA_OK` | **A** |
| INT-02 | Incorporación → alta + cargas | Solo aprobada crea socio | OK sintético | PHPUnit + E2E | `IncorporacionFlujoTest`, `E2E_M02_INCORPORACION_OK` | **A** |
| INT-03 | Reembolso salud → cupo/cartola RN-07 | Carencia, reserva, saldo | OK | PHPUnit + E2E | `M04SaludCupoReservaTest`, `E2E_M04_RESERVA_CUPO_OK` | **A** |
| INT-04 | Subsanación PV-10 sintético | Mismo folio; pago único | OK | PHPUnit + E2E | `M04SubsanacionReembolsoTest`, `E2E_M04_INT04_SUBSANACION_OK` | **A** |
| INT-05 | Reverso reembolso M09 | Un contramovimiento; 403 socio | OK | PHPUnit + E2E | `M09RectificacionReembolsoSaludTest`, `E2E_M09_RECTIFICACION_REEMBOLSO_OK` | **A** |
| INT-06 | P06 rectificación UI Finanzas | Permisos; REVERTIDO cartola | OK | PHPUnit + E2E | `M09FinanzasMovimientoP06Test`, `E2E_M09_P06_RECTIFICACION_OK` | **A** |
| INT-07 | Beneficio → pago → cartola | Sin duplicar pago | OK | PHPUnit + E2E | `M09BeneficioCartolaAcreditacionTest`, `E2E_M09_M10_BENEFICIO_PAGO_OK` | **A** |
| INT-08 | Abono / reverso CON-09 + M12 | Reverso único | OK piloto | PHPUnit + E2E | `AportesReversoTest`, `E2E_M07_M12_AUDITORIA_ABONO_OK` | **A** |
| INT-09 | Bonos → acreditación parcial | Lote/individual demo | OK; Excel LOT prod. parcial | PHPUnit + E2E | `M06BonosDespachoAcreditacionTest`, `E2E_M06_FINANZAS_CARTOLA_OK` | **A** |
| INT-10 | M10/M13 cartola + RF-18 bono | UI = Excel; filtro bono | **Re-verificado** install e714 | API verify + E2E + PHPUnit | `VERIFY_DEMO_*`, `E2E_MUNICIPAL_DEMO_REPORTES_OK`, `M13CartolaAyudasExportTest` | **A** |
| INT-11 | Bitácora multi-módulo | Lectura directorio | OK | PHPUnit + E2E | `M12ConsultaBitacoraApiTest`, `E2E_M12_AUDITORIA_OK` | **A** |
| INT-12 | M15 avisos + escalación | Demo correo sim. | OK sintético | PHPUnit + E2E | `M15CorreoEntregaTest`, `E2E_M15_ESCALACION_OK` | **A** |

---

## Matriz breve — módulos M01–M15 (piloto demo)

| Módulo | Escenario representativo | Esperado | Observado | Tipo | Estado |
|--------|-------------------------|----------|-----------|------|--------|
| M01 | Login web, límites, invitación, recuperación CP01–19 | Flujos demo acreditados | 481 PHPUnit incl. M01* | PHPUnit (+ E2E hist.) | **A** |
| M02 | INC aprobación/rechazo; SOC consultas | Alta solo si aprueba | Tests INC/SOC OK | PHPUnit | **A** |
| M03 | CAR/VIG; rechazo vigencia UI | API + VIG-07 UI | Tests + E2E hist. | PHPUnit / E2E hist. | **A** |
| M04 | Carencia RF-05, plazo RF-08, adjuntos, cupo | Bloqueos y folio | M04* + ReembolsoFlujo | PHPUnit | **A** |
| M05 | Beneficios 1–2 flujos demo; BEN-01 catálogo | Estados postulación | M05 matriz PHPUnit | PHPUnit | **A** |
| M06 | Bonos invierno; pago individual y lote (LIQ-08–11) | Sin pago duplicado; reintento lote | M06* + verify HTTP hist. | PHPUnit | **A** |
| M07 | Aportes piloto; conciliación; reverso único | Saldos + M12 | AportesReversoTest | PHPUnit | **A** |
| M08 | Aporte municipal sintético | Confirmación transferencia | M08 tests + E2E hist. | PHPUnit | **A** |
| M09 | Pagos, rectificaciones, reversos | Idempotencia | M09 suite OK | PHPUnit | **A** |
| M10 | Cartola socio/directorio | Movimientos y saldos | M10* + demo 18.500 | verify + PHPUnit | **A** |
| M11 | Cupos, política, idempotencia | 403 sin permiso; cupo ocupado | M11* (ver nota intermitencia) | PHPUnit | **A** |
| M12 | Auditoría consulta | Sanitización; alcance comité | M12ConsultaBitacoraApiTest | PHPUnit | **A** |
| M13 | CON-09; centro Reportes; RF-18 ayudas+bono | Excel = pantalla; filtro bono | **Re-QA e714** | verify + E2E + `M13CartolaAyudasExportTest` | **A** |
| M14 | Configuración agenda demo | Publicación sintética | M14 tests | PHPUnit | **A** |
| M15 | Notificaciones; antigüedad; escalación | Portal + bandeja | M15* | PHPUnit | **A** |

**M** (municipal, no bloquean piloto): PV-01, HTTPS CP17, correo/scheduler M15, M13 [T] `SOCIOS_VIGENCIA` / `SOLICITUDES` / `BONOS_NOMINA` / export `BITACORA`, M07 piloto producción, homologación Excel LOT M06 — detalle en [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md).

---

## EA1 / RF — recorridos comprometidos (muestra)

| RF | Escenario | Esperado | Observado | Tipo | Estado |
|----|-----------|----------|-----------|------|--------|
| RF-01 | Acceso autenticado | Login directorio/socio | OK demo + tests M01 | E2E municipal / PHPUnit | **A** |
| RF-05 | Carencia 6 meses | Bloqueo solicitud | M04 + evidencias EA2 | PHPUnit | **A** |
| RF-06 | Solicitud con folio | Persistencia y bandeja | ReembolsoFlujoTest | PHPUnit | **A** |
| RF-07/08 | Cupo / plazo 30 días | Rechazo o reserva | M04SaludCupoReservaTest | PHPUnit | **A** |
| RF-09/10 | Directorio aprueba → pago | Estados y pago único | Flujo EA3 + M09 | PHPUnit / guion | **A** |
| RF-12 | Pago por lote | Dedupe / reintento parcial | M06 LIQ + E2E hist. Finanzas | PHPUnit | **A** |
| RF-18 | Cartola + reportes; **filtro bono** | Pantalla = Excel; 2 bonos mismo mes | NACIMIENTO 80.000 + ESCOLARIDAD 32.000; suma 112.000; filtro excluye otro bono | verify + E2E + `M13CartolaAyudasExportTest` | **A** |
| RF-19 | Configuración M14 | UI demo | M14 tests | PHPUnit | **A** · validación **M** |

---

## Controles de lógica (solicitados explícitamente)

| Regla | Escenario | Esperado | Evidencia | Estado |
|-------|-----------|----------|-----------|--------|
| Carencia / plazo | Socio fuera de ventana | 422 / mensaje RN | `M04SaludCupoReservaTest`, EA2 capturas | **A** |
| Cupo insuficiente | Consumo > disponible | Bloqueo o reserva RN-07 | `M04SaludCupoReservaTest` | **A** |
| Adjuntos faltantes | Envío sin documento | Validación solicitud | M04 flujo tests | **A** |
| Permisos restringidos | Tesorería export reportes | 403 API; botón deshabilitado | `verify_demo` `tesoreria_export=403`; E2E municipal | **A** |
| Pago duplicado | Re-post mismo idempotencia | Un movimiento | M09/M04 subsanación tests | **A** |
| Lote error parcial + reintento | Segunda pasada lote | Sin duplicar acreditados | `M06BonosDespachoAcreditacionTest`, E2E hist. M06 | **A** |
| Reversos | Abono / reembolso | Un reverso; saldo cuadra | `AportesReversoTest`, `M09RectificacionReembolsoSaludTest` | **A** |
| RF-18 dos bonos | Filtrar NACIMIENTO | Solo filas del bono; total coherente Excel | API `bono_filtro_ok=1`; E2E CLP `$80.000`; PHPUnit export | **A** |

---

## Corrección aplicada en QA

- **Problema:** `e2e-municipal-demo-reportes.mjs` comparaba importes numéricos (`80000`) contra vista previa con formato **`es-CL` CLP** (`$80.000`).
- **Acción:** helper `clpEs()` en el script E2E; commit `e714509`; paquete regenerado.
- **Re-prueba:** install limpia e714 → verify + E2E municipal OK.

---

## Pendientes (sin cerrar en piloto)

1. **Definición municipal [T]:** catálogo M13 (`SOCIOS_VIGENCIA`, `SOLICITUDES`, `BONOS_NOMINA`, export masivo bitácora) — [`PREGUNTAS_ALCANCE_M13_REPORTES.md`](PREGUNTAS_ALCANCE_M13_REPORTES.md).
2. **Productivo:** PV-01 sesión/correo/HTTPS, PV-10 subsanación municipal, M15 transporte real, M06 import Excel institucional, M07 piloto en producción (ver tabla completa en aprobaciones).
3. **Seguimiento técnico opcional:** flake M11 idempotencia en suite completa (monitor en CI).

---

## Comandos de reproducción (paquete e714 instalado)

```bash
cd backend
composer install --ignore-platform-reqs
php scripts/prepare_demo_municipal_sqlite.php
php scripts/serve_e2e_sqlite.php database/demo_municipal_peralillo.sqlite 8010

cd ../frontend && npm ci && npm run build
VITE_DEV_API_TARGET=http://127.0.0.1:8010 npm run dev -- --host 127.0.0.1 --port 5173

cd ../backend
VERIFY_API_BASE=http://127.0.0.1:8010 php scripts/verify_demo_municipal_reportes.php

cd ../frontend
npm install playwright@^1.65.1 --no-save   # si el paquete no trae node_modules playwright
E2E_API_BASE=http://127.0.0.1:8010 E2E_WEB_BASE=http://127.0.0.1:5173 \
  node scripts/e2e-municipal-demo-reportes.mjs

cd ../backend && php artisan test
```