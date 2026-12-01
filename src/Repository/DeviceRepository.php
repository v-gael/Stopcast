<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Device;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Device>
 */
class DeviceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Device::class);
    }

    public function findOneByScreenSecretHash(string $screenSecretHash): ?Device
    {
        /** @var Device|null $device */
        $device = $this->createQueryBuilder('d')
            ->addSelect('c', 'q')
            ->leftJoin('d.displayConfigurations', 'c')
            ->leftJoin('c.quay', 'q')
            ->andWhere('d.screenSecretHash = :screenSecretHash')
            ->setParameter('screenSecretHash', $screenSecretHash)
            ->getQuery()
            ->getOneOrNullResult();

        return $device;
    }

    public function countByOwner(User $owner): int
    {
        return $this->count(['owner' => $owner]);
    }

    /**
     * @return Paginator<Device>
     */
    public function findPageByOwner(User $owner, string $search, int $page, int $perPage): Paginator
    {
        $queryBuilder = $this->createQueryBuilder('d')
            ->addSelect('c', 'q')
            ->leftJoin('d.displayConfigurations', 'c')
            ->leftJoin('c.quay', 'q')
            ->andWhere('d.owner = :owner')
            ->setParameter('owner', $owner)
            ->orderBy('d.createdAt', \SortDirection::Descending)
            ->addOrderBy('d.id', \SortDirection::Descending)
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        if ('' !== $search) {
            $queryBuilder
                ->andWhere('LOWER(d.label) LIKE :search')
                ->setParameter('search', '%'.addcslashes(mb_strtolower($search), '%_\\').'%');
        }

        /** @var Paginator<Device> $paginator */
        $paginator = new Paginator($queryBuilder);

        return $paginator;
    }

    /**
     * @return list<Device>
     */
    public function findByOwnerWithConfigurationsAndQuays(User $owner): array
    {
        /** @var list<Device> $devices */
        $devices = $this->createQueryBuilder('d')
            ->addSelect('c', 'q')
            ->leftJoin('d.displayConfigurations', 'c')
            ->leftJoin('c.quay', 'q')
            ->andWhere('d.owner = :owner')
            ->setParameter('owner', $owner)
            ->orderBy('d.createdAt', \SortDirection::Ascending)
            ->addOrderBy('d.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $devices;
    }
}
