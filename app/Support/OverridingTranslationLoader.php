<?php

namespace App\Support;

use Illuminate\Contracts\Translation\Loader;

/**
 * Laravel's translation loader, with the administrator's changes (Translations page) laid over
 * the JSON translations, so server messages use the changed text too.
 */
class OverridingTranslationLoader implements Loader
{
    public function __construct(private Loader $files, private Translations $translations) {}

    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->files->load($locale, $group, $namespace);
        if ($group === '*' && $namespace === '*') {
            return $this->translations->overrides($locale) + $lines;
        }

        return $lines;
    }

    public function addNamespace($namespace, $hint)
    {
        $this->files->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->files->addJsonPath($path);
    }

    public function namespaces()
    {
        return $this->files->namespaces();
    }
}
