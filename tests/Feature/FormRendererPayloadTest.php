<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Feature;

use Pepperfm\Flashboard\Contracts\Forms\FieldRenderer;
use Pepperfm\Flashboard\Contracts\Forms\FormLayoutAlign;
use Pepperfm\Flashboard\Contracts\Forms\FormLayoutDirection;
use Pepperfm\Flashboard\Contracts\Forms\FormLayoutJustify;
use Pepperfm\Flashboard\Contracts\Forms\FormLayoutMode;
use Pepperfm\Flashboard\Contracts\Forms\FormSchemaNodeKind;
use Pepperfm\Flashboard\Core\Forms\Builders\Form;
use Pepperfm\Flashboard\Core\Forms\Fields\BelongsTo;
use Pepperfm\Flashboard\Core\Forms\Fields\BelongsToMany;
use Pepperfm\Flashboard\Core\Forms\Fields\Checkbox;
use Pepperfm\Flashboard\Core\Forms\Fields\DateInput;
use Pepperfm\Flashboard\Core\Forms\Fields\FileUpload;
use Pepperfm\Flashboard\Core\Forms\Fields\NumberInput;
use Pepperfm\Flashboard\Core\Forms\Fields\PasswordInput;
use Pepperfm\Flashboard\Core\Forms\Fields\RichText;
use Pepperfm\Flashboard\Core\Forms\Fields\Select;
use Pepperfm\Flashboard\Core\Forms\Fields\Textarea;
use Pepperfm\Flashboard\Core\Forms\Fields\TextInput;
use Pepperfm\Flashboard\Core\Forms\Fields\Toggle;
use Pepperfm\Flashboard\Core\Forms\Layout\Section;
use Pepperfm\Flashboard\Core\Forms\Layout\Tab;
use Pepperfm\Flashboard\Core\Forms\Layout\Tabs;
use Pepperfm\Flashboard\Core\Runtime\Payloads\FormPayload;
use Pepperfm\Flashboard\Tests\Fixtures\Resources\BelongsToCategoryResource;
use Pepperfm\Flashboard\Tests\TestCase;

final class FormRendererPayloadTest extends TestCase
{
    public function test_typed_fields_reject_unknown_explicit_renderer_values(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown form field renderer [texarea] for field [notes].');

        TextInput::make('notes')->renderer('texarea');
    }

    public function test_legacy_array_fields_reject_unknown_explicit_renderer_values(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown form field renderer [texarea] for field [notes].');

        Form::make()
            ->schema([
                ['key' => 'notes', 'label' => 'Notes', 'type' => 'text', 'renderer' => 'texarea'],
            ])
            ->toArray();
    }

    public function test_simple_form_payload_exposes_renderer_hints_for_base_wrappers(): void
    {
        $payload = new FormPayload(
            Form::make()
                ->schema([
                    TextInput::make('title')->label('Title')->required(),
                    Textarea::make('notes')->label('Notes'),
                    NumberInput::make('sort_order')->label('Sort order'),
                    Select::make('status')->label('Status')->options(['draft' => 'Draft']),
                    Checkbox::make('is_featured')->label('Featured'),
                    Toggle::make('is_active')->label('Is active'),
                ])
                ->toArray(),
        );

        $this->assertSame(
            [
                'title' => FieldRenderer::Input->value,
                'notes' => FieldRenderer::Textarea->value,
                'sort_order' => FieldRenderer::Input->value,
                'status' => FieldRenderer::Select->value,
                'is_featured' => FieldRenderer::Checkbox->value,
                'is_active' => FieldRenderer::Switch->value,
            ],
            array_column($payload->fields(), 'renderer', 'key'),
        );

        $this->assertSame('number', $payload->fields()[2]['input_type']);
    }

    public function test_advanced_form_fields_expose_stable_renderer_hints_and_attributes(): void
    {
        $payload = new FormPayload(
            Form::make()
                ->schema([
                    DateInput::make('published_on')
                        ->label('Published on')
                        ->minDate('2026-01-01')
                        ->maxDate('2026-12-31')
                        ->native(),
                    FileUpload::make('cover_image')
                        ->label('Cover image')
                        ->accept('image/*')
                        ->multiple()
                        ->maxSize(2048)
                        ->maxFiles(3)
                        ->mimes(['jpg', 'png'])
                        ->mimeTypes(['image/jpeg'])
                        ->disk('public')
                        ->directory('covers')
                        ->preview(false),
                    RichText::make('body')
                        ->label('Body')
                        ->markdown()
                        ->minLength(20)
                        ->maxLength(500),
                    PasswordInput::make('password')
                        ->label('Password')
                        ->minLength(12)
                        ->maxLength(72)
                        ->confirmed(),
                ])
                ->toArray(),
        );

        $fields = array_column($payload->fields(), null, 'key');

        $this->assertSame(FieldRenderer::Date->value, $fields['published_on']['renderer']);
        $this->assertSame('date', $fields['published_on']['type']);
        $this->assertSame('2026-01-01', $fields['published_on']['min_date']);
        $this->assertSame('2026-12-31', $fields['published_on']['max_date']);
        $this->assertTrue($fields['published_on']['native']);

        $this->assertSame(FieldRenderer::FileUpload->value, $fields['cover_image']['renderer']);
        $this->assertSame('file', $fields['cover_image']['type']);
        $this->assertSame('image/*', $fields['cover_image']['accept']);
        $this->assertTrue($fields['cover_image']['multiple']);
        $this->assertSame(2048, $fields['cover_image']['max_size']);
        $this->assertSame(3, $fields['cover_image']['max_files']);
        $this->assertSame(['jpg', 'png'], $fields['cover_image']['mimes']);
        $this->assertSame(['image/jpeg'], $fields['cover_image']['mime_types']);
        $this->assertSame('public', $fields['cover_image']['disk']);
        $this->assertSame('covers', $fields['cover_image']['directory']);
        $this->assertTrue($fields['cover_image']['store_files']);
        $this->assertFalse($fields['cover_image']['preview']);

        $this->assertSame(FieldRenderer::RichText->value, $fields['body']['renderer']);
        $this->assertSame('rich_text', $fields['body']['type']);
        $this->assertSame('markdown', $fields['body']['content_format']);
        $this->assertSame(20, $fields['body']['min_length']);
        $this->assertSame(500, $fields['body']['max_length']);

        $this->assertSame(FieldRenderer::Input->value, $fields['password']['renderer']);
        $this->assertSame('password', $fields['password']['type']);
        $this->assertSame('password', $fields['password']['input_type']);
        $this->assertSame(12, $fields['password']['min_length']);
        $this->assertSame(72, $fields['password']['max_length']);
        $this->assertTrue($fields['password']['confirmed']);
    }

    public function test_belongs_to_field_exposes_relation_select_payload_contract(): void
    {
        $payload = new FormPayload(
            Form::make()
                ->schema([
                    BelongsTo::make('category_id', 'Category', 'category')
                        ->resource(BelongsToCategoryResource::class)
                        ->model(\Illuminate\Database\Eloquent\Model::class)
                        ->foreignKey('category_id')
                        ->ownerKey('id')
                        ->recordKeyName('id')
                        ->titleAttribute('name')
                        ->searchable(['name', 'slug'])
                        ->optionsPerPage(25)
                        ->required(),
                    BelongsTo::make('author_uuid', 'Author'),
                ])
                ->toArray(),
        );

        $fields = array_column($payload->fields(), null, 'key');

        $this->assertSame(FieldRenderer::RelationSelect->value, $fields['category_id']['renderer']);
        $this->assertSame('belongs_to', $fields['category_id']['type']);
        $this->assertSame('category', $fields['category_id']['relationship']);
        $this->assertSame(\Illuminate\Database\Eloquent\Model::class, $fields['category_id']['related_model']);
        $this->assertSame(BelongsToCategoryResource::class, $fields['category_id']['related_resource']);
        $this->assertSame('category_id', $fields['category_id']['foreign_key']);
        $this->assertSame('id', $fields['category_id']['owner_key']);
        $this->assertSame('id', $fields['category_id']['record_key_name']);
        $this->assertSame('name', $fields['category_id']['title_attribute']);
        $this->assertSame(['name', 'slug'], $fields['category_id']['search_columns']);
        $this->assertSame(25, $fields['category_id']['options_per_page']);
        $this->assertSame('author', $fields['author_uuid']['relationship']);
    }

    public function test_belongs_to_many_field_exposes_relation_multi_select_payload_contract(): void
    {
        $field = BelongsToMany::make('visible_tags', 'Visible tags', 'tags')
            ->resource(BelongsToCategoryResource::class)
            ->model(\Illuminate\Database\Eloquent\Model::class)
            ->recordKeyName('uuid')
            ->titleAttribute('name')
            ->searchable(['name', 'slug', ''])
            ->optionsPerPage(25)
            ->maxItems(5)
            ->modifyQueryUsing(static fn(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder => $query)
            ->required();

        $payload = new FormPayload(
            Form::make()
                ->schema([
                    $field,
                    BelongsToMany::make('tags', 'Tags'),
                ])
                ->toArray(),
        );

        $fields = array_column($payload->fields(), null, 'key');

        $this->assertSame(FieldRenderer::RelationMultiSelect->value, $fields['visible_tags']['renderer']);
        $this->assertSame('belongs_to_many', $fields['visible_tags']['type']);
        $this->assertSame('tags', $fields['visible_tags']['relationship']);
        $this->assertSame(\Illuminate\Database\Eloquent\Model::class, $fields['visible_tags']['related_model']);
        $this->assertSame(BelongsToCategoryResource::class, $fields['visible_tags']['related_resource']);
        $this->assertSame('uuid', $fields['visible_tags']['record_key_name']);
        $this->assertSame('name', $fields['visible_tags']['title_attribute']);
        $this->assertSame(['name', 'slug'], $fields['visible_tags']['search_columns']);
        $this->assertSame(25, $fields['visible_tags']['options_per_page']);
        $this->assertSame(5, $fields['visible_tags']['max_items']);
        $this->assertSame('tags', $fields['tags']['relationship']);
        $this->assertNotNull($field->queryModifier());
    }

    public function test_grouped_form_payload_keeps_renderer_hints_inside_sections_and_tabs(): void
    {
        $payload = new FormPayload(
            Form::make()
                ->schema([
                    Section::make('content')->label('Content')->schema([
                        TextInput::make('summary')
                            ->label('Summary')
                            ->renderer(FieldRenderer::Textarea),
                    ]),
                    Tabs::make('settings')->tabs([
                        Tab::make('general')->label('General')->schema([
                            Toggle::make('is_active')->label('Is active'),
                        ]),
                    ]),
                ])
                ->toArray(),
        );

        $this->assertSame(
            ['summary' => FieldRenderer::Textarea->value],
            array_column($payload->sections()[0]['schema'], 'renderer', 'key'),
        );
        $this->assertSame(
            ['is_active' => FieldRenderer::Switch->value],
            array_column($payload->tabs()[0]['schema'], 'renderer', 'key'),
        );
    }

    public function test_form_layout_normalization_supports_grid_flex_and_field_spans(): void
    {
        $payload = new FormPayload(
            Form::make()
                ->columns(3)
                ->gap([
                    'default' => 4,
                    'lg' => 6,
                ])
                ->schema([
                    TextInput::make('title')->label('Title')->columnSpan(2),
                    TextInput::make('summary')->label('Summary')->fullWidth(),
                ])
                ->sections([
                    Section::make('filters')
                        ->label('Filters')
                        ->layout(FormLayoutMode::Flex)
                        ->direction(FormLayoutDirection::Row)
                        ->justify(FormLayoutJustify::Between)
                        ->align(FormLayoutAlign::Center)
                        ->wrap(false)
                        ->gap(2)
                        ->schema([
                            Select::make('status')->label('Status'),
                            Toggle::make('is_active')->label('Is active'),
                        ]),
                ])
                ->tabs([
                    Tab::make('details')
                        ->label('Details')
                        ->columns([
                            'default' => 1,
                            'lg' => 2,
                        ])
                        ->schema([
                            TextInput::make('notes')->label('Notes')->fullWidth(),
                        ]),
                ])
                ->toArray(),
        );

        $this->assertSame(
            [
                'mode' => 'grid',
                'gap' => ['default' => 4, 'lg' => 6],
                'columns' => ['default' => 1, 'md' => 3],
            ],
            $payload->toArray()['layout'],
        );
        $this->assertSame(
            ['column_span' => 2],
            $payload->fields()[0]['layout'],
        );
        $this->assertSame(
            ['column_span' => 'full'],
            $payload->fields()[1]['layout'],
        );
        $this->assertSame(
            [
                'mode' => 'flex',
                'gap' => ['default' => 2],
                'direction' => 'row',
                'justify' => 'between',
                'align' => 'center',
                'wrap' => false,
            ],
            $payload->sections()[0]['layout'],
        );
        $this->assertSame(
            [
                'mode' => 'grid',
                'columns' => ['default' => 1, 'lg' => 2],
            ],
            $payload->tabs()[0]['layout'],
        );
    }

    public function test_columns_method_defaults_to_two_columns(): void
    {
        $payload = new FormPayload(
            Form::make()
                ->columns()
                ->schema([
                    TextInput::make('name')->label('Name'),
                    TextInput::make('email')->label('Email'),
                ])
                ->toArray(),
        );

        $this->assertSame(
            [
                'mode' => 'grid',
                'columns' => ['default' => 1, 'md' => 2],
            ],
            $payload->toArray()['layout'],
        );
    }

    public function test_form_layout_normalization_rejects_mixed_grid_and_flex_configuration(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Form layouts cannot mix grid columns with flex-specific settings.');

        Form::make()
            ->columns(2)
            ->direction(FormLayoutDirection::Row)
            ->toArray();
    }

    public function test_form_layout_normalization_rejects_unknown_breakpoints(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown form layout breakpoint [tablet].');

        Form::make()
            ->sections([
                Section::make('content')->schema([
                    ['key' => 'title', 'type' => 'text', 'column_span' => ['tablet' => 2]],
                ]),
            ])
            ->toArray();
    }

    public function test_form_layout_normalization_rejects_unknown_layout_modes(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown form layout mode [masonry].');

        Form::make()
            ->layout('masonry')
            ->toArray();
    }

    public function test_form_layout_normalization_rejects_unknown_flex_directions(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown form layout direction [inline].');

        Form::make()
            ->layout(FormLayoutMode::Flex)
            ->direction('inline')
            ->toArray();
    }

    public function test_legacy_and_typed_form_layout_definitions_normalize_to_the_same_payload_shape(): void
    {
        $typedPayload = new FormPayload(
            Form::make()
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Name'),
                    TextInput::make('email')->label('Email')->columnSpan(2),
                ])
                ->sections([
                    Section::make('meta')
                        ->label('Meta')
                        ->layout(FormLayoutMode::Flex)
                        ->direction(FormLayoutDirection::Row)
                        ->gap(2)
                        ->schema([
                            Toggle::make('is_active')->label('Is active'),
                        ]),
                ])
                ->toArray(),
        );

        $arrayPayload = new FormPayload(
            Form::make()
                ->sections([
                    [
                        'key' => 'meta',
                        'label' => 'Meta',
                        'layout' => 'flex',
                        'direction' => 'row',
                        'gap' => 2,
                        'schema' => [
                            ['key' => 'is_active', 'label' => 'Is active', 'type' => 'toggle'],
                        ],
                    ],
                ])
                ->schema([
                    ['key' => 'name', 'label' => 'Name', 'type' => 'text'],
                    ['key' => 'email', 'label' => 'Email', 'type' => 'text', 'column_span' => 2],
                ])
                ->columns(2)
                ->toArray(),
        );

        $this->assertSame($typedPayload->toArray()['layout'], $arrayPayload->toArray()['layout']);
        $this->assertSame($typedPayload->fields()[1]['layout'], $arrayPayload->fields()[1]['layout']);
        $this->assertSame($typedPayload->sections()[0]['layout'], $arrayPayload->sections()[0]['layout']);
    }

    public function test_schema_tree_payload_preserves_container_nodes_and_flattened_compatibility_lists(): void
    {
        $payload = new FormPayload(
            Form::make()
                ->schema([
                    Section::make('main')->label('Main')->schema([
                        TextInput::make('email')->label('Email')->required(),
                    ]),
                    Tabs::make('settings')->tabs([
                        Tab::make('access')->label('Access')->schema([
                            Toggle::make('is_active')->label('Is active'),
                        ]),
                    ]),
                ])
                ->toArray(),
        );

        $this->assertSame(FormSchemaNodeKind::Section->value, $payload->schema()[0]['kind']);
        $this->assertSame(FormSchemaNodeKind::Tabs->value, $payload->schema()[1]['kind']);
        $this->assertSame(FormSchemaNodeKind::Tab->value, $payload->schema()[1]['tabs'][0]['kind']);
        $this->assertCount(1, $payload->sections());
        $this->assertCount(1, $payload->tabs());
        $this->assertSame(['email', 'is_active'], array_column($payload->fields(), 'key'));
    }

    public function test_sections_and_tabs_compatibility_helpers_flow_into_the_same_schema_tree(): void
    {
        $payload = new FormPayload(
            Form::make()
                ->sections([
                    Section::make('main')->label('Main')->schema([
                        TextInput::make('email')->label('Email')->required(),
                    ]),
                ])
                ->tabs([
                    Tab::make('access')->label('Access')->schema([
                        Toggle::make('is_active')->label('Is active'),
                    ]),
                ])
                ->toArray(),
        );

        $this->assertCount(2, $payload->schema());
        $this->assertSame(FormSchemaNodeKind::Section->value, $payload->schema()[0]['kind']);
        $this->assertSame(FormSchemaNodeKind::Tabs->value, $payload->schema()[1]['kind']);
        $this->assertSame(FormSchemaNodeKind::Tab->value, $payload->schema()[1]['tabs'][0]['kind']);
    }
}
