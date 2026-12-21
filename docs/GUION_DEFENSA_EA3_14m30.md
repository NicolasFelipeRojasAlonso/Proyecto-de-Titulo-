# Guion defensa EA3 — Portal Comité de Bienestar Peralillo

**Duración total:** 14 minutos 30 segundos (3 bloques de 4:50)  
**Cámaras:** encendidas en los tres integrantes durante toda la presentación  
**Reparto:** A solicita · B revisa y aprueba · C registra pago, cartola y cierre  

---

## Entorno demo municipal

| Ítem | Valor |
|------|--------|
| Base de datos | `backend/database/demo_municipal_peralillo.sqlite` (aislada) |
| Regenerar datos | `cd backend && php scripts/prepare_demo_municipal_sqlite.php` |
| API | `php scripts/serve_e2e_sqlite.php database/demo_municipal_peralillo.sqlite 8010` |
| Frontend | `cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8010 npm run dev -- --port 5173` |
| Clave única | `Peralillo2026` |

**Nota:** Tras `prepare`, existe folio **000001** (María Venegas, medicamentos **$18.500**, pagado **TR-DEMO-MUNI**). En la defensa se crea una **segunda** solicitud en vivo; anotar el folio que muestre la app (habitualmente **000002**).

---

## Cuentas y pantallas clave

| Rol | Correo | Uso en el guion |
|-----|--------|----------------|
| Socia | `maria.venegas@peralillo.demo` | Nombre en UI: **María Venegas** |
| Directorio (aprobar) | `administracion@peralillo.demo` | Revisar y **Aprobar solicitud** |
| Tesorería | `tesoreria@peralillo.demo` | Solo consulta; **no** usar para aprobar reembolso en matriz demo |

**Pago reembolso salud:** `/directorio/solicitudes/{id}` → panel **Registrar pago** (no registrar en Finanzas).  
**Finanzas** (`/directorio/finanzas`): solo consulta egresos ya registrados.  
**Cartola socia:** `/socio/cartola`.

**Nueva solicitud sugerida:** Consulta médica, **$25.000**, Fonasa, fecha últimos 7 días, documentos que exija el tipo.

---

## Bloque 1 — 0:00 a 4:50 — Integrante A (socia solicita)

| Tiempo | Qué decir | Pantalla | Transición |
|--------|-----------|----------|------------|
| 0:00–0:45 | Presentar proyecto, demo municipal con SQLite aislada, flujo HU-03: María Venegas solicita reembolso → Directorio aprueba → registro de pago → cartola. | Portada o `/login` | — |
| 0:45–1:30 | “Ingreso como socia.” | Login `maria.venegas@peralillo.demo` | Entrar |
| 1:30–3:30 | Explicar validaciones RF-05, RF-07, RF-08. Mencionar que **000001** ya está pagada en la base; crear **nueva** solicitud consulta **$25.000**. | `/socio/reembolsos` → enviar | Anotar **folio en pantalla** |
| 3:30–4:30 | “Pendiente de revisión; cupo reservado.” | `/socio/solicitudes` | Mostrar folio y estado |
| 4:30–4:50 | “Paso a [B], cuenta **Administración**.” | — | B toma pantalla |

---

## Bloque 2 — 4:50 a 9:40 — Integrante B (revisa y aprueba)

| Tiempo | Qué decir | Pantalla | Transición |
|--------|-----------|----------|------------|
| 4:50–5:40 | Cerrar sesión socia. Login Directorio con administración. | `/login` → `administracion@peralillo.demo` | Entrar |
| 5:40–7:20 | Abrir el folio que creó María (el visible en bandeja, ej. **000002**). | `/directorio/solicitudes` → `/directorio/solicitudes/{id}` | Revisar documentos y cupo |
| 7:20–8:50 | Clic **Aprobar solicitud**. “Queda pendiente registro de pago (RF-09/RF-10).” | Misma pantalla Revisión | Estado pago pendiente |
| 8:50–9:40 | “El pago lo registra [C] aquí mismo, no en Finanzas.” | Botón **Registrar pago** visible, sin ejecutar | Paso a C |

---

## Bloque 3 — 9:40 a 14:30 — Integrante C (pago, cartola, cierre)

| Tiempo | Qué decir | Pantalla | Transición |
|--------|-----------|----------|------------|
| 9:40–11:30 | Registrar pago: transferencia, referencia (ej. **TR-DEMO-DEF**), monto **$25.000**. | `/directorio/solicitudes/{id}` → **Registrar pago** | Solicitud pagada |
| 11:30–12:40 | (Opcional breve) “Egreso visible en Finanzas solo como consulta.” | `/directorio/finanzas` — Reembolsos de salud | Solo lectura |
| 12:40–13:50 | Login María. Cartola RF-18: **000001** + nuevo pago. | `/socio/cartola` | — |
| 13:50–14:10 | Cierre técnico: flujo integral, pruebas backend, demo sintético. | Cartola o Mis solicitudes | — |
| 14:10–14:30 | **Extra único (elegir uno):** **Excel (recomendado):** `administracion@peralillo.demo` → `/directorio/reportes` → María Venegas → Salud → Generar Excel. *Alternativa:* pago por lote en Finanzas (RF-12), solo si no hubo Excel. | Reportes o Finanzas | Despedida |

---

## Plan B

Si falla la demo en vivo: capturas en `docs/evidencias-ea2/` (flujo reembolso RF-01 a RF-18).

---

## Referencia rúbrica (C1, resumen)

- **20 RF** EA1; **RF-19** implementado en M14 (validación municipal pendiente).
- **RF-18** parcial en catálogo de informes [T]; cartola + Excel operativos en demo municipal.
- Ensayo previo: un ciclo completo anotando folio real tras el envío de María.

*Documento generado para defensa oral EA3 — TIP-INF-401. Datos de demostración; no producción municipal.*