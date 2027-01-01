<?php
declare(strict_types=1);

use Exqpay\Config\Environment;
use Exqpay\Database\Connection;
use Exqpay\Database\MigrationRunner;

require dirname(__DIR__) . '/vendor/autoload.php';\nEnvironment::load(dirname(__DIR__) . '/.env');

try {
    $db = Connection::fromEnvironment();
    $runner = new MigrationRunner($db, dirname(__DIR__) . '/database/migrations');
    $applied = $runner->migrate();
    if ($applied === []) {
        fwrite(STDOUT, "Database schema is up to date.\n");
    } else {
        foreach ($applied as $migration) fwrite(STDOUT, "Applied {$migration}\n");
    }
} catch (Throwable $error) {
    fwrite(STDERR, "Migration failed: {$error->getMessage()}\n");
    exit(1);
}
