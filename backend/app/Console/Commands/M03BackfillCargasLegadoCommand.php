<?php

namespace App\Console\Commands;

use App\Services\M03\M03BackfillCargasLegadoService;
use App\Services\M03\M03InventarioLegadoCargasService;
use Illuminate\Console\Command;

class M03BackfillCargasLegadoCommand extends Command
{
    protected $signature = 'm03:backfill-cargas-legado {--pasada=1 : Número de pasada (1 o 2 para idempotencia)} {--inventario : Solo inventario de solo lectura}';

    protected $description = 'Backfill aditivo M03 VIG-10 sobre cargas legadas (sintético local).';

    public function handle(
        M03BackfillCargasLegadoService $backfill,
        M03InventarioLegadoCargasService $inventario,
    ): int {
        if ($this->option('inventario')) {
            $this->line(json_encode($inventario->inventariar(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $pasada = max(1, (int) $this->option('pasada'));
        $res = $backfill->ejecutar($pasada);
        $this->line('M03_BACKFILL_LEGADO_OK pasada='.$pasada.' motor='.$res['motor']);
        $this->line(json_encode($res['conteos'], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}