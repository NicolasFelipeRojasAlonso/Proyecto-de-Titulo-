<?php

namespace Tests\Support;

use App\Enums\RolUsuario;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class M08EscenarioSynth
{
    public const ANIO_PRESUPUESTARIO = 2027;

    public const FECHA_CORTE = '2026-12-31';

    public const CANTIDAD_PADRON_DEMO = 54;

    public const EVIDENCIA_PADRON = 100;

    public const EVIDENCIA_FUENTE_DEMOSTRACION = 8100;

    public const DOCUMENTO_TRANSFERENCIA_1 = 8201;

    public const DOCUMENTO_TRANSFERENCIA_2 = 8202;

    public const CUENTA_CAJA_DEMO = 1;

    public static function comprobantesTransferenciaDemo(): void
    {
        ComprobantePrivadoFactory::guardar(self::DOCUMENTO_TRANSFERENCIA_1, [
            'tipo' => 'TRANSFERENCIA_MUNICIPAL_SYNTH',
            'referencia' => 'M08-TRF-1',
        ]);
        ComprobantePrivadoFactory::guardar(self::DOCUMENTO_TRANSFERENCIA_2, [
            'tipo' => 'TRANSFERENCIA_MUNICIPAL_SYNTH',
            'referencia' => 'M08-TRF-2',
        ]);
    }

    public static function evidenciasM08(): void
    {
        M11EscenarioSynth::evidenciaActoPolitica(self::EVIDENCIA_PADRON);
        DB::table('m11_evidencias_acto')->updateOrInsert(
            ['id' => self::EVIDENCIA_FUENTE_DEMOSTRACION],
            [
                'tipo_acto' => 'M08_FUENTE_DEMOSTRACION',
                'estado' => 'AUTORIZADO',
                'usuario_sucesor_id' => null,
                'referencia' => 'Fuente certificada de demostración M08 (sintética)',
                'registrado_at' => now('UTC'),
            ],
        );
    }

    /**
     * Siembra 54 socios activos al corte 2026-12-31 con evidencia M02 completa.
     * Añade casos CP05/CP06 fuera del conteo (excluidos o incluidos según vigencia).
     */
    public static function padronCincuentaCuatroCompleto(): void
    {
        $corte = self::FECHA_CORTE;
        for ($i = 1; $i <= self::CANTIDAD_PADRON_DEMO; $i++) {
            self::crearSocioSynth(
                "m08.socio{$i}@ejemplo.cl",
                sprintf('%02d.%03d.%03d-%d', ($i % 90) + 10, 100 + $i, 200 + $i, $i % 10),
                '2024-06-01',
                null,
                true,
                "Synth M08 {$i}",
            );
        }

    }

    public static function socioIngresoPostCorte(): void
    {
        self::crearSocioSynth(
            'm08.post_corte@ejemplo.cl',
            '19.111.222-3',
            '2027-01-15',
            null,
            true,
            'Ingreso post corte',
        );
    }

    public static function socioRetiradoDespuesCorte(): void
    {
        self::crearSocioSynth(
            'm08.retirado_post@ejemplo.cl',
            '19.222.333-4',
            '2020-01-01',
            '2027-06-01',
            true,
            'Activo al corte',
        );
    }

    public static function socioSinEvidenciaM02(): void
    {
        self::crearSocioSynth(
            'm08.sin_evidencia@ejemplo.cl',
            '19.333.444-5',
            '2024-01-01',
            null,
            false,
            'Sin certificado M02',
        );
    }

    private static function crearSocioSynth(
        string $email,
        string $run,
        string $ingreso,
        ?string $cese,
        bool $certificado,
        string $nombre,
    ): void {
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $nombre,
                'password' => Hash::make('socio123'),
                'rol' => RolUsuario::Socio,
            ],
        );
        $socio = Socio::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'run' => $run,
                'fecha_ingreso' => $ingreso,
                'fecha_cese' => $cese,
                'unidad' => 'Unidad synth M08',
                'prevision' => 'fonasa',
            ],
        );
        DB::table('m02_vigencias_certificadas')->updateOrInsert(
            ['socio_id' => $socio->id],
            [
                'certificado_historico' => $certificado,
                'documento_evidencia_id' => $certificado ? 7000 + $socio->id : null,
                'updated_at' => now('UTC'),
                'created_at' => now('UTC'),
            ],
        );
    }
}