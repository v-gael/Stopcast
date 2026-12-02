<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Security\DeviceUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

#[AsEventListener(dispatcher: 'security.event_dispatcher.display')]
final readonly class ScreenContactListener
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof DeviceUser) {
            return;
        }

        if ($user->device->recordContact($this->clock->now())) {
            $this->entityManager->flush();
        }
    }
}
