<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Feature;

use Pepperfm\Flashboard\Core\Forms\Fields\DateInput;
use Pepperfm\Flashboard\Core\Forms\Fields\FileUpload;
use Pepperfm\Flashboard\Core\Forms\Fields\PasswordInput;
use Pepperfm\Flashboard\Core\Forms\Fields\RichText;
use Pepperfm\Flashboard\Core\Forms\Fields\Textarea;
use Pepperfm\Flashboard\Core\Forms\Fields\TextInput;
use Pepperfm\Flashboard\Integration\Laravel\Console\MakeResourceCommand;
use Pepperfm\Flashboard\Tests\TestCase;

final class MakeResourceCommandTest extends TestCase
{
    public function test_default_resource_class_is_inferred_from_model_class(): void
    {
        $reflection = new \ReflectionClass(MakeResourceCommand::class);
        $method = $reflection->getMethod('defaultResourceClassForModelClass');
        $command = $reflection->newInstanceWithoutConstructor();

        $this->assertSame(
            'OrdersResource',
            $method->invoke($command, 'App\Models\Order'),
        );
        $this->assertSame(
            'ProductCategoriesResource',
            $method->invoke($command, 'App\Models\ProductCategory'),
        );
    }

    public function test_model_fqcn_can_be_passed_as_the_only_argument(): void
    {
        $reflection = new \ReflectionClass(MakeResourceCommand::class);
        $method = $reflection->getMethod('looksLikeModelClass');
        $command = $reflection->newInstanceWithoutConstructor();

        $this->assertTrue($method->invoke($command, 'App\Models\Order'));
        $this->assertFalse($method->invoke($command, 'OrdersResource'));
    }

    public function test_render_stub_can_scaffold_minimal_id_only_resource(): void
    {
        $content = $this->renderResourceStub(
            titleField: 'id',
            secondaryField: '',
            includeDetail: false,
        );

        $this->assertStringContainsString(
            "                TextColumn::make('id')" . PHP_EOL
            . "                    ->label('ID')" . PHP_EOL
            . '                    ->sortable(),' . PHP_EOL
            . '            ])',
            $content,
        );
        $this->assertStringContainsString(
            "                TextInput::make('id')" . PHP_EOL
            . "                    ->label('ID')" . PHP_EOL
            . '                    ->required(),',
            $content,
        );
        $this->assertSame(1, substr_count($content, "TextColumn::make('id')"));
        $this->assertStringContainsString(
            '    public static function navigationIcon(): string' . PHP_EOL
            . '    {' . PHP_EOL
            . "        return 'lucide:panel-left';" . PHP_EOL
            . '    }',
            $content,
        );
        $this->assertStringNotContainsString('email', $content);
        $this->assertStringNotContainsString('TableAction::view()', $content);
        $this->assertStringNotContainsString('public static function detail(', $content);
        $this->assertStringNotContainsString('{{ title_field }}', $content);
        $this->assertStringContainsString("'id' => ['required', 'string'],", $content);
        $this->assertStringContainsString('use Pepperfm\Flashboard\Core\Tables\Actions\DeleteAction;', $content);
        $this->assertStringContainsString('use Pepperfm\Flashboard\Core\Tables\Actions\EditAction;', $content);
        $this->assertStringNotContainsString('->actions(', $content);
        $this->assertStringContainsString('public static function actions(): array', $content);
        $this->assertStringContainsString(
            '            EditAction::make(),' . PHP_EOL
            . '            DeleteAction::make(),',
            $content,
        );
        $this->assertStringNotContainsString(PHP_EOL . PHP_EOL . PHP_EOL, $content);
    }

    public function test_render_stub_does_not_add_extra_blank_lines_when_optional_sections_are_enabled(): void
    {
        $content = $this->renderResourceStub(
            titleField: 'name',
            secondaryField: 'email',
            includeDetail: true,
        );

        $this->assertStringContainsString('use Pepperfm\Flashboard\Core\Tables\Actions\TableAction;', $content);
        $this->assertStringContainsString('TableAction::view(),', $content);
        $this->assertStringContainsString(
            "                TextColumn::make('name')" . PHP_EOL
            . "                    ->label('Name')" . PHP_EOL
            . '                    ->sortable()' . PHP_EOL
            . '                    ->searchable(),' . PHP_EOL
            . "                TextColumn::make('email')" . PHP_EOL
            . "                    ->label('Email')" . PHP_EOL
            . '                    ->searchable(),' . PHP_EOL
            . '            ])',
            $content,
        );
        $this->assertStringContainsString(
            '        return $detail->entries([' . PHP_EOL
            . "            TextEntry::make('id')" . PHP_EOL
            . "                ->label('ID')," . PHP_EOL
            . "            TextEntry::make('name')" . PHP_EOL
            . "                ->label('Name')," . PHP_EOL
            . "            TextEntry::make('email')" . PHP_EOL
            . "                ->label('Email')," . PHP_EOL
            . '        ]);',
            $content,
        );
        $this->assertStringContainsString(
            '    }' . PHP_EOL . PHP_EOL . '    public static function form(FormContract $form): FormContract',
            $content,
        );
        $this->assertStringNotContainsString(PHP_EOL . PHP_EOL . PHP_EOL, $content);
    }

    public function test_render_stub_does_not_leave_empty_sections_when_optional_sections_are_disabled(): void
    {
        $content = $this->renderResourceStub(
            titleField: 'name',
            secondaryField: '',
            includeDetail: false,
        );

        $this->assertStringNotContainsString('public static function navigationGroup()', $content);
        $this->assertStringNotContainsString('public static function detail(', $content);
        $this->assertStringContainsString('public static function actions(): array', $content);
        $this->assertStringContainsString('public static function form(FormContract $form): FormContract', $content);
        $this->assertStringContainsString('->schema([', $content);
        $this->assertStringNotContainsString('Section::make(', $content);
        $this->assertStringContainsString(
            '    }' . PHP_EOL . PHP_EOL . '    public static function table(TableContract $table): TableContract',
            $content,
        );
        $this->assertStringContainsString(
            "                TextColumn::make('name')" . PHP_EOL
            . "                    ->label('Name')" . PHP_EOL
            . '                    ->sortable()' . PHP_EOL
            . '                    ->searchable(),' . PHP_EOL
            . '            ])',
            $content,
        );
        $this->assertStringContainsString("TextInput::make('name')", $content);
        $this->assertStringContainsString("->label('Name')", $content);
        $this->assertStringContainsString('->required(),', $content);
        $this->assertStringNotContainsString(PHP_EOL . PHP_EOL . PHP_EOL, $content);
    }

    public function test_render_stub_marks_notes_like_secondary_fields_with_textarea_field(): void
    {
        $content = $this->renderResourceStub(
            titleField: 'name',
            secondaryField: 'notes',
            includeDetail: false,
        );

        $this->assertStringContainsString('use Pepperfm\Flashboard\Core\Forms\Fields\Textarea;', $content);
        $this->assertStringNotContainsString('use Pepperfm\Flashboard\Contracts\Forms\FieldRenderer;', $content);
        $this->assertStringContainsString(
            "                Textarea::make('notes')" . PHP_EOL
            . "                    ->label('Notes'),",
            $content,
        );
    }

    public function test_generator_selects_purpose_built_form_fields_for_common_names(): void
    {
        $reflection = new \ReflectionClass(MakeResourceCommand::class);
        $importMethod = $reflection->getMethod('formFieldImport');
        $ruleMethod = $reflection->getMethod('formRule');
        $command = $reflection->newInstanceWithoutConstructor();

        $this->assertSame(PasswordInput::class, $importMethod->invoke($command, 'password'));
        $this->assertSame(DateInput::class, $importMethod->invoke($command, 'published_date'));
        $this->assertSame(FileUpload::class, $importMethod->invoke($command, 'avatar'));
        $this->assertSame(RichText::class, $importMethod->invoke($command, 'body'));
        $this->assertSame(Textarea::class, $importMethod->invoke($command, 'notes'));
        $this->assertSame(TextInput::class, $importMethod->invoke($command, 'name'));

        $this->assertSame(
            "                'published_date' => ['required', 'date_format:Y-m-d'],",
            $ruleMethod->invoke($command, 'published_date', true),
        );
        $this->assertSame(
            "                'avatar' => ['nullable', 'file'],",
            $ruleMethod->invoke($command, 'avatar', false),
        );
    }

    public function test_render_stub_uses_advanced_field_imports_and_rules(): void
    {
        $content = $this->renderResourceStub(
            titleField: 'published_date',
            secondaryField: 'avatar',
            includeDetail: false,
        );

        $this->assertStringContainsString('use Pepperfm\Flashboard\Core\Forms\Fields\DateInput;', $content);
        $this->assertStringContainsString('use Pepperfm\Flashboard\Core\Forms\Fields\FileUpload;', $content);
        $this->assertStringContainsString("DateInput::make('published_date')", $content);
        $this->assertStringContainsString("FileUpload::make('avatar')", $content);
        $this->assertStringContainsString("->directory('avatar')", $content);
        $this->assertStringContainsString("'published_date' => ['required', 'date_format:Y-m-d'],", $content);
        $this->assertStringContainsString("'avatar' => ['nullable', 'file'],", $content);
        $this->assertStringNotContainsString('use Pepperfm\Flashboard\Contracts\Forms\FieldRenderer;', $content);
    }

    public function test_render_stub_hashes_generated_password_fields(): void
    {
        $content = $this->renderResourceStub(
            titleField: 'name',
            secondaryField: 'password',
            includeDetail: false,
        );

        $this->assertStringContainsString('use Pepperfm\Flashboard\Core\Forms\Fields\PasswordInput;', $content);
        $this->assertStringContainsString("PasswordInput::make('password')", $content);
        $this->assertStringContainsString('public static function mutateFormDataBeforeSave', $content);
        $this->assertStringContainsString("\$data['password'] = \\Illuminate\\Support\\Facades\\Hash::make((string) \$data['password']);", $content);
        $this->assertStringNotContainsString(PHP_EOL . PHP_EOL . PHP_EOL, $content);
    }

    public function test_render_stub_does_not_expose_password_fields_in_table_or_detail(): void
    {
        $content = $this->renderResourceStub(
            titleField: 'password',
            secondaryField: 'current_password',
            includeDetail: true,
        );

        $this->assertStringContainsString("PasswordInput::make('password')", $content);
        $this->assertStringContainsString("PasswordInput::make('current_password')", $content);
        $this->assertStringNotContainsString("TextColumn::make('password')", $content);
        $this->assertStringNotContainsString("TextColumn::make('current_password')", $content);
        $this->assertStringNotContainsString("TextEntry::make('password')", $content);
        $this->assertStringNotContainsString("TextEntry::make('current_password')", $content);
        $this->assertSame(1, substr_count($content, "TextColumn::make('id')"));
        $this->assertSame(1, substr_count($content, "TextEntry::make('id')"));
    }

    private function renderResourceStub(
        string $titleField,
        string $secondaryField,
        bool $includeDetail,
    ): string {
        $reflection = new \ReflectionClass(MakeResourceCommand::class);
        $method = $reflection->getMethod('renderStub');
        $command = $reflection->newInstanceWithoutConstructor();

        return (string) $method->invoke(
            $command,
            file_get_contents(dirname(__DIR__, 2) . '/stubs/resource.stub'),
            'UsersResource',
            'App\Models\User',
            $titleField,
            $secondaryField,
            '',
            $includeDetail,
        );
    }
}
