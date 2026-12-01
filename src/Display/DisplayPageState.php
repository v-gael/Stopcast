<?php

declare(strict_types=1);

namespace App\Display;

final readonly class DisplayPageState
{
    /**
     * @param list<Screen> $screens
     */
    private function __construct(
        public array $screens,
        public ?string $stateMessage,
        public bool $feedUnavailable,
    ) {
    }

    /**
     * @param list<Screen> $screens
     */
    public static function screens(array $screens): self
    {
        return new self($screens, stateMessage: null, feedUnavailable: false);
    }

    public static function disabled(): self
    {
        return new self([], stateMessage: 'Écran désactivé', feedUnavailable: false);
    }

    public static function feedUnavailable(): self
    {
        return new self([], stateMessage: null, feedUnavailable: true);
    }

    /**
     * @return array{screens: list<Screen>, state_message: ?string, offline: bool}
     */
    public function templateVariables(): array
    {
        return [
            'screens' => $this->screens,
            'state_message' => $this->stateMessage,
            'offline' => $this->feedUnavailable,
        ];
    }
}
