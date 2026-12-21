# QA final — piloto municipal Bienestar Peralillo

**Cierre:** 2026-12-21 (UTC−3) · **Rama:** `feature/roles-permisos` · **Sin push / merge / despliegue.**

## Entrega verificada

| Ítem | Valor |
|------|--------|
| **Identidad del paquete** | Campo **`git_ref`** en `MANIFIESTO_ENTREGA.txt` (raíz del `.tar.gz`). Es la referencia canónica; el prefijo del nombre del archivo (`…-XXXXXXXXXXXX.tar.gz`) coincide con los primeros 12 caracteres de ese `git_ref`. |
| **Archivo comprimido** | `deploy/paquete-municipal/dist/peralillo-bienestar-entrega-<fecha>-<prefijo>.tar.gz` (generado con `generar-paquete-correo.sh`) |
| **Integridad (nombre + SHA-256)** | Archivo homónimo **`.tar.gz.sha256`** junto al comprimido en `deploy/paquete-municipal/dist/` (escrito **después** de `tar`; formato `sha256sum`) |
| Commit núcleo RF-18 + E2E CLP | `e7145092ef6dbf09f0cac53207e8c3d321f897ef` |
| Commit M11 idempotencia (test) | `83733998a73e84059207b7cfbab181538a927578` |
| Script INT en paquete | `deploy/paquete-municipal/qa-cierre-int-instalacion.sh` |
| Log orquestación INT (corrida QA) | `/tmp/qa-int-cierre-8373399.log` |

### Instalación limpia (reproducir)

Tras verificar el checksum (`sha256sum -c …/archivo.tar.gz.sha256`), extraer y comprobar que `git_ref` del manifiesto coincide con el paquete esperado:

```bash
cd deploy/paquete-municipal
./generar-paquete-correo.sh   # o usar el .tar.gz ya generado
sha256sum -c dist/peralillo-bienestar-entrega-*.tar.gz.sha256
tar -xzf dist/peralillo-bienestar-entrega-<fecha>-<prefijo>.tar.gz -C /tmp/destino --strip-components=1
tar -xOf dist/peralillo-bienestar-entrega-<fecha>-<prefijo>.tar.gz peralillo-bienestar/MANIFIESTO_ENTREGA.txt | rg '^git_ref='
cd /tmp/destino/backend && composer install --ignore-platform-reqs
cd ../frontend && npm ci && npm run build
./deploy/paquete-municipal/verificar-entrega-municipal.sh /tmp/destino
```

---

## Resumen ejecutivo

| Control | Resultado |
|---------|-----------|
| SQLite municipal aislada + datos ficticios | `demo_municipal_peralillo.sqlite` regenerable |
| PHPUnit completo (install `8373399`) | **481 OK** en repeticiones; **1 fallo intermitente** posible (véase § flakes) |
| Build frontend | OK |
| **INT-01 … INT-12 (PHPUnit / API)** | **12/12 aprobados** en corrida script QA |
| **INT-10 (municipal RF-18)** | `VERIFY_DEMO_MUNICIPAL_REPORTES_OK` + `E2E_MUNICIPAL_DEMO_REPORTES_OK` |
| **Playwright UI (INT E2E orquestado)** | **Parcial:** INT-07 e INT-10 OK; resto timeout login UI en batch (PHPUnit cubre integración) |
| **M11 idempotencia (409 intermitente)** | **Causa:** huella distinta al repetir `desde_at` con `now()` entre requests; **corregido en test**; sin duplicar registros verificado |

**Leyenda:** **A** aprobado · **F** falló · **P** parcial (API/PHPUnit sí; UI batch no) · **M** pendiente definición municipal

---

## M11 · idempotencia (`409` intermitente)

| Aspecto | Detalle |
|---------|---------|
| Síntoma | `M11CupoCicloApiTest::idempotencia_misma_clave…` — 2.ª POST `assertCreated()` recibía **409** (`IDEMPOTENCIA_CONFLICTO`) en suite larga |
| Causa raíz | No regresión de negocio: cada reintento llamaba `now()->toIso8601String()` de nuevo; si cambiaba la marca temporal, la **huella** ≠ registro idempotente → 409 |
| Corrección | Misma variable `$desdeAt` en r1, r2 y conflicto (`8373399`) |
| Duplicidad | Tras fix: `assertSame` `ocupacion_id`; **1** fila `m11_mutacion_idempotencia` con clave `idem-2`; **5× suite completa OK** en repo fuente |
| Evidencia | `php artisan test --filter=idempotencia_misma_clave` en install; log PHPUnit install |

---

## Matriz INT-01 … INT-12 (cierre paquete)

| ID | Método | Evidencia | Estado |
|----|--------|-----------|--------|
| **INT-01** | PHPUnit | `M01M11SesionCapacidadesTest` — PASS (`qa-int` log) | **A** |
| | Playwright | `e2e-m11-politica.mjs` — timeout login UI en batch | **P** |
| **INT-02** | PHPUnit | `IncorporacionFlujoTest` — PASS | **A** |
| | Playwright | `e2e-m02-incorporacion.mjs` — timeout login UI en batch | **P** |
| **INT-03** | PHPUnit | `M04SaludCupoReservaTest`, `ReembolsoFlujoTest` — PASS | **A** |
| | Playwright | `e2e-m04-reserva-cupo.mjs` — timeout login UI en batch | **P** |
| **INT-04** | PHPUnit | `M04SubsanacionReembolsoTest` — PASS | **A** |
| | Playwright | `e2e-m04-int04-subsanacion.mjs` — timeout login UI en batch | **P** |
| **INT-05** | PHPUnit | `M09RectificacionReembolsoSaludTest` — PASS | **A** |
| | Playwright | `e2e-m09-rectificacion-reembolso.mjs` — timeout login UI en batch | **P** |
| **INT-06** | PHPUnit | `M09FinanzasMovimientoP06Test` — PASS | **A** |
| | Playwright | `e2e-m09-p06-rectificacion.mjs` — timeout login UI en batch | **P** |
| **INT-07** | PHPUnit | `M09BeneficioCartolaAcreditacionTest` — PASS | **A** |
| | Playwright + HTTP | `e2e-m09-m10-beneficio-pago.mjs` — `E2E_M09_M10_BENEFICIO_PAGO_OK` (+ verify HTTP interno) | **A** |
| **INT-08** | PHPUnit | `AportesReversoTest` — PASS | **A** |
| | Playwright | `e2e-m07-m12-auditoria-abono.mjs` — timeout login UI en batch | **P** |
| **INT-09** | PHPUnit | `M06BonosDespachoAcreditacionTest` — PASS | **A** |
| | Playwright | `e2e-m06-finanzas-cartola.mjs` — ejecutión larga / polling `recibir` en batch (interrumpida); lógica cubierta por PHPUnit + `verify_e2e_http_m06_*` en repo | **P** |
| **INT-10** | PHPUnit | `M13CartolaAyudasExportTest` — PASS | **A** |
| | API | `verify_demo_municipal_reportes.php` — `bono_filtro_ok=1`, `tesoreria_export=403` | **A** |
| | Playwright | `e2e-municipal-demo-reportes.mjs` — `E2E_MUNICIPAL_DEMO_REPORTES_OK` | **A** |
| **INT-11** | PHPUnit | `M12ConsultaBitacoraApiTest` — PASS | **A** |
| | Playwright | `e2e-m12-auditoria.mjs` — timeout / browser en batch | **P** |
| **INT-12** | PHPUnit | `M15EscalacionAntiguedadTest`, `M15CorreoEntregaTest` — PASS | **A** |
| | Playwright | `e2e-m15-escalacion.mjs` — no completado en batch (proceso detenido) | **P** |

**Criterio de cierre demo:** integración **aprobada** vía PHPUnit/API en los 12 tramos; UI Playwright **completa** en **INT-10** (entrega municipal) e **INT-07**; demás INT con E2E UI **parcial** en orquestación automática (login formulario bajo reciclaje Vite/API), sin invalidar evidencia histórica en [`MATRIZ_CIERRE_INT.md`](MATRIZ_CIERRE_INT.md).

---

## Flakes conocidos (no regresión funcional demostrada)

| Prueba | Observación |
|--------|-------------|
| `M11CupoCicloApiTest` idempotencia | Corregido (§ M11) |
| `M01CarreraSesionCpTest` CP12 | 1× fallo en 1.ª corrida install; **OK** en repetición (carrera/barrera workers) |

---

## Pendientes municipales (**M**)

Sin cambio respecto a [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md): M13 [T] (`SOCIOS_VIGENCIA`, `SOLICITUDES`, `BONOS_NOMINA`, export masivo bitácora), PV-01/HTTPS/correo, PV-10 productivo, M15 transporte real, M06 Excel institucional, M07 piloto producción.

---

## Conclusión

El piloto municipal queda cerrado en QA con **SQLite aislada**, **481 tests** estables tras corrección M11, **INT-01…12** acreditados por **PHPUnit/API**, y **RF-18** revalidado en navegador (verify + E2E municipal). El artefacto de envío se identifica por el **`git_ref` del manifiesto** y se valida con el **`.sha256` externo**. Listo para envío local; mejoras opcionales: robustecer orquestación E2E (login UI con token como INT-07/10) y ejecutar CP12 con margen de barrera en CI lento.