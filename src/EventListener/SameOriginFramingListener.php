<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

#[AsEventListener(priority: -16)]
final readonly class SameOriginFramingListener
{
    public const string ATTRIBUTE = '_frameable';

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || true !== $event->getRequest()->attributes->get(self::ATTRIBUTE)) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->set('X-Frame-Options', 'SAMEORIGIN');

        $policy = $headers->get('Content-Security-Policy');

        if (null !== $policy) {
            $headers->set('Content-Security-Policy', preg_replace('/frame-ancestors [^;]*/', "frame-ancestors 'self'", $policy));
        }
    }
}
