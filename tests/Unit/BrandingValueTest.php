<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Branding\TenantBranding;
use App\Domain\Branding\ThemePresets;
use PHPUnit\Framework\TestCase;

/**
 * The branding value object clamps every field to a safe value, so no raw
 * tenant input is ever interpolated into CSS or an <img src>.
 */
class BrandingValueTest extends TestCase
{
    public function test_unknown_preset_falls_back_to_default(): void
    {
        $b = TenantBranding::fromArray(['preset' => 'neon-chaos']);
        $this->assertSame(ThemePresets::DEFAULT, $b->preset);
    }

    public function test_bad_hex_is_rejected_and_preset_colour_used(): void
    {
        $b = TenantBranding::fromArray(['preset' => 'emerald', 'primary' => 'red; } body{display:none']);
        $this->assertSame(ThemePresets::get('emerald')['primary'], $b->primary);
    }

    public function test_valid_hex_is_kept_and_lowercased(): void
    {
        $b = TenantBranding::fromArray(['primary' => '#ABCDEF']);
        $this->assertSame('#abcdef', $b->primary);
    }

    public function test_unknown_font_falls_back_to_sans(): void
    {
        $b = TenantBranding::fromArray(['font' => 'comic-sans-evil']);
        $this->assertSame('sans', $b->font);
    }

    public function test_logo_only_accepts_https_or_relative_paths(): void
    {
        $this->assertNull(TenantBranding::fromArray(['logo_url' => 'javascript:alert(1)'])->logoUrl);
        $this->assertNull(TenantBranding::fromArray(['logo_url' => 'data:image/png;base64,xxx'])->logoUrl);
        $this->assertNull(TenantBranding::fromArray(['logo_url' => 'http://insecure.example/logo.png'])->logoUrl);
        $this->assertSame('/storage/logo.png', TenantBranding::fromArray(['logo_url' => '/storage/logo.png'])->logoUrl);
        $this->assertSame('https://cdn.example/logo.png', TenantBranding::fromArray(['logo_url' => 'https://cdn.example/logo.png'])->logoUrl);
    }

    public function test_css_variables_expose_brand_tokens(): void
    {
        $vars = TenantBranding::fromArray(['preset' => 'midnight'])->cssVariables();

        $this->assertArrayHasKey('--brand-primary', $vars);
        $this->assertArrayHasKey('--brand-accent', $vars);
        $this->assertArrayHasKey('--brand-font', $vars);
        // Derived text colour is black or white for contrast.
        $this->assertContains($vars['--brand-primary-contrast'], ['#1a2436', '#ffffff']);
    }

    public function test_readable_text_picks_contrasting_colour(): void
    {
        $this->assertSame('#ffffff', TenantBranding::readableText('#15315e')); // dark bg → white text
        $this->assertSame('#1a2436', TenantBranding::readableText('#f5e6b0')); // light bg → dark text
    }
}
