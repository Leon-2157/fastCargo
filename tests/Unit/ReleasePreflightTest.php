<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class ReleasePreflightTest extends TestCase
{
    public function test_production_requires_a_private_signing_secret_even_when_laravel_broadcasts_are_disabled(): void
    {
        $root = dirname(__DIR__, 2);
        $path = tempnam(sys_get_temp_dir(), 'fastcargo-preflight-');
        $this->assertIsString($path);
        $env = [
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => 'FastCargo',
            'DB_USERNAME' => 'fixture',
            'DB_PASSWORD' => bin2hex(random_bytes(16)),
            'DB_ROOT_PASSWORD' => bin2hex(random_bytes(16)),
            'SESSION_SECURE_COOKIE' => 'true',
            'QUEUE_CONNECTION' => 'redis',
            'BROADCAST_CONNECTION' => 'null',
            'APP_URL' => 'https://app.example.test',
            'ADMIN_URL' => 'https://admin.example.test',
            'CUSTOMER_URL' => 'https://customer.example.test',
            'OPERATOR_URL' => 'https://operator.example.test',
        ];

        try {
            foreach ([['', false], ['fastcargo-secret', false], [bin2hex(random_bytes(32)), true]] as [$secret, $valid]) {
                $lines = [];
                foreach ($env + ['PUSHER_APP_SECRET' => $secret] as $name => $value) {
                    $lines[] = "$name=$value";
                }
                file_put_contents($path, implode("\n", $lines)."\n");
                $process = new Process([PHP_BINARY, 'scripts/release/release-preflight.php', 'production', $path], $root);
                $process->run();
                if (! $valid) {
                    $this->assertSame(1, $process->getExitCode());
                    $this->assertStringContainsString('PUSHER_APP_SECRET', $process->getErrorOutput());
                } else {
                    $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                }
            }
        } finally {
            unlink($path);
        }
    }
}
