<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Set\ValueObject\SetList;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;
use RectorLaravel\Set\LaravelSetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/database/factories',
        __DIR__.'/database/seeders',
        __DIR__.'/tests',
    ])
    ->withSkip([
        SafeDeclareStrictTypesRector::class,
        __DIR__.'/bootstrap/cache',
        __DIR__.'/storage',
        __DIR__.'/vendor',
    ])
    // The application targets PHP 8.4.
    ->withPhpSets(php84: true)
    // Conservative, behaviour-preserving rule sets only. Laravel 13's
    // attribute migration and global strict-types rules are intentionally
    // excluded because they would change runtime behaviour across the
    // legacy codebase.
    ->withSets([
        SetList::CODE_QUALITY,
        LaravelSetList::LARAVEL_CODE_QUALITY,
    ]);
