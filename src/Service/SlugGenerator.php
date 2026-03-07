<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Generates URL-safe slugs from arbitrary strings.
 *
 * We implement this ourselves rather than pulling in a full transliteration
 * library, keeping dependencies lean for a portfolio project of this scope.
 */
class SlugGenerator
{
    public function generate(string $text): string
    {
        // Lowercase
        $slug = mb_strtolower($text, 'UTF-8');

        // Replace common accented characters with ASCII equivalents
        $slug = $this->transliterate($slug);

        // Replace anything that isn't alphanumeric or a hyphen with a hyphen
        $slug = preg_replace('/[^a-z0-9\-]/', '-', $slug) ?? $slug;

        // Collapse multiple consecutive hyphens
        $slug = preg_replace('/-{2,}/', '-', $slug) ?? $slug;

        // Strip leading and trailing hyphens
        return trim($slug, '-');
    }

    private function transliterate(string $text): string
    {
        $map = [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
            'æ' => 'ae', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ð' => 'd', 'ñ' => 'n',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'þ' => 'th',
            'ÿ' => 'y', 'ß' => 'ss',
        ];

        return strtr($text, $map);
    }
}
