<?php

// Rector : modernise et nettoie le code automatiquement.
//   vendor/bin/rector --dry-run   -> affiche les changements proposes
//   vendor/bin/rector             -> les applique
// (dans Docker : docker compose exec php vendor/bin/rector --dry-run)

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
    ])
    // Syntaxe PHP la plus recente supportee par le projet (lue dans composer.json : PHP 8.5)
    ->withPhpSets()
    // Regles Symfony et Doctrine adaptees aux versions installees
    ->withComposerBased(doctrine: true, symfony: true)
    ->withAttributesSets()
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
    )
    ->withSymfonyContainerXml(__DIR__ . '/var/cache/dev/App_KernelDevDebugContainer.xml');
