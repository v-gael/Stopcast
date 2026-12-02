<?php

declare(strict_types=1);

namespace App\Gtfs\Realtime;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class PassageIndexStore
{
    private const string KEY = 'passage_index';

    public function __construct(
        #[Autowire(service: 'realtime.cache')]
        private CacheItemPoolInterface $cache,
    ) {
    }

    public function save(PassageIndex $index): void
    {
        $this->cache->save($this->cache->getItem(self::KEY)->set($index));
    }

    public function load(): ?PassageIndex
    {
        $index = $this->cache->getItem(self::KEY)->get();

        return $index instanceof PassageIndex ? $index : null;
    }
}
