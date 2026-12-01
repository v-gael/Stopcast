<?php

declare(strict_types=1);

namespace App\Entity;

use App\Account\EmailNormalizer;
use App\Repository\AccessRequestRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AccessRequestRepository::class)]
#[ORM\Table(name: 'access_request')]
#[ORM\UniqueConstraint(name: 'uniq_access_request_email', columns: ['email'])]
class AccessRequest
{
    public const int MESSAGE_MAX_LENGTH = 300;

    public const int RETENTION_IN_DAYS = 30;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 180)]
    private string $email;

    #[ORM\Column(type: Types::STRING, length: self::MESSAGE_MAX_LENGTH, nullable: true)]
    private ?string $message;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $requestedAt;

    public function __construct(string $email, ?string $message, \DateTimeImmutable $requestedAt)
    {
        $this->email = EmailNormalizer::normalize($email);
        $this->message = $this->normalizeMessage($message);
        $this->requestedAt = $requestedAt;
    }

    public function renew(?string $message, \DateTimeImmutable $requestedAt): void
    {
        $this->message = $this->normalizeMessage($message);
        $this->requestedAt = $requestedAt;
    }

    private function normalizeMessage(?string $message): ?string
    {
        $message = trim($message ?? '');

        return '' === $message ? null : $message;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function getRequestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }
}
