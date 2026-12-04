<?php

namespace App\Services\M06;

use App\Models\M06Liquidacion;
use App\Models\M06LiquidacionPartida;
use App\Models\M06LiquidacionRevision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M06ExportacionNominaService
{
    public function __construct(
        private readonly M06BonosAccesoM11 $acceso,
    ) {}

    /**
     * @return array{rotulo: string, nombre_archivo: string, binario: string}
     */
    public function exportar(User $actor, int $liquidacionId, int $revisionId): array
    {
        $this->acceso->puedeExportar($actor);
        $movsAntes = DB::table('movimientos_financieros')->count();

        $liquidacion = M06Liquidacion::query()->find($liquidacionId);
        if ($liquidacion === null) {
            throw new HttpException(404);
        }

        $revision = M06LiquidacionRevision::query()
            ->where('liquidacion_id', $liquidacionId)
            ->where('id', $revisionId)
            ->first();
        if ($revision === null) {
            throw new HttpException(404);
        }

        $rotulo = $this->resolverRotulo($liquidacion, $revision);
        $partidas = M06LiquidacionPartida::query()
            ->with(['socio.user'])
            ->where('revision_id', $revisionId)
            ->orderBy('socio_id')
            ->get();

        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Nomina');
        $hoja->setCellValue('A1', 'Rotulo');
        $hoja->setCellValue('B1', $rotulo);
        $hoja->setCellValue('A2', 'Beneficio');
        $hoja->setCellValue('B2', $liquidacion->beneficio_codigo);
        $hoja->setCellValue('A3', 'Periodo');
        $hoja->setCellValue('B3', $liquidacion->periodo_clave);
        $hoja->setCellValue('A4', 'Revision');
        $hoja->setCellValue('B4', (int) $revision->numero.' / '.$revision->estado);

        $cols = ['A' => 'RUN', 'B' => 'Nombre', 'C' => 'Decision', 'D' => 'Importe CLP', 'E' => 'Motivo'];
        foreach ($cols as $col => $h) {
            $hoja->setCellValue($col.'6', $h);
        }
        $row = 7;
        foreach ($partidas as $p) {
            $hoja->setCellValue('A'.$row, $p->socio?->run ?? '');
            $hoja->setCellValue('B'.$row, $p->socio?->user?->name ?? '');
            $hoja->setCellValue('C'.$row, $p->decision);
            $hoja->setCellValue('D'.$row, (int) $p->importe_clp);
            $hoja->setCellValue('E'.$row, (string) ($p->motivo ?? ''));
            $row++;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'm06-nom');
        if ($tmp === false) {
            throw new \RuntimeException('No fue posible generar el archivo.');
        }
        $ruta = $tmp.'.xlsx';
        rename($tmp, $ruta);
        (new Xlsx($libro))->save($ruta);
        $binario = (string) file_get_contents($ruta);
        @unlink($ruta);

        if (DB::table('movimientos_financieros')->count() !== $movsAntes) {
            throw new \RuntimeException('La exportación no debe alterar caja.');
        }

        $sufijo = $rotulo === 'DEFINITIVA' ? 'definitiva' : 'preliminar';

        return [
            'rotulo' => $rotulo,
            'nombre_archivo' => sprintf(
                'nomina_%s_%s_%s.xlsx',
                strtolower($liquidacion->beneficio_codigo),
                $liquidacion->periodo_clave,
                $sufijo,
            ),
            'binario' => $binario,
        ];
    }

    private function resolverRotulo(M06Liquidacion $liquidacion, M06LiquidacionRevision $revision): string
    {
        if ($liquidacion->estado === 'CONFIRMADA'
            && (int) $liquidacion->revision_confirmada_id === (int) $revision->id
            && $revision->estado === 'CONFIRMADA') {
            return 'DEFINITIVA';
        }
        if (in_array($revision->estado, ['CALCULADA', 'VALIDADA'], true)) {
            return 'PRELIMINAR';
        }

        throw new HttpException(422, 'La revisión no admite exportación de nómina.');
    }
}