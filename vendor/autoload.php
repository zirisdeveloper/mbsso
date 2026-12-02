<?php
declare(strict_types=1);

/**
 * Autoloader PSR-4 autonome pour MBSSO.
 * Permet d'exécuter l'application sans dépendre d'une exécution préalable de Composer,
 * tout en restant compatible avec la structure PSR-4 déclarée dans composer.json.
 */

require_once dirname(__DIR__) . '/app/Core/Helpers.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    $baseDir = dirname(__DIR__) . '/app/';

    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $file = $baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relativeClass) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

