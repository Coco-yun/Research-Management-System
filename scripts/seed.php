<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';

use App\Seeders\DemoSeeder;

try {
    if (PHP_SAPI !== 'cli') {
        throw new RuntimeException('CLI only');
    }
    if (!is_file(ROOT . '/.env')) {
        throw new RuntimeException('Copy .env.example to .env and configure DB first');
    }
    DemoSeeder::run();
    echo "Demo data seeded successfully. Login: admin / Research@2026Demo\n";
} catch (Throwable $ex) {
    fwrite(STDERR, 'Seed failed: ' . $ex->getMessage() . PHP_EOL);
    exit(1);
}
