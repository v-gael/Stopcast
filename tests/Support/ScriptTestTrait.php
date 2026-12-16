<?php

declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * @phpstan-require-extends TestCase
 */
trait ScriptTestTrait
{
    private string $directory;

    protected function setUp(): void
    {
        $this->createDirectory();
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    private function createDirectory(): void
    {
        $this->directory = sys_get_temp_dir().'/script-test-'.bin2hex(random_bytes(6));
        new Filesystem()->mkdir($this->directory);
    }

    private function createGitRepository(): void
    {
        $this->createDirectory();
        new Process(['git', 'init', '--quiet', $this->directory])->mustRun();
    }

    private function write(string $path, string $content): string
    {
        $file = $this->directory.'/'.$path;
        new Filesystem()->dumpFile($file, $content);

        return $file;
    }

    /**
     * @param list<string>                $arguments
     * @param array<string, string|false> $environment
     */
    private function runScript(string $name, array $arguments, array $environment = []): Process
    {
        $process = new Process([\dirname(__DIR__, 2).'/bin/'.$name, ...$arguments], env: $environment);
        $process->run();

        return $process;
    }
}
