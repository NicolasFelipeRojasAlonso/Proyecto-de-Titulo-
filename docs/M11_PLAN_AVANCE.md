# M11 · Plan de avance (rama `feature/roles-permisos`)

Datos sintéticos en local/testing. Aprobaciones municipales en PV: pendiente de registro separado.

## Verificación registrada

| CU | Commit | PHPUnit | Build | Playwright | Notas |
|----|--------|---------|---------|------------|-------|
| CU-06 Delegaciones | `24137023bd9b13047a72dfe72f3dd394ff162fa5` | 182 passed | OK | `E2E_M11_DELEGACIONES_OK` | SEC-04–06 verificados |
| CU-07 Matrices | `0ccf503` | 189 passed | `vue-tsc` + `vite build` OK | `E2E_M11_POLITICA_OK` | ACC-09, SEC-08, rollback auditoría |
| CU-01 Ficha/historial | `60f3bf7d76980c3f2c66fde3fd2355ef90ed888f` | 189 passed | OK | `E2E_M11_FICHA_OK` | Ficha + historial; 403 sin `seguridad.historial.consultar` |

### Salida PHPUnit (cierre entrega 2)

```
Tests:    189 passed (1170 assertions)
Duration: 11.14s
```

### Salida build (cierre entrega 2)

```
vite v8.3.5 built in 950ms
```

## Pendiente (plan maestro)

- Integraciones permisos M11 en M01/M12.
- Piloto permisos M11 en M07.