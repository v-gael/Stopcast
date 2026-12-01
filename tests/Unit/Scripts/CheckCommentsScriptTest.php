<?php

declare(strict_types=1);

namespace App\Tests\Unit\Scripts;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class CheckCommentsScriptTest extends TestCase
{
    private string $repository;

    protected function setUp(): void
    {
        $this->repository = sys_get_temp_dir().'/check-comments-'.bin2hex(random_bytes(6));
        new Process(['git', 'init', '--quiet', $this->repository])->mustRun();
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->repository);
    }

    public function testAcceptsCodeWithoutComments(): void
    {
        $this->write('src/Clock.php', "<?php\n\nfinal class Clock\n{\n}\n");

        $process = $this->check();

        self::assertSame(0, $process->getExitCode(), $process->getOutput());
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function commentedFiles(): iterable
    {
        yield 'PHP line comment' => ['src/Clock.php', "<?php\n\n// Horloge du serveur.\nfinal class Clock\n{\n}\n", 1];
        yield 'PHP docblock prose' => ['src/Clock.php', "<?php\n\n/**\n * Horloge du serveur,\n * en UTC.\n */\nfinal class Clock\n{\n}\n", 2];
        yield 'PHP tag description' => ['src/Clock.php', "<?php\n\n/**\n * @return int secondes écoulées\n */\nfunction elapsed(): int\n{\n    return 0;\n}\n", 1];
        yield 'Twig' => ['templates/base.html.twig', "{# Mise en page #}\n<html></html>\n", 1];
        yield 'JavaScript' => ['assets/app.js', "/*\n * Point d'entrée.\n */\nconst url = 'https://example.com'; // adresse\n", 4];
        yield 'CSS' => ['assets/app.css', "/* Couleurs */\nbody { color: red; }\n", 1];
        yield 'YAML' => ['config/packages/cache.yaml', "# Cache\nframework:\n    cache:\n        prefix_seed: 'app#1' # graine\n", 2];
        yield 'XML' => ['phpunit.dist.xml', "<phpunit>\n    <!-- Suite\n         unique -->\n</phpunit>\n", 2];
    }

    #[DataProvider('commentedFiles')]
    public function testRejectsACommentAbsentFromTheBaseline(string $path, string $content, int $lines): void
    {
        $this->write($path, $content);

        $process = $this->check();

        self::assertSame(1, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString(\sprintf('%s : %d ligne', $path, $lines), $process->getOutput());
    }

    public function testIgnoresTypeAnnotationsAndToolDirectives(): void
    {
        $this->write('src/Clock.php', "<?php\n\n/**\n * @template T of object\n *\n * @param class-string<T> \$id\n * @param \\Closure(T): list<int> \$map\n * @return array{\n *     id: T,\n * }\n */\nfunction get(string \$id, \\Closure \$map): array\n{\n    return dump(\$id); // @phpstan-ignore disallowed.function (exemple)\n}\n");
        $this->write('assets/controllers/clock_controller.js', "export default class {}\n/* stimulusFetch: 'lazy' */\n");
        $this->write('config/routes.yaml', "# yaml-language-server: \$schema=../vendor/schema.json\n###> symfony/framework-bundle ###\n###< symfony/framework-bundle ###\n");

        $process = $this->check();

        self::assertSame(0, $process->getExitCode(), $process->getOutput());
    }

    public function testIgnoresScriptsInfrastructureAndGeneratedFiles(): void
    {
        $this->write('bin/deploy', "#!/bin/sh\n# Déploie.\n");
        $this->write('compose.yaml', "# Services\nservices: {}\n");
        $this->write('.github/workflows/ci.yml', "# CI\non: push\n");
        $this->write('migrations/Version1.php', "<?php\n\n// this up() migration is auto-generated\n");
        $this->write('config/reference.php', "<?php\n\n// This file is auto-generated.\n");

        $process = $this->check();

        self::assertSame(0, $process->getExitCode(), $process->getOutput());
    }

    public function testAcceptsTheCommentsTheBaselineAllows(): void
    {
        $this->write('templates/icon.html.twig', "{# Licence\n # ISC #}\n<svg></svg>\n");
        $this->write('comments-baseline.json', "{\"templates/icon.html.twig\": 2}\n");

        $process = $this->check();

        self::assertSame(0, $process->getExitCode(), $process->getOutput());
    }

    public function testAsksToLowerTheBaselineOnceCommentsAreGone(): void
    {
        $this->write('templates/icon.html.twig', "<svg></svg>\n");
        $this->write('comments-baseline.json', "{\"templates/icon.html.twig\": 2}\n");

        $process = $this->check();

        self::assertSame(1, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString('bin/check-comments --update', $process->getOutput());
    }

    public function testUpdateLowersTheBaseline(): void
    {
        $this->write('templates/icon.html.twig', "{# ISC #}\n<svg></svg>\n");
        $this->write('templates/logo.html.twig', "<svg></svg>\n");
        $this->write('comments-baseline.json', "{\"templates/icon.html.twig\": 2, \"templates/logo.html.twig\": 1}\n");

        $process = $this->check('--update');

        self::assertSame(0, $process->getExitCode(), $process->getOutput());
        self::assertSame(['templates/icon.html.twig' => 1], $this->baseline());
        self::assertSame(0, $this->check()->getExitCode());
    }

    public function testUpdateNeverRaisesTheBaseline(): void
    {
        $this->write('templates/icon.html.twig', "{# Licence\n # ISC #}\n<svg></svg>\n");
        $this->write('comments-baseline.json', "{\"templates/icon.html.twig\": 1}\n");

        $process = $this->check('--update');

        self::assertSame(1, $process->getExitCode(), $process->getOutput());
        self::assertSame(['templates/icon.html.twig' => 1], $this->baseline());
    }

    public function testUpdateCreatesAMissingBaseline(): void
    {
        $this->write('templates/icon.html.twig', "{# ISC #}\n<svg></svg>\n");

        $process = $this->check('--update');

        self::assertSame(0, $process->getExitCode(), $process->getOutput());
        self::assertSame(['templates/icon.html.twig' => 1], $this->baseline());
    }

    private function write(string $path, string $content): void
    {
        new Filesystem()->dumpFile($this->repository.'/'.$path, $content);
    }

    /**
     * @return array<mixed>
     */
    private function baseline(): array
    {
        $baseline = json_decode((string) file_get_contents($this->repository.'/comments-baseline.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($baseline);

        return $baseline;
    }

    private function check(string ...$options): Process
    {
        $process = new Process([\dirname(__DIR__, 3).'/bin/check-comments', $this->repository, ...$options]);
        $process->run();

        return $process;
    }
}
