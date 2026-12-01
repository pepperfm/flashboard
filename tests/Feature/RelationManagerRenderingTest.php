<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Feature;

use Pepperfm\Flashboard\Tests\TestCase;

final class RelationManagerRenderingTest extends TestCase
{
    public function test_screen_content_registers_relation_manager_components(): void
    {
        $content = $this->fixture('resources/js/components/flashboard/FlashboardScreenContent.vue');

        $this->assertStringContainsString('FBHasOneRelationManager', $content);
        $this->assertStringContainsString('FBHasManyRelationManager', $content);
        $this->assertStringContainsString('screenRelationManagers', $content);
        $this->assertStringContainsString('detailRelationManagers', $content);
        $this->assertStringContainsString('legacyDetailRelations', $content);
    }

    public function test_relation_manager_components_use_nuxt_ui_and_have_no_console_logging(): void
    {
        $hasOne = $this->fixture('resources/js/components/flashboard/relations/FBHasOneRelationManager.vue');
        $hasMany = $this->fixture('resources/js/components/flashboard/relations/FBHasManyRelationManager.vue');
        $confirm = $this->fixture('resources/js/components/flashboard/relations/RelationConfirmButton.vue');
        $requests = $this->fixture('resources/js/components/flashboard/relations/relationRequests.ts');

        $this->assertStringContainsString('<USelectMenu', $hasOne);
        $this->assertStringContainsString('<UAlert', $hasOne);
        $this->assertStringContainsString('<UPopover', $confirm);
        $this->assertStringContainsString('<UCheckbox', $hasMany);
        $this->assertStringContainsString('fetchRelationPayload', $requests);
        $this->assertStringNotContainsString('console.', $hasOne . $hasMany . $confirm . $requests);
    }

    private function fixture(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }
}
