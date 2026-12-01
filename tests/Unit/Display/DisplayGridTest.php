<?php

declare(strict_types=1);

namespace App\Tests\Unit\Display;

use App\Display\DisplayPage;
use PHPUnit\Framework\TestCase;

final class DisplayGridTest extends TestCase
{
    private const string STYLESHEET = __DIR__.'/../../../assets/styles/display.css';

    public function testPassageGridHasOneRowPerPassageOfAScreen(): void
    {
        $css = file_get_contents(self::STYLESHEET);
        self::assertIsString($css);

        self::assertSame(1, preg_match('/\.screen__passages\s*\{[^}]*grid-template-rows:\s*repeat\((\d+),/', $css, $matches));

        self::assertSame((string) DisplayPage::PASSAGES_PER_SCREEN, $matches[1] ?? null);
    }
}
