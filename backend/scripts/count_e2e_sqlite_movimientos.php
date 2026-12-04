<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$metaPath = $root.'/database/.e2e_m08_aporte_municipal_meta.json';
$meta = json_decode((string) file_get_contents($metaPath), true, 512, JSON_THROW_ON_ERROR);
$sqlite = $meta['sqlite'] ?? $root.'/database/database.sqlite';

require $root.'/vendor/autoload.php';
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$sqlite);
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $sqlite);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

echo (string) Illuminate\Support\Facades\DB::table('movimientos_financieros')->count();