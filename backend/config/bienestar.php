<?php

/**
 * PENDIENTE_VALIDACION_CLIENTE_PV02: período enero–junio no bloqueante hasta confirmación operativa.
 */
return [
    /** M02 vigencia histórica y carencia · sintético local/testing (pp. 8–9, 22 impresas). */
    'm02' => [
        'pv_vigencia_afiliacion_sintetica' => env('M02_PV_VIGENCIA_AFILIACION_SYNTH', true),
        'pv_intervalos_afiliacion_sintetico' => env('M02_PV_INTERVALOS_AFILIACION_SYNTH', true),
        'pv_reingreso_sintetico' => env('M02_PV_REINGRESO_SYNTH', true),
        'pv_entrega_rrhh_sintetica' => env('M02_PV_ENTREGA_RRHH_SYNTH', true),
        /** reinicio_completo | continuidad_acreditada */
        'reingreso_carencia_modo' => env('M02_REINGRESO_CARENCIA_MODO', 'reinicio_completo'),
        'reingreso_gap_max_dias_continuidad' => (int) env('M02_REINGRESO_GAP_MAX_DIAS', 365),
        'reingreso_exige_historia_certificada' => (bool) env('M02_REINGRESO_EXIGE_HISTORIA', false),
        'productivo_pendiente' => true,
        'fv05_canal_rrhh_pendiente' => true,
        'pv12_formato_rrhh_pendiente' => true,
        'pv_consulta_permisos_sintetico' => env('M02_PV_CONSULTA_PERMISOS_SYNTH', true),
        'pv09_backfill_socios_sintetico' => env('M02_PV09_BACKFILL_SYNTH', true),
        'entrega_rrhh_campos_autorizados' => [
            'socio_id',
            'run',
            'nombre',
            'grado',
            'calidad_contractual',
            'fecha_alta_efectiva',
            'vigencia_version',
            'clave_canonica',
            'estado',
            'canal',
        ],
    ],

    'incorporacion' => [
        'periodo_incorporacion_bloqueante' => false,
        'zona_horaria_periodo' => env('M02_INC_ZONA_PERIODICIDAD', 'America/Santiago'),
        /** Sintético: bloqueo fuera de enero–junio; producción depende de PV-02 municipal. */
        'pv02_periodo_productivo_pendiente' => true,
        'mensaje_periodo_ordinario' => 'Según la regla documentada, el período ordinario de incorporación corresponde a enero–junio. Esta condición se encuentra pendiente de validación operativa.',
        /** Solo testing: fuerza excepción al materializar cargas para CAR-10 (rollback transaccional). */
        'simular_fallo_materializacion_carga' => env('M02_FALLO_MATERIALIZACION_CARGA', false),
        /** FV-04: aviso por correo productivo institucional pendiente de habilitación municipal. */
        'fv04_correo_productivo_pendiente' => true,
    ],

    /**
     * M04 salud — PV-10 subsanación socio tras observación (sintético local/testing; productivo pendiente municipal).
     */
    'm05' => [
        'pv10_subsanacion_sintetica' => env('M05_PV10_SUBSANACION_SYNTH', true),
        'pv10_subsanacion_productiva_pendiente' => true,
        'pv10_dias_ventana_subsanacion' => (int) env('M05_PV10_DIAS_VENTANA', 60),
        'pv10_evidencia_declaracion_id' => (int) env('M05_PV10_EVIDENCIA_ID', 1041),
        'pv03_colegiada_sintetica' => env('M05_PV03_COLEGIADA_SYNTH', false),
        'pv03_colegiada_productiva_pendiente' => true,
        'pv03_quorum_favorables_synth' => (int) env('M05_PV03_QUORUM_FAVOR', 2),
        'pv03_evidencia_acta_id' => (int) env('M05_PV03_EVIDENCIA_ACTA', 100),
        'pv03_beneficios_colegiados_synth' => ['ESCOLARIDAD'],
    ],

    'm04' => [
        'pv10_subsanacion_sintetica' => env('M04_PV10_SUBSANACION_SYNTH', true),
        'pv10_subsanacion_productiva_pendiente' => true,
        'pv10_dias_ventana_subsanacion' => (int) env('M04_PV10_DIAS_VENTANA', 60),
        'pv10_evidencia_declaracion_id' => (int) env('M04_PV10_EVIDENCIA_ID', 1040),
        'pv10_campos_editables' => ['monto_solicitado', 'documentos'],
    ],

    /** PV-12: plantilla oficial RR.HH. pendiente; perfil sintético versionado para local/testing. */
    'aportes' => [
        'habilitado' => env('APORTES_API_HABILITADO'),
        'max_bytes' => 5 * 1024 * 1024,
        'max_filas' => 10_000,
        'perfiles_solo_desarrollo' => [
            'PERALILLO_RRHH_SYNTH',
        ],
        'fuentes_base_solo_desarrollo' => [
            'PERALILLO_RRHH_BASE_SYNTH',
        ],
        'fuentes_base' => [
            'PERALILLO_RRHH_BASE_SYNTH' => [
                'regla_version' => 'PV-M07-01-SYNTH-1',
            ],
        ],
        'carga_comprobantes_habilitada' => env('APORTES_CARGA_COMPROBANTES'),
        /** Piloto M11 en M07: denegar por capacidades aunque users.rol sea directorio (solo local/testing). */
        'piloto_permisos_m11' => env('APORTES_PILOTO_PERMISOS_M11'),
        'comprobantes_financieros' => [
            'max_bytes' => 2 * 1024 * 1024,
            'mimes' => ['application/pdf', 'image/jpeg', 'image/png'],
            'extensiones' => ['pdf', 'jpg', 'jpeg', 'png'],
        ],
        'perfiles' => [
            'PERALILLO_RRHH_SYNTH' => [
                'version' => 1,
                'hoja' => 'Nomina',
                'fila_encabezado' => 1,
                'codigo_descuento' => '47',
                'formato_fecha' => 'Y-m-d',
                'encabezados' => [
                    'codigo_movimiento' => 'codigo_movimiento',
                    'nombre' => 'nombre',
                    'apellido' => 'apellido',
                    'run' => 'run',
                    'monto_transferido' => 'monto_transferido',
                    'fecha_pago' => 'fecha_pago',
                ],
                'columnas' => [
                    'codigo_movimiento' => 'A',
                    'nombre' => 'B',
                    'apellido' => 'C',
                    'run' => 'D',
                    'monto_transferido' => 'E',
                    'fecha_pago' => 'F',
                ],
            ],
        ],
    ],

    'reportes' => [
        'cartola_socio_habilitada' => env('REPORTES_CARTOLA_SOCIO_HABILITADA', true),
    ],

    'beneficios' => [
        'solicitudes_habilitadas' => env('BENEFICIOS_SOLICITUDES_HABILITADAS', true),
    ],

    'finanzas' => [
        'ordenes_pago_habilitadas' => env('FINANZAS_ORDENES_PAGO_HABILITADAS', true),
    ],

    'bonos_masivos' => [
        'habilitados' => env('BONOS_MASIVOS_HABILITADOS', true),
        'max_bytes' => 5 * 1024 * 1024,
        'max_filas' => 10_000,
        'perfiles_solo_desarrollo' => [
            'NAVIDAD_LOTE_SYNTH',
            'VACACIONES_LOTE_SYNTH',
        ],
        'perfiles' => [
            'VACACIONES_LOTE_SYNTH' => [
                'version' => 1,
                'hoja' => 'Vacaciones',
                'fila_encabezado' => 1,
                'encabezados' => [
                    'nombre' => 'nombre',
                    'apellidos' => 'apellidos',
                    'run' => 'run',
                    'decreto_ref' => 'decreto_ref',
                    'respaldo_documento_id' => 'respaldo_documento_id',
                ],
                'columnas' => [
                    'nombre' => 'A',
                    'apellidos' => 'B',
                    'run' => 'C',
                    'decreto_ref' => 'D',
                    'respaldo_documento_id' => 'E',
                ],
            ],
            'NAVIDAD_LOTE_SYNTH' => [
                'version' => 1,
                'hoja' => 'Navidad',
                'fila_encabezado' => 1,
                'encabezados' => [
                    'nombre' => 'nombre',
                    'apellidos' => 'apellidos',
                    'run' => 'run',
                    'importe_referencia' => 'importe_referencia',
                ],
                'columnas' => [
                    'nombre' => 'A',
                    'apellidos' => 'B',
                    'run' => 'C',
                    'importe_referencia' => 'D',
                ],
            ],
        ],
    ],

    /** M08 Aporte municipal — datos y UTM sintéticos en local/testing (HU-08). */
    'm08' => [
        'habilitado' => env('M08_APORTE_MUNICIPAL_HABILITADO', true),
        'factor_utm' => '4',
        'fuente_demostracion_evidencia_id' => 8100,
        /** PV-M08: en sintético permite recepciones parciales que no suman el cálculo anual. */
        'politica_sintetica_excedente' => true,
        'politica_cuotas_productiva_pendiente' => true,
        'utm_oficial_pendiente' => true,
        'rectificaciones_pendientes' => true,
    ],

    /** M15 avisos portal — correo y antigüedad en entregas posteriores (RF-20, p. 11). */
    'm15' => [
        'despachar_tras_commit' => env('M15_DESPACHAR_TRAS_COMMIT', true),
        /** Producción: transporte institucional pendiente de habilitación (p. 11). */
        'correo_institucional_pendiente' => true,
        'correo_prueba_habilitado' => env('M15_CORREO_PRUEBA', true),
        'correo_simulacion_modo' => env('M15_CORREO_SIM', 'aceptar'),
        'escalaciones_productivas_pendientes' => true,
        'alertas_antiguedad_pendientes' => false,
        'umbrales_rf20_pendientes' => false,
        'umbrales_sinteticos_habilitados' => true,
        'usar_m14_si_publicada' => true,
        'politica_rf20_codigo' => 'ALERTAS_ANTIGUEDAD_RF20_SYNTH',
        'umbrales_sinteticos' => [
            ['desde' => 0, 'hasta' => 9, 'nivel' => null, 'etiqueta' => null],
            ['desde' => 10, 'hasta' => 19, 'nivel' => 'SEGUIMIENTO', 'etiqueta' => 'Seguimiento'],
            ['desde' => 20, 'hasta' => 30, 'nivel' => 'ATENCION', 'etiqueta' => 'Atención'],
            ['desde' => 31, 'hasta' => null, 'nivel' => 'REZAGO', 'etiqueta' => 'Rezago'],
        ],
    ],

    'm09' => [
        'pago_tercero_sintetico' => env('M09_PAGO_TERCERO_SYNTH', false),
        'pago_tercero_productivo_pendiente' => true,
    ],

    /** M03 baja/reactivación Directorio · PV-M03-01 sintético (productivo pendiente municipal). */
    /** M01 sesión web piloto (CP01–CP07); activación/recuperación productiva pendientes. */
    'm01' => [
        'sesion_web_habilitada' => env('M01_SESION_WEB', true),
        'emitir_bearer_en_transicion' => env('M01_EMITIR_BEARER', true),
        'inactividad_minutos' => (int) env('M01_INACTIVIDAD_MIN', 30),
        'vida_absoluta_horas' => (int) env('M01_VIDA_ABSOLUTA_H', 8),
        'rutas_sin_tocar_inactividad' => [
            'api/auth/me',
        ],
        'validar_csrf_en_testing' => env('M01_VALIDAR_CSRF_TESTS', false),
        'activacion_productiva_pendiente' => true,
        'recuperacion_productiva_pendiente' => true,
        'corte_productivo_pendiente' => true,
        'pv08_productivo_pendiente' => true,
        'enlace_activacion_horas' => (int) env('M01_ENLACE_ACTIVACION_H', 72),
        'enlace_recuperacion_horas' => (int) env('M01_ENLACE_RECUPERACION_H', 24),
        'ventana_limites_corta_seg' => (int) env('M01_LIMITE_VENTANA_CORTA_S', 900),
        'login_limite_par_15min' => (int) env('M01_LOGIN_LIMITE_PAR', 5),
        'login_limite_ip_15min' => (int) env('M01_LOGIN_LIMITE_IP', 30),
        'recuperacion_limite_ip_15min' => (int) env('M01_REC_LIMITE_IP_15', 15),
        'recuperacion_limite_email_hora' => (int) env('M01_REC_LIMITE_MAIL_H', 3),
        'confirmacion_limite_ip_15min' => (int) env('M01_CONF_LIMITE_IP_15', 10),
        'limitador_forzar_indisponible' => env('M01_LIMITADOR_INDISPONIBLE', false),
        'limitador_almacen_validacion_pendiente' => true,
        'cliente_legado_habilitado' => env('M01_CLIENTE_LEGADO', true),
        'transicion_corte_productivo_pendiente' => true,
        'recuperacion_procesar_inline' => env('M01_REC_PROCESAR_INLINE', true),
        'correo_sim_habilitado' => env('M01_CORREO_SIM', true),
        'correo_sim_guardar_sello' => env('M01_CORREO_SIM_SELLO', true),
        'correo_sim_procesar_inline' => env('M01_CORREO_PROCESAR_INLINE', true),
        'correo_simulacion_modo' => env('M01_CORREO_SIM_MODO', 'aceptar'),
        'correo_entrega_vence_horas' => (int) env('M01_CORREO_VENCE_H', 48),
        'correo_sim_purgar_sello_al_finalizar' => env('M01_CORREO_PURGA_SELLO', true),
        'correo_sim_dedup_incierta' => env('M01_CORREO_DEDUP_INCIERTA', true),
        'correo_remitente_productivo_pendiente' => true,
        'concurrencia_barrier_segundos' => (int) env('M01_BARRIER_SEG', 30),
    ],

    'm03' => [
        'pv01_vigencia_sintetica' => env('M03_PV01_VIGENCIA_SYNTH', false),
        'pv01_productivo_pendiente' => true,
        'pv02_run_cruce_sintetico' => env('M03_PV02_RUN_CRUCE_SYNTH', false),
        'pv02_politica_run_validada' => env('M03_PV02_RUN_POLITICA_VALIDADA', false),
        'pv02_productivo_pendiente' => true,
        'pv06_rectificacion_run_sintetica' => env('M03_PV06_RECTIFICACION_RUN_SYNTH', false),
        'pv10_backfill_sintetico' => env('M03_PV10_BACKFILL_SYNTH', false),
        'pv10_productivo_pendiente' => true,
        'pv11_datos_historicos_pendiente' => true,
        'pv13_motor_despliegue_pendiente' => true,
    ],
];