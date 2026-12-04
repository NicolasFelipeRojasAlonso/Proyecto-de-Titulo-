<?php

namespace App\Console\Commands;

use App\Services\M02\M02BackfillSociosLegadoService;
use App\Services\M02\M02InventarioSociosLegadoService;
use Illuminate\Console\Command;

class M02BackfillSociosLegadoCommand extends Command
{
    protected $signature = 'm02:backfill-socios-legado {--pasada=1} {--lote=M02-LEGADO-DEFAULT} {--inventario}';

    protected $description = 'Backfill repetible de socios históricos M02 SOC-09 (sintético local).';

    public function handle(
        M02BackfillSociosLegadoService $backfill,
        M02InventarioSociosLegadoService $inventario,
    ): int {
        $lote = (string) $this->option('lote');
        if ($this->option('inventario')) {
            $this->line(json_encode($inventario->inventariar($lote), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $pasada = max(1, (int) $this->option('pasada'));
        $res = $backfill->ejecutar($pasada, $lote);
        $this->line('M02_BACKFILL_SOCIOS_OK pasada='.$pasada.' lote='.$lote);
        $this->line(json_encode($res['conteos'], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}