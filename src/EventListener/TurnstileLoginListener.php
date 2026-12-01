<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Security\TurnstileVerifier;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

#[AsEventListener(event: CheckPassportEvent::class, priority: 1500, dispatcher: 'security.event_dispatcher.main')]
final readonly class TurnstileLoginListener
{
    public function __construct(
        private RequestStack $requestStack,
        private TurnstileVerifier $turnstileVerifier,
    ) {
    }

    public function __invoke(): void
    {
        $request = $this->requestStack->getMainRequest();
        if ('app_login' !== $request?->attributes->get('_route')) {
            return;
        }

        if (!$this->turnstileVerifier->verify($request, TurnstileVerifier::ACTION_LOGIN)) {
            throw new CustomUserMessageAuthenticationException(TurnstileVerifier::FAILURE_MESSAGE);
        }
    }
}
