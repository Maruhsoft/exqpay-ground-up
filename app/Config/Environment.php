<?php
declare(strict_types=1);

namespace Exqpay\Config;

use RuntimeException;

/**
 * Loads the repository-root .env file once, without replacing variables
 * injected by the process manager, container, or hosting environment.
 */
final class Environment
{
    private static bool $loaded = false;

    public static function load(?string $path = null): void
    {
        if (self::$loaded) {
            return;
        }

        $path ??= dirname(__DIR__, 2) . '/.env';
        if (!is_file($path)) {
            self::$loaded = true;
            return;
        }
        if (!is_readable($path)) {
            throw new RuntimeException('The central environment file is not readable.');
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new RuntimeException('The central environment file could not be read.');
        }

        foreach ($lines as $offset => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/D', $line, $matches)) {
                throw new RuntimeException('Invalid .env syntax on line ' . ($offset + 1) . '.');
            }

            $name = $matches[1];
            $value = self::parseValue($matches[2], $offset + 1);
            if (getenv($name) !== false) {
                continue;
            }

            putenv($name . '=' . $value);
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        self::$loaded = true;
    }

    private static function parseValue(string $value, int $line): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        $quote = $value[0];
        if ($quote === '"' || $quote === "'") {
            if (strlen($value) < 2 || substr($value, -1) !== $quote) {
                throw new RuntimeException('Unclosed quoted value in .env on line ' . $line . '.');
            }
            $inner = substr($value, 1, -1);
            return $quote === '"' ? stripcslashes($inner) : str_replace("\\'", "'", $inner);
        }

        $comment = strpos($value, ' #');
        if ($comment !== false) {
            $value = substr($value, 0, $comment);
        }
        return trim($value);
    }
}
