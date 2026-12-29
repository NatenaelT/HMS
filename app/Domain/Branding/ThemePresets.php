<?php

declare(strict_types=1);

namespace App\Domain\Branding;

/**
 * The authoritative catalogue of original preset themes a tenant may apply to
 * their console and public site (§7 — original design, not a clone of existing
 * hotel software).
 *
 * A preset fixes only the *brand* colours (primary + accent). The neutral scale
 * (surfaces, text, borders) is defined once in the design system so contrast and
 * readability stay WCAG-safe whatever brand colour a tenant picks. Fonts are an
 * optional, whitelisted choice — never arbitrary external CSS — so a tenant can
 * never inject styles that break isolation or accessibility.
 */
final class ThemePresets
{
    public const DEFAULT = 'midnight';

    /**
     * @return array<string, array{name: string, primary: string, accent: string, description: string}>
     */
    public static function all(): array
    {
        return [
            'midnight' => [
                'name' => 'Midnight',
                'primary' => '#15315e',
                'accent' => '#e0a63c',
                'description' => 'Deep navy with a warm amber accent — calm and classic.',
            ],
            'emerald' => [
                'name' => 'Emerald',
                'primary' => '#15573f',
                'accent' => '#d8a33b',
                'description' => 'Forest green and gold — grounded and premium.',
            ],
            'sand' => [
                'name' => 'Sand',
                'primary' => '#5a3f22',
                'accent' => '#c86a3b',
                'description' => 'Warm coffee and terracotta — earthy and inviting.',
            ],
            'plum' => [
                'name' => 'Plum',
                'primary' => '#4a2352',
                'accent' => '#d9568a',
                'description' => 'Rich plum with a rose highlight — bold and elegant.',
            ],
            'slate' => [
                'name' => 'Slate',
                'primary' => '#2b3a46',
                'accent' => '#2f9e9e',
                'description' => 'Neutral slate and teal — understated and modern.',
            ],
            'coral' => [
                'name' => 'Coral',
                'primary' => '#9c2d41',
                'accent' => '#f0883e',
                'description' => 'Sunset rose and orange — energetic and friendly.',
            ],
        ];
    }

    /** Whitelisted font-family choices (self-hosted / system — never remote CSS). */
    public static function fonts(): array
    {
        return [
            'sans' => "'Instrument Sans', 'Noto Sans Ethiopic', ui-sans-serif, system-ui, sans-serif",
            'system' => "system-ui, 'Noto Sans Ethiopic', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
            'serif' => "'Georgia', 'Noto Serif Ethiopic', 'Times New Roman', serif",
            'rounded' => "'Nunito', 'Noto Sans Ethiopic', ui-rounded, 'Segoe UI', sans-serif",
        ];
    }

    public static function fontKeys(): array
    {
        return array_keys(self::fonts());
    }

    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    /** @return array{name: string, primary: string, accent: string, description: string} */
    public static function get(string $key): array
    {
        return self::all()[$key] ?? self::all()[self::DEFAULT];
    }
}
