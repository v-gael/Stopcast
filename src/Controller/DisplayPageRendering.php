<?php

declare(strict_types=1);

namespace App\Controller;

use App\Display\DisplayPageState;
use App\Entity\Device;
use Symfony\Component\HttpFoundation\Response;

/**
 * @phpstan-require-extends \Symfony\Bundle\FrameworkBundle\Controller\AbstractController
 */
trait DisplayPageRendering
{
    private function renderDisplayPage(Device $device, DisplayPageState $state, bool $fragment, string $refreshUrl): Response
    {
        if ($fragment && $state->feedUnavailable) {
            return new Response(null, Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return $this->render($fragment ? 'display/_screens.html.twig' : 'display/page.html.twig', [
            'device' => $device,
            'refresh_url' => $refreshUrl,
            ...$state->templateVariables(),
        ]);
    }
}
