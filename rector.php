<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Set\ValueObject\LevelSetList;
use Rector\Set\ValueObject\SetList;
use Rector\ValueObject\PhpVersion;

// Run with ~/work/rob/standards-mcp/run-rector.sh (dry run, or --apply).
// Same paths as phpcs.xml. Templates are mixed HTML/PHP and out of scope.
return RectorConfig::configure()
    // Without this Rector takes composer.json's >=8.3 and skips newer rules.
    ->withPhpVersion(PhpVersion::PHP_85)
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
        // Run by the server's command-line php (8.2), so left as they are:
        // the story tool and every class it loads.
        __DIR__ . '/bin/get-next-story-word.php',
        __DIR__ . '/classes/Mlaphp/Autoloader.php',
        __DIR__ . '/classes/X0x0x0StoryParser.php',
        __DIR__ . '/classes/X0x0x0StoryStepper.php',
    ])
    ->withSets([LevelSetList::UP_TO_PHP_85, SetList::TYPE_DECLARATION]);
