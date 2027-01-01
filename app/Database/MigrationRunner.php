<?php
declare(strict_types=1);

namespace Exqpay\Database;

use PDO;
use RuntimeException;
use Throwable;

final class MigrationRunner
{
    private const LOCK_NAME = 'exqpay_v2_schema_migrations';

    public function __construct(private PDO $db, private string $directory) {}

    /** @return list<string> Newly applied migration filenames. */
    public function migrate(): array
    {
        if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new RuntimeException('The migration runner requires MySQL.');
        }
        $lock = $this->db->prepare('SELECT GET_LOCK(:name, 30)');
        $lock->execute(['name' => self::LOCK_NAME]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Could not acquire the schema migration lock.');
        }

        try {
            $this->ensureTrackingTable();
            $applied = $this->appliedMigrations();
            $files = glob(rtrim($this->directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '[0-9][0-9][0-9][0-9]_*.sql') ?: [];
            sort($files, SORT_STRING);
            $new = [];

            foreach ($files as $file) {
                $name = basename($file);
                $sql = file_get_contents($file);
                if (!is_string($sql) || trim($sql) === '') {
                    throw new RuntimeException("Migration {$name} is empty or unreadable.");
                }
                $checksum = hash('sha256', $sql);
                if (isset($applied[$name])) {
                    if (!hash_equals($applied[$name], $checksum)) {
                        throw new RuntimeException("Applied migration {$name} has changed; create a new migration instead.");
                    }
                    continue;
                }

                foreach ($this->splitStatements($sql) as $statement) {
                    $this->db->exec($statement);
                }
                $record = $this->db->prepare(
                    'INSERT INTO schema_migrations (migration, checksum, applied_at) VALUES (:migration, :checksum, UTC_TIMESTAMP(6))'
                );
                $record->execute(['migration' => $name, 'checksum' => $checksum]);
                $new[] = $name;
            }
            return $new;
        } finally {
            $release = $this->db->prepare('SELECT RELEASE_LOCK(:name)');
            $release->execute(['name' => self::LOCK_NAME]);
        }
    }

    private function ensureTrackingTable(): void
    {
        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(190) NOT NULL UNIQUE,
                checksum CHAR(64) NOT NULL,
                applied_at DATETIME(6) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }

    /** @return array<string,string> */
    private function appliedMigrations(): array
    {
        $rows = $this->db->query('SELECT migration, checksum FROM schema_migrations')->fetchAll(PDO::FETCH_ASSOC);
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['migration']] = (string) $row['checksum'];
        }
        return $result;
    }

    /** Split ordinary MySQL migration statements without splitting quoted semicolons. */
    private function splitStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $quote = null;
        $lineComment = false;
        $blockComment = false;
        $length = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($lineComment) {
                if ($char === "\n") { $lineComment = false; $buffer .= "\n"; }
                continue;
            }
            if ($blockComment) {
                if ($char === '*' && $next === '/') { $blockComment = false; $i++; }
                continue;
            }
            if ($quote !== null) {
                $buffer .= $char;
                if ($char === '\\' && $quote !== '`' && $i + 1 < $length) {
                    $buffer .= $sql[++$i];
                    continue;
                }
                if ($char === $quote) {
                    if ($next === $quote) { $buffer .= $sql[++$i]; continue; }
                    $quote = null;
                }
                continue;
            }
            if ($char === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2]))) {
                $lineComment = true; $i++; continue;
            }
            if ($char === '#') { $lineComment = true; continue; }
            if ($char === '/' && $next === '*') { $blockComment = true; $i++; continue; }
            if ($char === "'" || $char === '"' || $char === '`') { $quote = $char; $buffer .= $char; continue; }
            if ($char === ';') {
                if (trim($buffer) !== '') $statements[] = trim($buffer);
                $buffer = '';
                continue;
            }
            $buffer .= $char;
        }
        if ($quote !== null || $blockComment) throw new RuntimeException('Migration contains an unterminated quoted value or comment.');
        if (trim($buffer) !== '') $statements[] = trim($buffer);
        return $statements;
    }
}
