<?php
declare(strict_types=1);
namespace Exqpay\Database;

use PDO;
use RuntimeException;

final class Connection
{
    public static function fromEnvironment(): PDO
    {
        if (getenv('DB_PURPOSE') !== 'exqpay_v2') {\n            throw new RuntimeException('DB_PURPOSE must be set to exqpay_v2; legacy database connections are blocked.');\n        }\n\n        $host = self::required('DB_HOST');
        $database = self::required('DB_NAME');
        $username = self::required('DB_USER');
        $password = (string) (getenv('DB_PASSWORD') ?: '');
        $port = (int) (getenv('DB_PORT') ?: 3306);
        $charset = (string) (getenv('DB_CHARSET') ?: 'utf8mb4');

        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $database)
            || !preg_match('/^[a-zA-Z0-9_]+$/D', $charset)
            || $port < 1 || $port > 65535) {
            throw new RuntimeException('Invalid database configuration.');
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $database, $charset);
        return new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
    }

    private static function required(string $name): string
    {
        $value = getenv($name);
        if (!is_string($value) || trim($value) === '') {
            throw new RuntimeException('Missing required database configuration: ' . $name);
        }
        return trim($value);
    }
}
