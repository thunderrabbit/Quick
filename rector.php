<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Set\ValueObject\LevelSetList;
use Rector\Set\ValueObject\SetList;

// Run with ~/work/rob/standards-mcp/run-rector.sh (dry run, or --apply).
// Same paths as phpcs.xml. Templates are mixed HTML/PHP and out of scope.
return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/classes',
        __DIR__ . '/public',
        __DIR__ . '/bin',
        __DIR__ . '/Tests',
    ])
    ->withSkip([
        __DIR__ . '/vendor',
        __DIR__ . '/Tests/_output',
        __DIR__ . '/Tests/Support/_generated',
    ])
    ->withSets([LevelSetList::UP_TO_PHP_83, SetList::TYPE_DECLARATION]);
