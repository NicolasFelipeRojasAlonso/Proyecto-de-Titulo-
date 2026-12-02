<?php

namespace App\Services\M09;

use App\Exceptions\M11ConflictoException;
use App\Models\BeneficioSolicitud;
use App\Models\M09EntregaDestinatarioPrivado;
use App\Models\M09OrdenPago;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Pago a tercero (BEN-07): autorización vinculada a entrega privada y revisión M05.
 */
final class M09PagoTerceroAutorizacionService
{
    public const CODIGO_DESTINATARIO_PENDIENTE = 'DESTINATARIO_PENDIENTE';

    public const CODIGO_DESTINATARIO_NO_VINCULADO = 'DESTINATARIO_NO_VINCULADO';

    public const CODIGO_AUTORIZACION_OBSOLETA = 'AUTORIZACION_OBSOLETA';

    /**
     * @param  array{nombre?: string, run?: string, relacion?: string}  $privado
     */
    public function hashDestinatario(array $privado): string
    {
        $run = preg_replace('/\D/', '', (string) ($privado['run'] ?? '')) ?? '';
        $nombre = mb_strtolower(trim((string) ($privado['nombre'] ?? '')));
        $relacion = mb_strtolower(trim((string) ($privado['relacion'] ?? '')));

        return hash('sha256', 'M09|PAGO_TERCERO|'.$run.'|'.$nombre.'|'.$relacion);
    }

    public function requierePagoTercero(M09OrdenPago $orden): bool
    {
        if ($orden->pago_a_tercero) {
            return true;
        }
        $solicitudId = (int) ($orden->beneficio_solicitud_id ?? 0);
        if ($solicitudId < 1) {
            return false;
        }
        $codigo = BeneficioSolicitud::query()->whereKey($solicitudId)->value('beneficio_codigo');

        return $codigo === 'FALLECIMIENTO_AFILIADO';
    }

    /**
     * @return array{nombre: string, run: string, relacion: string}
     */
    public function leerPrivadoEntrega(int $entregaId): ?array
    {
        $fila = M09EntregaDestinatarioPrivado::query()->where('entrega_id', $entregaId)->first();
        if ($fila === null) {
            return null;
        }
        /** @var array{nombre?: string, run?: string, relacion?: string} $datos */
        $datos = decrypt($fila->datos_cifrados);
        if (($datos['nombre'] ?? '') === '' || ($datos['run'] ?? '') === '') {
            return null;
        }

        return [
            'nombre' => (string) $datos['nombre'],
            'run' => (string) $datos['run'],
            'relacion' => (string) ($datos['relacion'] ?? 'heredero'),
        ];
    }

    /**
     * Valida vigencia; en órdenes legadas sin hash, vincula si la autorización actual es coherente.
     */
    public function asegurarAutorizacionVigente(M09OrdenPago $orden, bool $permitirVincularLegado = true): void
    {
        if (! $this->requierePagoTercero($orden)) {
            return;
        }

        $solicitudId = (int) $orden->beneficio_solicitud_id;
        if ($solicitudId < 1) {
            throw new M11ConflictoException(self::CODIGO_DESTINATARIO_NO_VINCULADO, 'Orden de pago a tercero sin solicitud de origen.');
        }

        /** @var BeneficioSolicitud|null $solicitud */
        $solicitud = BeneficioSolicitud::query()->find($solicitudId);
        if ($solicitud === null || $solicitud->estado !== 'APROBADA') {
            throw new M11ConflictoException(self::CODIGO_AUTORIZACION_OBSOLETA, 'La resolución de origen ya no autoriza el pago.');
        }

        if (! $solicitud->destinatario_pago_verificado) {
            throw new M11ConflictoException(self::CODIGO_DESTINATARIO_PENDIENTE, 'Destinatario de pago no verificado en M05.');
        }

        $privadoSolicitud = $solicitud->destinatario_pago_privado;
        if (! is_array($privadoSolicitud) || $privadoSolicitud === []) {
            throw new M11ConflictoException(self::CODIGO_DESTINATARIO_NO_VINCULADO, 'Falta registro privado del destinatario en M05.');
        }

        $privadoEntrega = $this->leerPrivadoEntrega((int) $orden->entrega_beneficio_id);
        if ($privadoEntrega === null) {
            throw new M11ConflictoException(self::CODIGO_DESTINATARIO_NO_VINCULADO, 'La entrega no está vinculada al destinatario privado verificado.');
        }

        $hashSolicitud = $this->hashDestinatario($privadoSolicitud);
        $hashEntrega = $this->hashDestinatario($privadoEntrega);
        if ($hashSolicitud !== $hashEntrega) {
            throw new M11ConflictoException(self::CODIGO_DESTINATARIO_NO_VINCULADO, 'El destinatario de la entrega no coincide con la autorización M05.');
        }

        $revisionOrigen = (int) $solicitud->revision_expediente;
        if ($orden->revision_origen_expediente !== null && (int) $orden->revision_origen_expediente !== $revisionOrigen) {
            throw new M11ConflictoException(self::CODIGO_AUTORIZACION_OBSOLETA, 'La revisión de expediente de origen ya no autoriza esta orden.');
        }

        if ($orden->autorizacion_destinatario_hash !== null
            && $orden->autorizacion_destinatario_hash !== $hashSolicitud) {
            throw new M11ConflictoException(self::CODIGO_AUTORIZACION_OBSOLETA, 'La autorización de pago quedó obsoleta; se requiere nueva vinculación o visación.');
        }

        if ($orden->autorizacion_destinatario_hash === null) {
            if (! $permitirVincularLegado) {
                throw new M11ConflictoException(self::CODIGO_DESTINATARIO_NO_VINCULADO, 'La orden no tiene vinculación de destinatario para acreditar.');
            }
            $orden->pago_a_tercero = true;
            $orden->revision_origen_expediente = $revisionOrigen;
            $orden->autorizacion_destinatario_hash = $hashSolicitud;
            $orden->save();
        }
    }

    /**
     * Al crear la orden desde una entrega M05 con pago a tercero.
     */
    public function vincularAlCrearOrden(M09OrdenPago $orden, BeneficioSolicitud $solicitud, int $entregaId): void
    {
        if ($solicitud->beneficio_codigo !== 'FALLECIMIENTO_AFILIADO') {
            return;
        }

        if (! $solicitud->destinatario_pago_verificado) {
            throw new HttpException(422, 'BLOQUEO_M09: destinatario de pago no verificado.');
        }

        $privadoEntrega = $this->leerPrivadoEntrega($entregaId);
        if ($privadoEntrega === null) {
            throw new M11ConflictoException(self::CODIGO_DESTINATARIO_NO_VINCULADO, 'Entrega sin destinatario privado verificado.');
        }

        $privadoSolicitud = $solicitud->destinatario_pago_privado;
        if (! is_array($privadoSolicitud)) {
            throw new M11ConflictoException(self::CODIGO_DESTINATARIO_NO_VINCULADO, 'Solicitud sin destinatario privado.');
        }

        $hash = $this->hashDestinatario($privadoSolicitud);
        if ($hash !== $this->hashDestinatario($privadoEntrega)) {
            throw new M11ConflictoException(self::CODIGO_DESTINATARIO_NO_VINCULADO, 'Destinatario de entrega no coincide con M05.');
        }

        $orden->pago_a_tercero = true;
        $orden->revision_origen_expediente = (int) $solicitud->revision_expediente;
        $orden->autorizacion_destinatario_hash = $hash;
    }

    /**
     * @return array{hash: string, revision_origen_expediente: int, huella_run: string, relacion: string}
     */
    public function proyeccionSinteticaVerificable(M09OrdenPago $orden): array
    {
        if (! config('bienestar.m09.pago_tercero_sintetico', false)) {
            throw new HttpException(404);
        }
        $this->asegurarAutorizacionVigente($orden, false);
        $privado = $this->leerPrivadoEntrega((int) $orden->entrega_beneficio_id);
        if ($privado === null) {
            throw new HttpException(404);
        }
        $digits = preg_replace('/\D/', '', $privado['run']) ?? '';
        $huellaRun = strlen($digits) >= 4 ? substr($digits, -4) : $digits;

        return [
            'hash' => (string) $orden->autorizacion_destinatario_hash,
            'revision_origen_expediente' => (int) $orden->revision_origen_expediente,
            'huella_run' => $huellaRun,
            'relacion' => $privado['relacion'],
        ];
    }

    public function invalidarVisacionPorCambioDestinatario(M09OrdenPago $orden, string $nuevoHash): void
    {
        if (! $orden->pago_a_tercero && ! $this->requierePagoTercero($orden)) {
            return;
        }
        if ($orden->estado === 'PAGADO_ACREDITADO') {
            throw new HttpException(422, 'No se puede cambiar el destinatario tras acreditar el pago.');
        }
        $orden->autorizacion_destinatario_hash = $nuevoHash;
        $orden->pago_a_tercero = true;
        $orden->revision = (int) $orden->revision + 1;
        if ($orden->estado === 'LISTA_PAGO') {
            $orden->estado = 'PENDIENTE_VISACION';
            $orden->visado_por = null;
            $orden->visado_at = null;
        }
        $orden->save();
    }
}