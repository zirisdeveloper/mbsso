<?php
declare(strict_types=1);

/**
 * Fonctions utilitaires globales de l'application.
 */

if (!function_exists('e')) {
    /**
     * Échappe une chaîne pour un affichage HTML sécurisé (protection XSS).
     */
    function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('str_starts_with')) {
    /**
     * Polyfill de compatibilité pour str_starts_with (natif en PHP 8.0+).
     */
    function str_starts_with(string $haystack, string $needle): bool
    {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

if (!function_exists('str_ends_with')) {
    /**
     * Polyfill de compatibilité pour str_ends_with (natif en PHP 8.0+).
     */
    function str_ends_with(string $haystack, string $needle): bool
    {
        if ($needle === '') {
            return true;
        }
        $len = strlen($needle);
        return strlen($haystack) >= $len && substr($haystack, -$len) === $needle;
    }
}

if (!function_exists('str_contains')) {
    /**
     * Polyfill de compatibilité pour str_contains (natif en PHP 8.0+).
     */
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}

