<?php

namespace Tests\Feature\Foundation;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 1: Bootstrap 5 base layouts (public, member, admin, pdf) render in
 * both languages with the locale switcher and accessibility basics.
 */
class LayoutsTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function layouts(): array
    {
        $cases = [];
        foreach (['public', 'member', 'admin'] as $layout) {
            foreach (['en', 'hi'] as $locale) {
                $cases["{$layout} {$locale}"] = [$layout, $locale];
            }
        }

        return $cases;
    }

    #[DataProvider('layouts')]
    public function test_web_layout_renders(string $layout, string $locale): void
    {
        app()->setLocale($locale);
        $this->startSession();

        $html = Blade::render("<x-layouts.{$layout} title=\"T\"><p>layout-body</p></x-layouts.{$layout}>");

        $this->assertStringContainsString("<html lang=\"{$locale}\">", $html);
        $this->assertStringContainsString('layout-body', $html);
        $this->assertStringContainsString('name="locale" value="hi"', $html);
        $this->assertStringContainsString('name="csrf-token"', $html);
        $this->assertStringContainsString('href="#main"', $html);
        $this->assertStringContainsString(__('common.skip_to_content'), $html);
    }

    public function test_member_and_admin_layouts_are_not_indexed(): void
    {
        $this->startSession();

        foreach (['member', 'admin'] as $layout) {
            $html = Blade::render("<x-layouts.{$layout}>x</x-layouts.{$layout}>");
            $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);
        }

        $public = Blade::render('<x-layouts.public>x</x-layouts.public>');
        $this->assertStringNotContainsString('noindex', $public);
    }

    public function test_pdf_layout_renders_without_web_assets(): void
    {
        $html = Blade::render('<x-layouts.pdf title="Receipt">pdf-body</x-layouts.pdf>');

        $this->assertStringContainsString('pdf-body', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('http://', $html);
        $this->assertStringNotContainsString('https://', $html);
    }
}
