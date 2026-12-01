<?php

declare(strict_types=1);

use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\StoreFactory;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

require dirname(__DIR__, 3).'/vendor/autoload.php';

/** @var array{string, string, string, string} $arguments */
$arguments = $_SERVER['argv'];
[, $key, $limit, $startAt] = $arguments;
$dsn = (string) getenv('REDIS_URL');

$factory = new RateLimiterFactory(
    ['id' => 'redis_burst', 'policy' => 'sliding_window', 'limit' => (int) $limit, 'interval' => '1 minute'],
    new CacheStorage(new RedisAdapter(RedisAdapter::createConnection($dsn), 'rate_limiter_burst')),
    new LockFactory(StoreFactory::createStore($dsn)),
);

time_sleep_until((float) $startAt);

echo $factory->create($key)->consume()->isAccepted() ? '1' : '0';
