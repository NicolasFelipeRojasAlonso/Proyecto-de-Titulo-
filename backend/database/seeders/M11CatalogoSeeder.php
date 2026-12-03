<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo M11 (p. 5–7) y códigos de dominio (p. 7–8) + átomos M07 (p. 18; referencia p. 19).
 * No crea políticas VIGENTE, matrices ni ocupaciones.
 */
class M11CatalogoSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('roles')->exists()) {
            return;
        }

        $ahora = now();

        $roles = [
            [
                'codigo' => 'ADMIN_COMITE',
                'nombre' => 'Administración del Comité',
                'descripcion' => 'Titular reservado al cupo 1. Facultades de administración M11 p. 5.',
                'tipo' => 'ADMIN',
                'activo' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ],
            [
                'codigo' => 'DIRECTIVO_REF',
                'nombre' => 'Directivo de referencia',
                'descripcion' => 'Rol de referencia para matrices futuras; sin asignación automática.',
                'tipo' => 'DIRECTIVO',
                'activo' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ],
            [
                'codigo' => 'FUNCIONAL_REF',
                'nombre' => 'Funcional de referencia',
                'descripcion' => 'Rol funcional de referencia para matrices futuras.',
                'tipo' => 'FUNCIONAL',
                'activo' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ],
        ];
        DB::table('roles')->insert($roles);

        $permisos = $this->definirPermisos($ahora);
        DB::table('permisos')->insert($permisos);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function definirPermisos(\DateTimeInterface $ahora): array
    {
        $filas = [];
        $ctxSeg = 'M11';
        $ctxDom = 'DOMINIO';
        $ctxAportes = 'M07';

        $agregar = function (
            string $codigo,
            string $nombre,
            string $contexto,
            bool $reservado = false,
            bool $delegable = false,
            ?array $alcances = null,
        ) use (&$filas, $ahora): void {
            $filas[] = [
                'codigo' => $codigo,
                'nombre' => $nombre,
                'descripcion' => null,
                'contexto' => $contexto,
                'reservado' => $reservado,
                'delegable' => $delegable,
                'alcances_admisibles' => $alcances ? json_encode($alcances) : null,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        };

        foreach ([
            ['seguridad.usuario.consultar', 'Consultar usuarios de acceso', true],
            ['seguridad.cupo.consultar', 'Consultar cupos directivos', false],
            ['seguridad.cupo.asignar', 'Asignar cupo directivo', true],
            ['seguridad.cupo.habilitar', 'Habilitar ocupación de cupo', true],
            ['seguridad.cupo.suspender', 'Suspender ocupación de cupo', true],
            ['seguridad.cupo.revocar', 'Revocar ocupación de cupo', true],
            ['seguridad.presidencia.transferir', 'Transferir presidencia (cupo 1)', true],
            ['seguridad.politica.consultar', 'Consultar políticas de acceso', false],
            ['seguridad.politica.editar', 'Editar borrador de política', true],
            ['seguridad.politica.publicar', 'Publicar política de acceso', true],
            ['seguridad.delegacion.consultar', 'Consultar delegaciones', false],
            ['seguridad.delegacion.otorgar', 'Otorgar delegación', true],
            ['seguridad.delegacion.revocar', 'Revocar delegación', true],
            ['seguridad.historial.consultar', 'Consultar historial M11', false],
            ['seguridad.cuenta.alta', 'Provisionar cuenta invitada', true],
            ['seguridad.cuenta.invitar', 'Reemitir invitación de activación', true],
            ['seguridad.cuenta.recuperacion_asistida', 'Recuperación asistida de cuenta', true],
        ] as [$codigo, $nombre, $reservado]) {
            $agregar($codigo, $nombre, $ctxSeg, $reservado, false, ['GLOBAL', 'COMITE']);
        }

        foreach ([
            'socios.ficha.consultar' => 'Consultar ficha de socio',
            'cartola.cartola.consultar' => 'Consultar cartola individual de socio',
            'cartola.movimiento.consultar' => 'Consultar movimiento de cartola',
            'cartola.recepcion.consultar' => 'Consultar recepción de pago en cartola',
            'cartola.colilla.descargar' => 'Descargar colilla de pago desde cartola',
            'incorporaciones.solicitud.consultar' => 'Consultar incorporaciones',
            'incorporaciones.solicitud.revisar' => 'Revisar solicitud de incorporación',
            'incorporaciones.solicitud.resolver' => 'Resolver incorporación',
            'incorporaciones.documento.descargar' => 'Descargar documento de incorporación',
            'socios.entrega_rrhh.consultar' => 'Consultar aviso de alta RR.HH. (campos limitados)',
            'socios.entrega_rrhh.enviar' => 'Enviar o confirmar aviso de alta RR.HH.',
            'socios.comprobante.consultar_propia' => 'Consultar comprobante propio de incorporación',
            'reembolsos.solicitud.consultar' => 'Consultar solicitudes de reembolso',
            'reembolsos.solicitud.revisar' => 'Revisar solicitud de reembolso',
            'reembolsos.solicitud.resolver' => 'Resolver solicitud de reembolso',
            'reembolsos.documento.descargar' => 'Descargar documento de reembolso',
            'beneficios.solicitud.consultar' => 'Consultar solicitudes de beneficio',
            'beneficios.solicitud.consultar_propia' => 'Consultar solicitudes de beneficio propias',
            'beneficios.solicitud.crear' => 'Crear solicitud de beneficio',
            'beneficios.catalogo.consultar' => 'Consultar catálogo de beneficios',
            'beneficios.solicitud.revisar' => 'Revisar solicitud de beneficio',
            'beneficios.solicitud.resolver' => 'Resolver solicitud de beneficio',
            'beneficios.documento.descargar' => 'Descargar documento de beneficio',
            'beneficios.solicitud.votar' => 'Votar beneficio',
            'cargas.vigencia.consultar' => 'Consultar vigencia histórica de carga',
            'cargas.vigencia.resolver' => 'Resolver baja o reactivación de carga',
            'cargas.alta.materializar' => 'Materializar alta posterior de carga familiar',
            'cargas.identidad.rectificar' => 'Rectificar RUN de carga con evidencia',
            'notificaciones.alerta.consultar' => 'Consultar bandeja de antigüedad',
            'notificaciones.aviso.consultar' => 'Consultar avisos del portal',
        ] as $codigo => $nombre) {
            $agregar($codigo, $nombre, $ctxDom, false, true, ['ASIGNADO', 'COMITE']);
        }

        foreach ([
            'aportes.municipal.consultar' => 'Consultar aportes municipales',
            'aportes.padron.consultar' => 'Consultar padrón municipal',
            'aportes.padron.generar' => 'Generar borrador de padrón municipal',
            'aportes.padron.confirmar' => 'Confirmar padrón municipal',
            'aportes.municipal.calcular' => 'Simular cálculo de aporte municipal',
            'aportes.municipal.confirmar' => 'Confirmar aporte municipal',
            'aportes.municipal.registrar_recepcion' => 'Registrar recepción municipal',
        ] as $codigo => $nombre) {
            $agregar($codigo, $nombre, $ctxDom, false, false, ['COMITE']);
        }

        foreach ([
            'finanzas.pago.consultar' => 'Consultar órdenes de pago',
            'finanzas.pago.visar' => 'Visar pago',
            'finanzas.pago.registrar' => 'Registrar pago',
            'bonos.liquidacion.consultar' => 'Consultar liquidaciones de bonos',
            'bonos.liquidacion.preparar' => 'Preparar liquidación de bonos',
            'bonos.liquidacion.importar' => 'Importar nómina Excel de bonos',
            'bonos.liquidacion.calcular' => 'Calcular nómina de bonos',
            'bonos.liquidacion.validar' => 'Validar nómina de bonos',
            'bonos.liquidacion.confirmar' => 'Confirmar liquidación de bonos',
            'bonos.liquidacion.despachar' => 'Despachar liquidación a Finanzas',
            'bonos.liquidacion.exportar' => 'Exportar nómina de bonos',
            'finanzas.movimiento.registrar' => 'Registrar movimiento financiero',
            'finanzas.movimiento.revertir' => 'Revertir movimiento financiero',
        ] as $codigo => $nombre) {
            $agregar($codigo, $nombre, $ctxDom, false, false, ['COMITE']);
        }

        foreach ([
            'auditoria.evento.consultar' => 'Consultar eventos de auditoría',
            'reportes.reporte.exportar' => 'Exportar reporte',
            'configuracion.regla.consultar' => 'Consultar reglas de configuración',
            'configuracion.regla.editar' => 'Editar borrador de configuración',
            'configuracion.regla.simular' => 'Simular configuración',
            'configuracion.regla.publicar' => 'Publicar regla de configuración',
            'configuracion.regla.evidencia_consultar' => 'Consultar evidencia de configuración',
        ] as $codigo => $nombre) {
            $agregar($codigo, $nombre, $ctxDom, false, false, ['GLOBAL', 'COMITE']);
        }

        foreach ([
            'aportes.periodo.consultar' => 'Consultar períodos de aporte',
            'aportes.importacion.cargar' => 'Cargar importación de nómina',
            'aportes.importacion.validar' => 'Validar importación de nómina',
            'aportes.importacion.confirmar' => 'Confirmar importación de nómina',
            'aportes.importacion.descartar' => 'Descartar importación de nómina',
            'aportes.importacion.sustituir' => 'Sustituir importación confirmada',
            'aportes.base.registrar' => 'Registrar base certificada',
            'aportes.base.consultar' => 'Consultar base certificada',
            'aportes.abono.registrar' => 'Registrar abono de aporte',
            'aportes.regularizacion.registrar' => 'Registrar regularización',
            'aportes.conciliacion.previsualizar' => 'Previsualizar conciliación',
            'aportes.conciliacion.confirmar' => 'Confirmar conciliación',
            'aportes.abono.revertir' => 'Revertir abono',
            'aportes.regularizacion.revertir' => 'Revertir regularización',
            'aportes.documento.descargar' => 'Descargar documento de aporte',
            'aportes.historial.consultar' => 'Consultar historial de aportes',
            'aportes.historial.exportar' => 'Exportar historial de aportes',
        ] as $codigo => $nombre) {
            $agregar($codigo, $nombre, $ctxAportes, false, in_array($codigo, [
                'aportes.periodo.consultar',
                'aportes.historial.consultar',
            ], true), ['PERIODO', 'ASIGNADO', 'COMITE']);
        }

        return $filas;
    }
}