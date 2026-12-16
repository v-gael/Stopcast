<?php

declare(strict_types=1);

namespace App\Tests\Unit\Scripts;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class CheckSymfonyVersionScriptTest extends TestCase
{
    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir().'/check-symfony-version-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->project);
    }

    public function testNamesTheComponentsOfAnotherMinorVersion(): void
    {
        $this->require('8.1.*');
        $this->lock(
            ['symfony/framework-bundle' => 'v8.1.12', 'symfony/string' => 'v8.2.0', 'twig/twig' => 'v3.31.1'],
            ['symfony/css-selector' => 'v8.2.1'],
        );

        $process = $this->check();

        self::assertSame(1, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString('symfony/string v8.2.0', $process->getOutput());
        self::assertStringContainsString('symfony/css-selector v8.2.1', $process->getOutput());
        self::assertStringNotContainsString('symfony/framework-bundle', $process->getOutput());
        self::assertStringNotContainsString('twig/twig', $process->getOutput());
    }

    public function testIgnoresPackagesWithTheirOwnReleaseCycle(): void
    {
        $this->require('8.1.*');
        $this->lock(
            [
                'symfony/flex' => 'v2.12.0',
                'symfony/framework-bundle' => 'v8.1.12',
                'symfony/monolog-bundle' => 'v4.1.0',
                'symfony/polyfill-mbstring' => 'v1.43.3',
                'symfony/service-contracts' => 'v3.8.1',
                'symfony/stimulus-bundle' => 'v3.8.0',
                'symfony/ux-turbo' => 'v3.8.0',
            ],
            ['symfony/maker-bundle' => '1.68.0', 'symfony/panther' => 'v2.4.0'],
        );

        $process = $this->check();

        self::assertSame(0, $process->getExitCode(), $process->getOutput());
    }

    public function testExpectsTheVersionRequiredByComposerJson(): void
    {
        $this->require('8.2.*');
        $this->lock(['symfony/string' => 'v8.2.0', 'symfony/yaml' => 'v8.1.13', 'symfony/clock' => 'v8.20.0']);

        $process = $this->check();

        self::assertSame(1, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString('8.2.*', $process->getOutput());
        self::assertStringContainsString('symfony/yaml v8.1.13', $process->getOutput());
        self::assertStringContainsString('symfony/clock v8.20.0', $process->getOutput());
        self::assertStringNotContainsString('symfony/string', $process->getOutput());
    }

    #[TestWith([''])]
    #[TestWith(['^8.1'])]
    public function testRefusesARequirementThatIsNotASingleMinorVersion(string $requirement): void
    {
        $this->require($requirement);
        $this->lock(['symfony/string' => 'v8.1.13']);

        $process = $this->check();

        self::assertSame(2, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString('extra.symfony.require', $process->getErrorOutput());
    }

    private function require(string $version): void
    {
        $this->write('composer.json', ['extra' => ['symfony' => ['require' => $version]]]);
    }

    /**
     * @param array<string, string> $packages
     * @param array<string, string> $devPackages
     */
    private function lock(array $packages, array $devPackages = []): void
    {
        $this->write('composer.lock', ['packages' => $this->entries($packages), 'packages-dev' => $this->entries($devPackages)]);
    }

    /**
     * @param array<string, string> $versions
     *
     * @return list<array{name: string, version: string}>
     */
    private function entries(array $versions): array
    {
        $entries = [];
        foreach ($versions as $name => $version) {
            $entries[] = ['name' => $name, 'version' => $version];
        }

        return $entries;
    }

    /**
     * @param array<string, mixed> $content
     */
    private function write(string $file, array $content): void
    {
        new Filesystem()->dumpFile($this->project.'/'.$file, json_encode($content, \JSON_THROW_ON_ERROR));
    }

    private function check(): Process
    {
        $process = new Process([\dirname(__DIR__, 3).'/bin/check-symfony-version', $this->project]);
        $process->run();

        return $process;
    }
}
