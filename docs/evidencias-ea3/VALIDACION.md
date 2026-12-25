# EA3 — Validación técnica · Municipalidad de Peralillo

**Ámbito:** entrega EA3 del Portal Comité de Bienestar (piloto demo, datos ficticios).  
**Fuentes:** [`docs/QA_FINAL_PILOTO_PERALILLO.md`](../QA_FINAL_PILOTO_PERALILLO.md), [`docs/MATRIZ_CIERRE_INT.md`](../MATRIZ_CIERRE_INT.md), reportes PHPUnit/Playwright citados abajo.  
**Última medición en repositorio:** 2026-12-25 (UTC−3).

---

## 1. Referencia probada

| Ítem | Valor |
|------|--------|
| **Commit de referencia EA3 (`main` local)** | `a5decb2ecf23a1e91d2ca15a9dea83e31f338f16` |
| **Cierre QA piloto (documentado)** | Paquete con `git_ref` en manifiesto; instalación limpia + script `deploy/paquete-municipal/qa-cierre-int-instalacion.sh` (véase QA § entrega verificada) |
| **Árbol local al medir (2026-12-25)** | Incluye cambios **sin commit** en reembolso consulta M04 (`M04ConsultaRespaldosReembolsoTest`, `PoliticaRespaldosReembolso`); la cifra **488** tests corresponde a ese árbol; en **`a5decb2` puro** el cierre documentado es **481** tests (QA 2026-12-21) |

---

## 2. Resumen ejecutivo

| Control | PHPUnit / API | Playwright UI |
|---------|----------------|---------------|
| Suite completa backend | **488 passed**, 0 failed, **3648** assertions (corrida 2026-12-25) | — |
| Cierre documentado pre-EA3 extra | **481 passed** (QA piloto, install `8373399`) | Parcial en batch (véase §4) |
| INT-01 … INT-12 (integración) | **12/12 aprobados** (clases Feature citadas en matriz) | **2/12 UI completos** en orquestación batch; resto **P** |
| Demo municipal reportes (INT-10) | `verify_demo_municipal_reportes.php` → `bono_filtro_ok=1`, Tesorería export **403** | `e2e-municipal-demo-reportes.mjs` → `E2E_MUNICIPAL_DEMO_REPORTES_OK` |
| Build frontend | — | `npm run build` OK en cierres QA y re-medición EA3 |
| **Validación usuario final** | — | **PENDIENTE** (sin acta firmada; plantilla en [`docs/ea3/ACTA_VALIDACION_USUARIO_PENDIENTE.md`](../ea3/ACTA_VALIDACION_USUARIO_PENDIENTE.md)) |

**Leyenda:** **A** aprobado · **P** parcial (API sí; UI batch no o no repetido) · **Pen** pendiente.

---

## 3. Casos principales (matriz INT y flujos demo)

Pasos resumidos; detalle en MATRIZ_CIERRE_INT y scripts E2E bajo `frontend/scripts/`.

| ID | Pasos (resumen) | Resultado esperado | Obtenido PHPUnit/API | Obtenido Playwright | Evidencia |
|----|-----------------|--------------------|----------------------|---------------------|-----------|
| **INT-01** | Login socio/directorio; navegar con capacidades M11; operación sin permiso | 403 o menú acorde; sin escalada de rol | **A** `M01M11SesionCapacidadesTest` | **P** timeout login UI en batch | `frontend/scripts/e2e-m11-politica.mjs`; QA log `/tmp/qa-int-cierre-8373399.log` |
| **INT-02** | Postulante solicita incorporación → directorio aprueba/rechaza | Solo aprobada crea socio y cargas | **A** `IncorporacionFlujoTest`, `SociosDirectorioTest` | **P** batch UI | `e2e-m02-incorporacion.mjs`; histórico `E2E_M02_INCORPORACION_OK` |
| **INT-03** | Socio reembolso salud; cupo RN-07; cartola | Carencia, reserva y saldo coherentes | **A** `M04SaludCupoReservaTest`, `ReembolsoFlujoTest` | **P** batch UI | `e2e-m04-reserva-cupo.mjs` |
| **INT-03b** | Consulta Fonasa: un respaldo (boleta o bono); sin solo voucher | Acepta 1 primario; rechaza solo comprobante | **A** `M04ConsultaRespaldosReembolsoTest` *(árbol local)* | **Pen** E2E dedicado | Política `PoliticaRespaldosReembolso`; matriz M04 §05 |
| **INT-04** | Directorio observa → socio subsana (PV-10 sintético) → pago | Mismo folio; idempotencia; cupo | **A** `M04SubsanacionReembolsoTest` | **P** batch UI | `e2e-m04-int04-subsanacion.mjs` |
| **INT-05** | Reverso reembolso pagado (M09) | Un contramovimiento; 403 socio | **A** `M09RectificacionReembolsoSaludTest` | **P** batch UI | `e2e-m09-rectificacion-reembolso.mjs` |
| **INT-06** | Rectificación Finanzas P06 | Formulario; permisos; cartola REVERTIDO | **A** `M09FinanzasMovimientoP06Test` | **P** batch UI | `e2e-m09-p06-rectificacion.mjs` |
| **INT-07** | Beneficio → pago → cartola socio | Sin duplicar pago; idempotencia orden | **A** `M09BeneficioCartolaAcreditacionTest` | **A** `e2e-m09-m10-beneficio-pago.mjs` (`E2E_M09_M10_BENEFICIO_PAGO_OK`) | QA § INT-07 |
| **INT-08** | Aportes reverso CON-09 + auditoría | Reverso único; bitácora | **A** `AportesReversoTest` | **P** batch UI | `e2e-m07-m12-auditoria-abono.mjs` |
| **INT-09** | Bonos M06 → Finanzas / cartola | Despacho y acreditación parcial | **A** `M06BonosDespachoAcreditacionTest` | **P** batch largo / interrumpido | `e2e-m06-finanzas-cartola.mjs`; verify HTTP `m06_*` en repo |
| **INT-10** | Reportes RF-18 ayudas; filtro bono; export | Excel alineado; Tesorería sin Excel | **A** `M13CartolaAyudasExportTest` + `verify_demo_municipal_reportes.php` | **A** `e2e-municipal-demo-reportes.mjs` | `VERIFICAR_ENTREGA_MUNICIPAL_OK` / `VERIFY_DEMO_MUNICIPAL_REPORTES_OK` |
| **INT-11** | Auditoría directorio multi-módulo | Lectura y sanitización | **A** `M12ConsultaBitacoraApiTest` | **P** batch UI | `e2e-m12-auditoria.mjs` |
| **INT-12** | M15 antigüedad + correo simulado | Escalación demo; sin duplicar correo | **A** `M15EscalacionAntiguedadTest`, `M15CorreoEntregaTest` | **P** no completado en batch | `e2e-m15-escalacion.mjs` |

**Criterio de cierre demo (QA):** los **12** tramos quedan **acreditados por PHPUnit/API**; la UI Playwright en orquestación masiva es **parcial** salvo **INT-07** e **INT-10** (entrega municipal en navegador).

---

## 4. PHPUnit vs Playwright — pendientes explícitos

| Ámbito | Estado | Detalle |
|--------|--------|---------|
| **PHPUnit / API** | **Cerrado demo** | INT-01…12 + controles permisos/duplicidad/saldos (MATRIZ § controles prioritarios) |
| **Playwright batch INT** | **P** en INT-01–06, 08–09, 11–12 | Timeouts login UI bajo reciclaje Vite/API en `qa-cierre-int-instalacion.sh`; no invalida evidencia Feature |
| **Playwright INT-07, INT-10** | **A** | Beneficio–cartola y demo municipal reportes |
| **E2E INT-03b (consulta respaldos)** | **Pen** | Cubierto por Feature nuevo; falta script UI y cierre en commit |
| **PV-10 productivo / M15 correo real / M06 Excel prod.** | **Pen / B** | [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](../APROBACIONES_MUNICIPALES_PENDIENTES.md) |
| **Sesión usuario final firmada** | **Pen** | Solo plantilla [`ACTA_VALIDACION_USUARIO_PENDIENTE.md`](../ea3/ACTA_VALIDACION_USUARIO_PENDIENTE.md); **no** hay acta completada en repo |

---

## 5. Pruebas automatizadas (backend)

Comando:

```bash
cd backend && php artisan test
```

| Métrica | Valor (2026-12-25) | Nota |
|---------|-------------------|------|
| Tests | **488** | +7 vs cierre **481** (tests M04 consulta en árbol local) |
| Aprobados | **488** | 0 fallidos |
| Assertions | **3648** | |
| Duración referencia | ~94 s | Máquina de desarrollo |

Incluye `DemoSeederEntornoTest` (seeders demo bloqueados fuera de `local`/`testing`).

---

## 6. Cobertura unitaria del módulo de lógica

Medición con **PCOV** (extensión `pcov` activa):

```bash
cd backend && php artisan test --coverage
```

**Alcance exacto** (definido en `backend/phpunit.xml`, sección `<source><include>`):

- `app/Services/Reembolso/**/*.php`
- `app/Services/Incorporacion/**/*.php`

**No incluye:** controladores HTTP, modelos Eloquent, políticas M11/M07, ni resto de `app/Services/*`.

| Métrica | Valor |
|---------|--------|
| **Líneas combinadas (ámbito anterior)** | **91,6 %** |
| Incorporación | `ReglasIncorporacion` **100 %**; `AprobarIncorporacionService` **93,7 %**; `CrearSolicitudIncorporacionService` **92,1 %**; `RechazarIncorporacionService` **85,2 %** |
| Reembolso (muestra) | `DocumentoRequisitoService`, `AdjuntosReembolsoHttp`, `CupoSaludService` **100 %**; `PoliticaRespaldosReembolso` **73,4 %** *(nuevo)*; `ReglasReembolso` **85,0 %** |

La cobertura refleja el árbol local con política M04 consulta; en **`a5decb2`** sin esos archivos, el total documentado en incorporaciones era **~93,3 %** sobre el mismo ámbito (`INCORPORACIONES.md` / corte EA2+incorporaciones).

---

## 7. Validación con usuario final

| Ítem | Estado |
|------|--------|
| Acta firmada / acta PDF en repositorio | **No existe** |
| Evidencia sustituta | Pruebas automáticas, `verificar-entrega-municipal.sh`, capturas EA3 (`docs/ea3/manual-usuario/capturas/`), diagramas (`docs/ea3/diagramas-flujo/`), guion [`docs/GUION_DEFENSA_EA3_14m30.md`](../GUION_DEFENSA_EA3_14m30.md) |
| Acción pendiente | Completar acta y guardar como `ACTA_VALIDACION_USUARIO_COMPLETADA.md` |

---

## 8. Comandos de reproducción rápida

```bash
# Suite completa
cd backend && php artisan test

# Cobertura lógica Reembolso + Incorporación
cd backend && php artisan test --coverage

# Build SPA
cd frontend && npm run build

# Verificación municipal (requiere install + API demo)
./deploy/paquete-municipal/verificar-entrega-municipal.sh /ruta/destino
```

---

## 9. Conclusión EA3

El piloto queda **validado técnicamente** para defensa EA3 mediante **matriz INT** cubierta por **PHPUnit/API**, reportes **INT-10** en demo municipal y entregables EVA en `docs/ea3/` (`diagramas-flujo/`, `informe/`, `manual-usuario/`). Quedan **pendientes explícitos:** orquestación Playwright batch (salvo INT-07/10), **sesión con usuario final**, aprobaciones municipales productivas y commit/consolidación de la política **consulta Fonasa** (respaldos M04) en `main`.

*Documento único de validación EA3 · evidencias en `docs/evidencias-ea3/`.*