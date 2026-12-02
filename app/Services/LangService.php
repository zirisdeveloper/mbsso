<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Service de gestion multilingue (i18n). Français par défaut, extensible par ajout de fichiers dans app/Lang/.
 */
class LangService
{
    private array $translations = [];
    private string $locale;

    public function __construct(ConfigService $config, ?string $langDirectory = null)
    {
        $this->locale = preg_replace('/[^a-zA-Z_-]/', '', $config->getDefaultLocale()) ?: 'fr';
        $dir = $langDirectory ?? dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Lang';

        $fallbackFile = $dir . DIRECTORY_SEPARATOR . 'fr.php';
        if (is_file($fallbackFile)) {
            $loaded = include $fallbackFile;
            if (is_array($loaded)) {
                $this->translations = $loaded;
            }
        }

        if ($this->locale !== 'fr') {
            $localeFile = $dir . DIRECTORY_SEPARATOR . $this->locale . '.php';
            if (is_file($localeFile)) {
                $loadedLocale = include $localeFile;
                if (is_array($loadedLocale)) {
                    $this->translations = array_merge($this->translations, $loadedLocale);
                }
            }
        }
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function get(string $key, array $params = []): string
    {
        $text = $this->translations[$key] ?? $key;
        foreach ($params as $paramKey => $paramVal) {
            $text = str_replace(':' . $paramKey, (string) $paramVal, $text);
        }
        return $text;
    }
}

