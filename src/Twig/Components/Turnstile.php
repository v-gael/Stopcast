<?php

declare(strict_types=1);

namespace App\Twig\Components;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

#[AsTwigComponent]
final class Turnstile
{
    public string $action;

    public function __construct(
        #[Autowire(env: 'TURNSTILE_SITE_KEY')]
        public readonly string $siteKey,
    ) {
    }
}
