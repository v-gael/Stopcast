<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TripRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TripRepository::class)]
#[ORM\Table(name: 'trip')]
#[ORM\UniqueConstraint(name: 'uniq_trip_gtfs_trip_id', columns: ['gtfs_trip_id'])]
class Trip
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 128)]
    private string $gtfsTripId;

    #[ORM\ManyToOne(targetEntity: Route::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Route $route;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $headsign;

    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    private ?string $terminusStopId;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $terminusStopSequence;

    public function __construct(string $gtfsTripId, Route $route, ?string $headsign, ?string $terminusStopId = null, ?int $terminusStopSequence = null)
    {
        $this->gtfsTripId = $gtfsTripId;
        $this->route = $route;
        $this->headsign = $headsign;
        $this->terminusStopId = $terminusStopId;
        $this->terminusStopSequence = $terminusStopSequence;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGtfsTripId(): string
    {
        return $this->gtfsTripId;
    }

    public function getRoute(): Route
    {
        return $this->route;
    }

    public function getHeadsign(): ?string
    {
        return $this->headsign;
    }

    public function getTerminusStopId(): ?string
    {
        return $this->terminusStopId;
    }

    public function getTerminusStopSequence(): ?int
    {
        return $this->terminusStopSequence;
    }
}
