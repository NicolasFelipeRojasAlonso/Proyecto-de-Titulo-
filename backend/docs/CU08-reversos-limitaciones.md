# CU-08 Reversos — limitaciones de autorización

Los endpoints `POST /api/directorio/aportes/abonos/{id}/revertir` y
`POST /api/directorio/aportes/regularizaciones/{id}/revertir` aplican hoy la
misma regla que el resto de M07 en **local/testing**: rol **directorio** y flag
`bienestar.aportes.habilitado`.

Los permisos granulares del PDF (`aportes.abono.revertir`,
`aportes.regularizacion.revertir`) dependen de **M11** y **FV-05**, pendientes
de homologación municipal. Hasta entonces no se exige matriz M11 en producción.