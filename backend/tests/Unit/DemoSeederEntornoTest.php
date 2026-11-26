<?php

namespace Tests\Unit;

use Database\Seeders\DemoBienestarSeeder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DemoSeederEntornoTest extends TestCase
{
    #[Test]
    public function demo_seeder_bloqueado_fuera_de_local_y_testing(): void
    {
        $original = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->expectException(\RuntimeException::class);
            (new DemoBienestarSeeder)->run();
        } finally {
            $this->app['env'] = $original;
        }
    }
}