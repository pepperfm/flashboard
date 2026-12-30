<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Feature;

use Pepperfm\Flashboard\Tests\TestCase;

final class FormShellRenderingTest extends TestCase
{
    public function test_screen_content_delegates_form_pages_to_dedicated_shell_components(): void
    {
        $content = $this->fixture('resources/js/components/flashboard/FlashboardScreenContent.vue');

        $this->assertStringContainsString("import('@/components/flashboard/forms/layout/SimpleFormShell.vue')", $content);
        $this->assertStringContainsString('<SimpleFormShell', $content);
        $this->assertStringNotContainsString('SectionedFormShell.vue', $content);
        $this->assertStringNotContainsString('TabbedFormShell.vue', $content);
        $this->assertStringContainsString(':schema="formSchema"', $content);
        $this->assertStringNotContainsString('hasTabbedFormLayout', $content);
        $this->assertStringNotContainsString('hasSectionedFormLayout', $content);
    }

    public function test_simple_form_shell_uses_centered_page_card_composition(): void
    {
        $content = $this->fixture('resources/js/components/flashboard/forms/layout/SimpleFormShell.vue');

        $this->assertStringContainsString('<UPageSection', $content);
        $this->assertStringContainsString('<UPageCard', $content);
        $this->assertStringContainsString('<FormNodeRenderer', $content);
        $this->assertStringContainsString('SIMPLE_FORM_DEFAULT_LAYOUT', $content);
    }

    public function test_grouped_shells_render_through_shared_form_layout_layer(): void
    {
        $layoutResolver = $this->fixture('resources/js/components/flashboard/forms/layout/resolveFormLayout.ts');
        $containerRenderer = $this->fixture('resources/js/components/flashboard/forms/renderers/FormContainerRenderer.vue');
        $nodeRenderer = $this->fixture('resources/js/components/flashboard/forms/renderers/FormNodeRenderer.vue');

        $this->assertStringContainsString('resolveFormContainerLayout', $layoutResolver);
        $this->assertStringContainsString('resolveFormItemLayout', $layoutResolver);
        $this->assertStringContainsString('<UTabs', $containerRenderer);
        $this->assertStringContainsString('<FormNodeRenderer', $containerRenderer);
        $this->assertStringContainsString('<FormContainerRenderer', $nodeRenderer);
    }

    public function test_renderer_map_registers_advanced_field_wrappers(): void
    {
        $map = $this->fixture('resources/js/components/flashboard/forms/renderers/FormFieldRendererMap.ts');
        $resolver = $this->fixture('resources/js/components/flashboard/forms/renderers/resolveFormFieldRenderer.ts');
        $screen = $this->fixture('resources/js/components/flashboard/FlashboardScreenContent.vue');

        $this->assertStringContainsString('FBDateInput', $map);
        $this->assertStringContainsString('FBFileUpload', $map);
        $this->assertStringContainsString('FBRelationMultiSelect', $map);
        $this->assertStringContainsString('FBRelationSelect', $map);
        $this->assertStringContainsString('FBRichText', $map);
        $this->assertStringContainsString('date: FBDateInput', $map);
        $this->assertStringContainsString('file_upload: FBFileUpload', $map);
        $this->assertStringContainsString('relation_multi_select: FBRelationMultiSelect', $map);
        $this->assertStringContainsString('relation_select: FBRelationSelect', $map);
        $this->assertStringContainsString('rich_text: FBRichText', $map);

        $this->assertStringContainsString("return 'date'", $resolver);
        $this->assertStringContainsString("return 'file_upload'", $resolver);
        $this->assertStringContainsString("return 'relation_multi_select'", $resolver);
        $this->assertStringContainsString("return 'relation_select'", $resolver);
        $this->assertStringContainsString("return 'rich_text'", $resolver);
        $this->assertStringContainsString('selectedOptions: field.selected_options ?? []', $resolver);
        $this->assertStringContainsString('maxItems: field.max_items', $resolver);
        $this->assertStringContainsString('forceFormData', $screen);
        $this->assertStringContainsString("_method: 'put'", $screen);
        $this->assertStringContainsString('update:remove-value', $this->fixture('resources/js/components/flashboard/forms/renderers/FormFieldRenderer.vue'));
        $this->assertStringContainsString('Existing file will be removed', $this->fixture('resources/js/components/flashboard/forms/fields/FBFileUpload.vue'));
        $this->assertStringContainsString('url: option.url ?? existingOption?.url', $this->fixture('resources/js/components/flashboard/forms/fields/FBRelationSelect.vue'));
        $this->assertStringContainsString("url.searchParams.append('selected[]'", $this->fixture('resources/js/components/flashboard/forms/fields/FBRelationMultiSelect.vue'));
        $this->assertStringContainsString('multiple', $this->fixture('resources/js/components/flashboard/forms/fields/FBRelationMultiSelect.vue'));
        $this->assertStringNotContainsString('console.', $this->fixture('resources/js/components/flashboard/forms/fields/FBRelationSelect.vue'));
        $this->assertStringNotContainsString('console.', $this->fixture('resources/js/components/flashboard/forms/fields/FBRelationMultiSelect.vue'));
    }

    public function test_form_submit_path_preserves_array_field_values(): void
    {
        $screen = $this->fixture('resources/js/components/flashboard/FlashboardScreenContent.vue');
        $renderer = $this->fixture('resources/js/components/flashboard/forms/renderers/FormFieldRenderer.vue');
        $multiSelect = $this->fixture('resources/js/components/flashboard/forms/fields/FBRelationMultiSelect.vue');

        $this->assertStringContainsString('function updateFieldValue(fieldKey: string, value: unknown)', $screen);
        $this->assertStringContainsString('form[fieldKey] = value', $screen);
        $this->assertStringContainsString('@update:model-value="emit(\'update:modelValue\', $event)"', $renderer);
        $this->assertStringContainsString("'update:modelValue': [value: RelationOptionValue[]]", $multiSelect);
        $this->assertStringNotContainsString('JSON.stringify(form', $screen);
        $this->assertStringNotContainsString('Object.fromEntries', $screen);
    }

    public function test_screen_content_does_not_render_breadcrumbs(): void
    {
        $screenPage = $this->fixture('resources/js/Pages/Flashboard/Screen.vue');
        $screenContent = $this->fixture('resources/js/components/flashboard/FlashboardScreenContent.vue');

        $this->assertStringNotContainsString('breadcrumbs', $screenPage);
        $this->assertStringNotContainsString('UBreadcrumb', $screenContent);
        $this->assertStringNotContainsString('screen-breadcrumbs', $screenContent);
    }

    private function fixture(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }
}
