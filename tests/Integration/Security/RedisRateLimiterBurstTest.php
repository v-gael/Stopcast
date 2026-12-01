<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class RedisRateLimiterBurstTest extends TestCase
{
    private const int LIMIT = 5;

    private const int PROCESSES = 20;

    public function testAParallelBurstDoesNotExceedTheLimit(): void
    {
        $redisUrl = $_SERVER['REDIS_URL'];
        self::assertIsString($redisUrl);
        $key = bin2hex(random_bytes(8));
        $startAt = (string) (microtime(true) + 2.0);

        $processes = [];
        for ($i = 0; $i < self::PROCESSES; ++$i) {
            $process = new Process(
                [\PHP_BINARY, __DIR__.'/../../Support/bin/consume-redis-rate-limiter.php', $key, (string) self::LIMIT, $startAt],
                env: ['REDIS_URL' => $redisUrl],
            );
            $process->start();
            $processes[] = $process;
        }

        $accepted = 0;
        foreach ($processes as $process) {
            $process->wait();
            self::assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            $accepted += (int) $process->getOutput();
        }

        self::assertSame(self::LIMIT, $accepted);
    }
}
