<?php
declare(strict_types=1);

namespace Exqpay\Tests\Integration\Database;

use Exqpay\Database\Connection;
use Exqpay\Database\MigrationRunner;
use PDO;
use PHPUnit\Framework\TestCase;

final class MySqlMigrationIntegrationTest extends TestCase
{
    private static ?PDO $db = null;

    public static function setUpBeforeClass(): void
    {
        if (getenv('EXQPAY_MYSQL_INTEGRATION') !== '1') {
            self::markTestSkipped('MySQL integration tests are enabled in the CI MySQL service.');
        }
        if (getenv('DB_NAME') !== 'exqpay_v2_test') {
            self::fail('Integration tests are restricted to the disposable exqpay_v2_test database.');
        }
        self::$db = Connection::fromEnvironment();
    }

    public function testMigrationsApplyInOrderAndAreRecordedWithChecksums(): void
    {
        $runner = new MigrationRunner(self::$db, dirname(__DIR__, 3) . '/database/migrations');
        $firstRun = $runner->migrate();

        self::assertSame([
            '0001_identity_security_foundation.sql',
            '0002_authentication_challenges.sql',
            '0003_customer_oauth_identity.sql',
        ], $firstRun);

        $rows = self::$db->query('SELECT migration, checksum FROM schema_migrations ORDER BY migration')->fetchAll(PDO::FETCH_ASSOC);
        self::assertCount(3, $rows);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $rows[0]['checksum']);
        self::assertSame([], $runner->migrate());

        foreach (['customers', 'admins', 'customer_sessions', 'admin_sessions', 'mfa_methods', 'mfa_recovery_codes', 'auth_challenges', 'security_events', 'customer_oauth_identities', 'customer_oauth_states'] as $table) {
            $statement = self::$db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=:table');
            $statement->execute(['table' => $table]);
            self::assertSame(1, (int) $statement->fetchColumn(), "Expected table {$table} to exist.");
        }
    }

    public function testMigrationRunnerRejectsModifiedAppliedMigration(): void
    {
        $directory = sys_get_temp_dir() . '/exqpay-migrations-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700, true);
        try {
            file_put_contents($directory . '/0001_test.sql', 'CREATE TABLE migration_checksum_probe (id INT PRIMARY KEY);');
            $runner = new MigrationRunner(self::$db, $directory);
            self::assertSame(['0001_test.sql'], $runner->migrate());
            file_put_contents($directory . '/0001_test.sql', 'CREATE TABLE migration_checksum_probe (id BIGINT PRIMARY KEY);');
            $this->expectException(\RuntimeException::class);
            $runner->migrate();
        } finally {
            self::$db->exec('DROP TABLE IF EXISTS migration_checksum_probe');
            @rmdir($directory);
        }
    }
}
