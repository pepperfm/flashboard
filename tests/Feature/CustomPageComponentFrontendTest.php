<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Feature;

use Pepperfm\Flashboard\Tests\TestCase;

final class CustomPageComponentFrontendTest extends TestCase
{
    public function test_flashboard_entrypoint_installs_page_component_runtime(): void
    {
        $entrypoint = $this->fixture('resources/js/flashboard.ts');
        $registry = $this->fixture('resources/js/components/flashboard/custom-pages/pageComponentRegistry.ts');
        $types = $this->fixture('resources/js/inertia.d.ts');

        $this->assertStringContainsString('installFlashboardRuntime()', $entrypoint);
        $this->assertStringContainsString('registerPageComponent', $registry);
        $this->assertStringContainsString('resolvePageComponent', $registry);
        $this->assertStringContainsString('window.Flashboard', $registry);
        $this->assertStringContainsString('interface Window', $types);
        $this->assertStringContainsString('Flashboard?', $types);
        $this->assertStringNotContainsString('console.', $registry);
    }

    public function test_screen_content_delegates_component_pages_to_custom_renderer(): void
    {
        $screen = $this->fixture('resources/js/components/flashboard/FlashboardScreenContent.vue');
        $renderer = $this->fixture('resources/js/components/flashboard/custom-pages/FBCustomPageRenderer.vue');

        $this->assertStringContainsString('import FBCustomPageRenderer', $screen);
        $this->assertStringContainsString('payload.component?.name', $screen);
        $this->assertStringContainsString('<FBCustomPageRenderer', $screen);
        $this->assertStringContainsString(':component="payload.component"', $screen);
        $this->assertStringContainsString('loadPageComponentAssets', $renderer);
        $this->assertStringContainsString('resolvePageComponent', $renderer);
        $this->assertStringContainsString('<component', $renderer);
        $this->assertStringNotContainsString('console.', $renderer);
    }

    public function test_component_asset_loader_appends_page_scripts_and_styles_once(): void
    {
        $loader = $this->fixture('resources/js/components/flashboard/custom-pages/pageAssets.ts');

        $this->assertStringContainsString("document.createElement('script')", $loader);
        $this->assertStringContainsString("document.createElement('link')", $loader);
        $this->assertStringContainsString('loadedScripts', $loader);
        $this->assertStringContainsString('loadedStyles', $loader);
        $this->assertStringContainsString('loadingScripts', $loader);
        $this->assertStringContainsString('loadingStyles', $loader);
        $this->assertStringContainsString('Failed to load custom page style asset.', $loader);
        $this->assertStringNotContainsString('console.', $loader);
    }

    private function fixture(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }
}
