<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DeviceStatus;
use App\Enum\DisplayTheme;
use App\Enum\NothingToShowReason;
use App\Repository\DeviceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DeviceRepository::class)]
#[ORM\Table(name: 'device')]
#[ORM\UniqueConstraint(name: 'uniq_device_screen_secret_hash', columns: ['screen_secret_hash'])]
#[ORM\HasLifecycleCallbacks]
class Device
{
    public const int DEFAULT_SCREEN_DURATION = 5;

    public const int MIN_SCREEN_DURATION = 3;

    public const int MAX_SCREEN_DURATION = 60;

    public const int DEFAULT_REFRESH_INTERVAL = 60;

    public const int MIN_REFRESH_INTERVAL = 30;

    public const int MAX_REFRESH_INTERVAL = 300;

    public const string CONTACT_RECORD_INTERVAL = '5 minutes';

    public const string OFFLINE_AFTER = '15 minutes';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'owner_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $owner;

    #[ORM\Column(type: Types::STRING, length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $label;

    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    private ?string $screenSecretHash = null;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $active = true;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => self::DEFAULT_SCREEN_DURATION])]
    #[Assert\Range(min: self::MIN_SCREEN_DURATION, max: self::MAX_SCREEN_DURATION)]
    private int $screenDuration = self::DEFAULT_SCREEN_DURATION;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => self::DEFAULT_REFRESH_INTERVAL])]
    #[Assert\Range(min: self::MIN_REFRESH_INTERVAL, max: self::MAX_REFRESH_INTERVAL)]
    private int $refreshInterval = self::DEFAULT_REFRESH_INTERVAL;

    #[ORM\Column(type: Types::STRING, length: 16, enumType: DisplayTheme::class, options: ['default' => 'dark'])]
    private DisplayTheme $theme = DisplayTheme::Dark;

    /**
     * @var Collection<int, DisplayConfiguration>
     */
    #[ORM\OneToMany(targetEntity: DisplayConfiguration::class, mappedBy: 'device', orphanRemoval: true)]
    private Collection $displayConfigurations;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastSeenAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $owner, string $label)
    {
        $this->owner = $owner;
        $this->label = $label;
        $this->displayConfigurations = new ArrayCollection();
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(PreUpdateEventArgs $event): void
    {
        if (['lastSeenAt'] === array_keys($event->getEntityChangeSet())) {
            return;
        }

        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public static function hashScreenSecret(#[\SensitiveParameter] string $secret): string
    {
        return hash('sha256', $secret);
    }

    public function pairScreen(#[\SensitiveParameter] string $secret): static
    {
        $this->screenSecretHash = self::hashScreenSecret($secret);
        $this->lastSeenAt = null;

        return $this;
    }

    public function unpairScreen(): static
    {
        $this->screenSecretHash = null;
        $this->lastSeenAt = null;

        return $this;
    }

    public function hasPairedScreen(): bool
    {
        return null !== $this->screenSecretHash;
    }

    public function getScreenSecretHash(): ?string
    {
        return $this->screenSecretHash;
    }

    public function recordContact(\DateTimeImmutable $now): bool
    {
        if ($this->lastSeenAt instanceof \DateTimeImmutable
            && $this->lastSeenAt > $now->modify('-'.self::CONTACT_RECORD_INTERVAL)) {
            return false;
        }

        $this->lastSeenAt = $now;

        return true;
    }

    public function getLastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function status(\DateTimeImmutable $now): DeviceStatus
    {
        return match (true) {
            !$this->active => DeviceStatus::Disabled,
            !$this->hasPairedScreen() => DeviceStatus::Unpaired,
            !$this->lastSeenAt instanceof \DateTimeImmutable => DeviceStatus::NeverSeen,
            $this->lastSeenAt < $now->modify('-'.self::OFFLINE_AFTER) => DeviceStatus::Offline,
            $this->nothingToShowReason() instanceof NothingToShowReason => DeviceStatus::NothingToShow,
            $this->countConfigurationsWithDeprecatedQuay() > 0 => DeviceStatus::QuayGone,
            default => DeviceStatus::Online,
        };
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getScreenDuration(): int
    {
        return $this->screenDuration;
    }

    public function setScreenDuration(int $screenDuration): static
    {
        $this->screenDuration = $screenDuration;

        return $this;
    }

    public function getRefreshInterval(): int
    {
        return $this->refreshInterval;
    }

    public function setRefreshInterval(int $refreshInterval): static
    {
        $this->refreshInterval = $refreshInterval;

        return $this;
    }

    public function getTheme(): DisplayTheme
    {
        return $this->theme;
    }

    public function setTheme(DisplayTheme $theme): static
    {
        $this->theme = $theme;

        return $this;
    }

    /**
     * @return Collection<int, DisplayConfiguration>
     */
    public function getDisplayConfigurations(): Collection
    {
        return $this->displayConfigurations;
    }

    /**
     * @return list<DisplayConfiguration>
     */
    public function getDisplayConfigurationsInRotationOrder(): array
    {
        $configurations = array_values($this->displayConfigurations->toArray());

        usort(
            $configurations,
            static fn (DisplayConfiguration $a, DisplayConfiguration $b): int => $a->getPosition() <=> $b->getPosition(),
        );

        return $configurations;
    }

    /**
     * @return list<DisplayConfiguration>
     */
    public function getActiveDisplayConfigurations(): array
    {
        return array_values(array_filter(
            $this->getDisplayConfigurationsInRotationOrder(),
            static fn (DisplayConfiguration $configuration): bool => $configuration->isActive(),
        ));
    }

    public function nothingToShowReason(): ?NothingToShowReason
    {
        return match (true) {
            $this->displayConfigurations->isEmpty() => NothingToShowReason::NoQuay,
            [] === $this->getActiveDisplayConfigurations() => NothingToShowReason::AllHidden,
            [] === $this->getDisplayedConfigurations() => NothingToShowReason::AllQuaysGone,
            default => null,
        };
    }

    /**
     * @return list<DisplayConfiguration>
     */
    public function getDisplayedConfigurations(): array
    {
        return array_values(array_filter(
            $this->getActiveDisplayConfigurations(),
            static fn (DisplayConfiguration $configuration): bool => $configuration->getQuay()->isActive(),
        ));
    }

    public function countConfigurationsWithDeprecatedQuay(): int
    {
        return $this->displayConfigurations->filter(
            static fn (DisplayConfiguration $configuration): bool => !$configuration->getQuay()->isActive(),
        )->count();
    }

    public function addDisplayConfiguration(DisplayConfiguration $configuration): static
    {
        if (!$this->displayConfigurations->contains($configuration)) {
            $this->displayConfigurations->add($configuration);
            $configuration->setDevice($this);
        }

        return $this;
    }

    public function appendDisplayConfiguration(DisplayConfiguration $configuration): static
    {
        $positions = $this->displayConfigurations->map(static fn (DisplayConfiguration $existing): int => $existing->getPosition())->toArray();
        $configuration->setPosition([] === $positions ? 0 : max($positions) + 1);

        return $this->addDisplayConfiguration($configuration);
    }

    public function moveDisplayConfigurationUp(DisplayConfiguration $configuration): static
    {
        return $this->moveDisplayConfiguration($configuration, -1);
    }

    public function moveDisplayConfigurationDown(DisplayConfiguration $configuration): static
    {
        return $this->moveDisplayConfiguration($configuration, 1);
    }

    /**
     * @param list<DisplayConfiguration> $configurations
     */
    public function reorderDisplayConfigurations(array $configurations): bool
    {
        $current = $this->displayConfigurations->toArray();
        $identity = static fn (DisplayConfiguration $configuration): int => spl_object_id($configuration);

        if (\count($configurations) !== \count($current)
            || [] !== array_diff(array_map($identity, $current), array_map($identity, $configurations))) {
            return false;
        }

        foreach ($configurations as $position => $configuration) {
            $configuration->setPosition($position);
        }

        return true;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function moveDisplayConfiguration(DisplayConfiguration $configuration, int $offset): static
    {
        $rotation = $this->getDisplayConfigurationsInRotationOrder();
        $index = array_search($configuration, $rotation, true);

        if (false === $index || !isset($rotation[$index + $offset])) {
            return $this;
        }

        [$rotation[$index], $rotation[$index + $offset]] = [$rotation[$index + $offset], $rotation[$index]];

        foreach ($rotation as $position => $each) {
            $each->setPosition($position);
        }

        return $this;
    }
}
