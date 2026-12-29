<?php

declare(strict_types=1);

namespace App\Domain\Branding;

use Illuminate\Support\Str;

/**
 * Immutable, resolved branding for one tenant. Produced by BrandingResolver and
 * safe to hand to a view: every value is already validated and tenant-scoped, so
 * no raw tenant input is ever interpolated into CSS.
 */
final class TenantBranding
{
    public function __construct(
        public readonly string $preset,
        public readonly string $primary,
        public readonly string $accent,
        public readonly ?string $logoUrl,
        public readonly string $font,
        public readonly string $source = 'default',
    ) {}

    /**
     * Build from a loosely-typed array (config-engine value or tenant->brand),
     * clamping every field to a safe, validated value. Unknown presets, bad hex
     * and unknown fonts all fall back to safe defaults — never trusted raw.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, string $source = 'default'): self
    {
        $preset = is_string($data['preset'] ?? null) && ThemePresets::has($data['preset'])
            ? $data['preset']
            : ThemePresets::DEFAULT;

        $presetDef = ThemePresets::get($preset);

        $primary = self::safeColor($data['primary'] ?? null) ?? $presetDef['primary'];
        $accent = self::safeColor($data['accent'] ?? null) ?? $presetDef['accent'];

        $fontKey = is_string($data['font'] ?? null) && in_array($data['font'], ThemePresets::fontKeys(), true)
            ? $data['font']
            : 'sans';

        return new self(
            preset: $preset,
            primary: $primary,
            accent: $accent,
            logoUrl: self::safeLogo($data['logo_url'] ?? null),
            font: $fontKey,
            source: $source,
        );
    }

    /** The default platform branding when a tenant has configured nothing. */
    public static function default(): self
    {
        return self::fromArray([], 'default');
    }

    /** A validated #rrggbb value, or null if the input is not a safe hex colour. */
    public static function safeColor(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = strtolower(trim($value));

        return preg_match('/^#[0-9a-f]{6}$/', $value) === 1 ? $value : null;
    }

    /**
     * Only accept a same-origin relative path or an https URL for a logo. This
     * blocks javascript:, data: and other vectors from reaching a <img src>.
     */
    private static function safeLogo(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $value = trim($value);

        if (Str::startsWith($value, '/')) {
            return $value; // same-origin stored asset
        }

        if (Str::startsWith($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL) !== false) {
            return $value;
        }

        return null;
    }

    /**
     * CSS custom properties applied at :root. A readable on-brand text colour and
     * a soft tint are derived here so the design system can theme buttons, links,
     * the sidebar and headers from two brand colours alone.
     *
     * @return array<string, string>
     */
    public function cssVariables(): array
    {
        return [
            '--brand-primary' => $this->primary,
            '--brand-primary-contrast' => self::readableText($this->primary),
            '--brand-primary-soft' => self::tint($this->primary, 0.10),
            '--brand-primary-strong' => self::shade($this->primary, 0.14),
            '--brand-accent' => $this->accent,
            '--brand-accent-contrast' => self::readableText($this->accent),
            '--brand-font' => ThemePresets::fonts()[$this->font],
        ];
    }

    /** Serialise for the config engine / APIs. */
    public function toArray(): array
    {
        return [
            'preset' => $this->preset,
            'primary' => $this->primary,
            'accent' => $this->accent,
            'logo_url' => $this->logoUrl,
            'font' => $this->font,
        ];
    }

    /** Black or white, whichever has better contrast on the given background. */
    public static function readableText(string $hex): string
    {
        [$r, $g, $b] = self::rgb($hex);
        // Relative luminance (sRGB) — WCAG contrast heuristic.
        $luminance = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;

        return $luminance > 0.55 ? '#1a2436' : '#ffffff';
    }

    private static function tint(string $hex, float $amount): string
    {
        [$r, $g, $b] = self::rgb($hex);

        return sprintf(
            '#%02x%02x%02x',
            (int) round($r + (255 - $r) * (1 - $amount)),
            (int) round($g + (255 - $g) * (1 - $amount)),
            (int) round($b + (255 - $b) * (1 - $amount)),
        );
    }

    private static function shade(string $hex, float $amount): string
    {
        [$r, $g, $b] = self::rgb($hex);

        return sprintf(
            '#%02x%02x%02x',
            (int) round($r * (1 - $amount)),
            (int) round($g * (1 - $amount)),
            (int) round($b * (1 - $amount)),
        );
    }

    /** @return array{0:int,1:int,2:int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }
}
