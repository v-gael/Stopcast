<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

$config = new Configuration();

$config
    ->addPathsToScan([__DIR__.'/config', __DIR__.'/public', __DIR__.'/bin/console'], isDev: false)
    ->addPathToExclude(__DIR__.'/config/reference.php');

$config->ignoreErrors([ErrorType::SHADOW_DEPENDENCY]);

$config->ignoreErrorsOnPaths([
    __DIR__.'/config/bundles.php',
    __DIR__.'/src/DataFixtures',
    __DIR__.'/src/Factory',
    __DIR__.'/src/Story',
], [ErrorType::DEV_DEPENDENCY_IN_PROD]);

$config->ignoreErrorsOnPackages([
    'symfony/asset-mapper',
    'symfony/dotenv',
    'symfony/http-client',
    'symfony/lock',
    'symfony/yaml',
], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV]);

$config->ignoreErrorsOnPackages([
    'dragonmantank/cron-expression',
    'symfony/asset',
    'symfony/doctrine-messenger',
    'symfony/flex',
    'symfony/runtime',
    'symfony/translation',
    'symfony/web-link',
], [ErrorType::UNUSED_DEPENDENCY]);

$config->ignoreErrorsOnExtensions([
    'ext-ctype',
    'ext-iconv',
    'ext-redis',
], [ErrorType::UNUSED_DEPENDENCY]);

return $config;
