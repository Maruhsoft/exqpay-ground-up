<?php
declare(strict_types=1);

namespace Exqpay\Tests\Unit\Config;

use Exqpay\Config\Environment;
use PHPUnit\Framework\TestCase;

final class EnvironmentTest extends TestCase
{
    public function testLoadsCentralEnvValuesWithoutOverridingProcessEnvironment(): void
    {
        $path = sys_get_temp_dir() . '/exqpay-env-' . bin2hex(random_bytes(6));
        $processName = 'EXQPAY_ENV_TEST_PROCESS_' . strtoupper(bin2hex(random_bytes(3)));
        $fileName = 'EXQPAY_ENV_TEST_FILE_' . strtoupper(bin2hex(random_bytes(3)));
        putenv($processName . '=from-process');
        file_put_contents($path, "# central config\n{$processName}=from-file\n{$fileName}=\"value with spaces\"\n");

        try {
            Environment::load($path);
            self::assertSame('from-process', getenv($processName));
            self::assertSame('value with spaces', getenv($fileName));
        } finally {
            @unlink($path);
            putenv($processName);
            putenv($fileName);
        }
    }
}
