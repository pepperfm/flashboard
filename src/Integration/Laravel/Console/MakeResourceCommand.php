<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Integration\Laravel\Console;

use Illuminate\Console\Attributes\Signature;
use Illuminate\Filesystem\Filesystem;
use Pepperfm\Flashboard\Contracts\Detail\DetailContract;
use Pepperfm\Flashboard\Contracts\Forms\FormContract;
use Pepperfm\Flashboard\Contracts\Resources\Resource;
use Pepperfm\Flashboard\Contracts\Tables\TableContract;
use Pepperfm\Flashboard\Core\Detail\Entries\TextEntry;
use Pepperfm\Flashboard\Core\Forms\Fields\DateInput;
use Pepperfm\Flashboard\Core\Forms\Fields\FileUpload;
use Pepperfm\Flashboard\Core\Forms\Fields\PasswordInput;
use Pepperfm\Flashboard\Core\Forms\Fields\RichText;
use Pepperfm\Flashboard\Core\Forms\Fields\Textarea;
use Pepperfm\Flashboard\Core\Forms\Fields\TextInput;
use Pepperfm\Flashboard\Core\Tables\Actions\DeleteAction;
use Pepperfm\Flashboard\Core\Tables\Actions\EditAction;
use Pepperfm\Flashboard\Core\Tables\Actions\TableAction;
use Pepperfm\Flashboard\Core\Tables\Columns\TextColumn;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\info;
use function Laravel\Prompts\note;
use function Laravel\Prompts\text;
use function Laravel\Prompts\warning;

#[Signature(
    'flashboard:make-resource
    {name? : Resource class name}
    {model? : Eloquent model FQCN}
    {--force : Overwrite the target file if it exists}'
)]
final class MakeResourceCommand extends \Illuminate\Console\Command
{
    protected $description = 'Generate a Flashboard resource with prompt-driven defaults.';

    protected $aliases = ['fb:mr'];

    public function handle(Filesystem $files): int
    {
        $nameArgument = trim((string) ($this->argument('name') ?? ''));
        $modelArgument = trim((string) ($this->argument('model') ?? ''));

        if ($modelArgument === '' && $this->looksLikeModelClass($nameArgument)) {
            $modelArgument = $nameArgument;
            $nameArgument = '';
        }

        $modelClass = (string) ($modelArgument ?: text(
            label: 'Eloquent model class',
            placeholder: 'App\Models\Order',
            required: true,
        ));
        $className = $this->qualifyResourceClassName(
            $nameArgument ?: text(
                label: 'Resource class name',
                default: $this->defaultResourceClassForModelClass($modelClass),
            ),
        );
        $titleField = trim(text(
            label: 'Primary display field',
            default: 'id',
        )) ?: 'id';
        $secondaryField = trim(text(
            label: 'Secondary field (optional)',
            placeholder: 'status',
        ));
        $navigationGroup = trim(text(
            label: 'Navigation group (optional)',
        ));
        $includeDetail = confirm('Include detail screen?', default: false);

        $targetDirectory = app_path('Flashboard');
        $targetPath = "$targetDirectory/$className.php";

        if ($files->exists($targetPath) && !$this->option('force')) {
            warning("File already exists: $targetPath");

            return self::FAILURE;
        }

        $files->ensureDirectoryExists($targetDirectory);
        $files->put($targetPath, $this->renderStub(
            $files->get(dirname(__DIR__, 4) . '/stubs/resource.stub'),
            className: $className,
            modelClass: $modelClass,
            titleField: $titleField,
            secondaryField: $secondaryField,
            navigationGroup: $navigationGroup,
            includeDetail: $includeDetail,
        ));

        info('Flashboard resource created: ' . $this->relativePath($targetPath));
        note('Resources placed in app/Flashboard are auto-discovered when your panel provider calls $this->panelConfig()->discover().');

        return self::SUCCESS;
    }

    private function qualifyResourceClassName(string $className): string
    {
        return str_ends_with($className, 'Resource') ? $className : $className . 'Resource';
    }

    private function defaultResourceClassForModelClass(string $modelClass): string
    {
        $resourceBaseName = str(class_basename($modelClass))
            ->plural()
            ->studly()
            ->toString();

        return ($resourceBaseName !== '' ? $resourceBaseName : 'Models') . 'Resource';
    }

    private function looksLikeModelClass(string $value): bool
    {
        return str_contains($value, '\\') && !str_ends_with($value, 'Resource');
    }

    private function renderStub(
        string $stub,
        string $className,
        string $modelClass,
        string $titleField,
        string $secondaryField,
        string $navigationGroup,
        bool $includeDetail,
    ): string {
        $imports = [
            Resource::class,
            FormContract::class,
            TableContract::class,
            DeleteAction::class,
            EditAction::class,
            TextColumn::class,
        ];
        $imports[] = $this->formFieldImport($titleField);

        if ($includeDetail) {
            $imports[] = TableAction::class;
            $imports[] = DetailContract::class;
            $imports[] = TextEntry::class;
        }

        if ($secondaryField !== '') {
            $imports[] = $this->formFieldImport($secondaryField);
        }

        $imports = array_values(array_unique($imports));
        sort($imports);

        return str_replace(
            [
                '{{ namespace }}',
                '{{ model }}',
                '{{ model_basename }}',
                '{{ imports }}',
                '{{ class }}',
                '{{ navigation_group_method }}',
                '{{ primary_table_columns }}',
                '{{ title_field }}',
                '{{ title_form_field }}',
                '{{ secondary_form_field }}',
                '{{ secondary_table_column }}',
                '{{ title_form_rule }}',
                '{{ secondary_form_rule }}',
                '{{ mutate_form_data_method }}',
                '{{ view_action }}',
                '{{ detail_method }}',
            ],
            [
                'App\Flashboard',
                $modelClass,
                class_basename($modelClass),
                implode(PHP_EOL, array_map(static fn(string $import): string => 'use ' . $import . ';', $imports)),
                $className,
                $this->renderNavigationGroupMethod($navigationGroup),
                $this->primaryTableColumns($titleField),
                $titleField,
                $this->formField($titleField, required: true),
                $this->secondaryFormField($secondaryField),
                $this->secondaryTableColumn($secondaryField),
                $this->formRule($titleField, required: true),
                $this->secondaryFormRule($secondaryField),
                $this->renderMutateFormDataMethod($titleField, $secondaryField),
                $includeDetail ? '            TableAction::view(),' . PHP_EOL : '',
                $this->renderDetailMethod($titleField, $secondaryField, $includeDetail),
            ],
            $stub,
        );
    }

    private function primaryTableColumns(string $titleField): string
    {
        if ($titleField === 'id' || $this->usesPasswordField($titleField)) {
            return implode(PHP_EOL, [
                "                TextColumn::make('id')",
                "                    ->label('ID')",
                '                    ->sortable(),',
            ]);
        }

        return implode(PHP_EOL, [
            "                TextColumn::make('id')",
            "                    ->label('ID')",
            '                    ->sortable(),',
            "                TextColumn::make('$titleField')",
            "                    ->label('" . $this->fieldLabel($titleField) . "')",
            '                    ->sortable()',
            '                    ->searchable(),',
        ]);
    }

    private function renderNavigationGroupMethod(string $navigationGroup): string
    {
        if ($navigationGroup === '') {
            return '';
        }

        return str_replace(
            '{{ navigation_group }}',
            $navigationGroup,
            $this->stubContents('resource-navigation-group.stub'),
        );
    }

    private function secondaryTableColumn(string $secondaryField): string
    {
        if ($secondaryField === '' || $this->usesPasswordField($secondaryField)) {
            return '';
        }

        $label = str($secondaryField)->headline()->toString();

        return implode(PHP_EOL, [
            "                TextColumn::make('$secondaryField')",
            "                    ->label('$label')",
            '                    ->searchable(),',
        ]) . PHP_EOL;
    }

    private function secondaryFormRule(string $secondaryField): string
    {
        if ($secondaryField === '') {
            return '';
        }

        return $this->formRule($secondaryField, required: false) . PHP_EOL;
    }

    private function secondaryFormField(string $secondaryField): string
    {
        if ($secondaryField !== '') {
            return $this->formField($secondaryField, required: false) . PHP_EOL;
        }

        return '';
    }

    private function formField(string $field, bool $required): string
    {
        $lines = [
            '                ' . $this->formFieldClass($field) . "::make('$field')",
            "                    ->label('" . $this->fieldLabel($field) . "')",
        ];

        if ($this->isEmailField($field)) {
            $lines[] = '                    ->email()';
        }

        if ($this->usesFileUploadField($field)) {
            $lines[] = "                    ->directory('" . $this->defaultFileUploadDirectory($field) . "')";
        }

        if ($required) {
            $lines[] = '                    ->required()';
        }

        $lastIndex = array_key_last($lines);
        $lines[$lastIndex] .= ',';

        return implode(PHP_EOL, $lines);
    }

    /**
     * @return class-string
     */
    private function formFieldImport(string $field): string
    {
        if ($this->usesPasswordField($field)) {
            return PasswordInput::class;
        }

        if ($this->usesDateField($field)) {
            return DateInput::class;
        }

        if ($this->usesFileUploadField($field)) {
            return FileUpload::class;
        }

        if ($this->usesRichTextField($field)) {
            return RichText::class;
        }

        return $this->usesTextareaField($field) ? Textarea::class : TextInput::class;
    }

    private function defaultFileUploadDirectory(string $field): string
    {
        return str($field)->kebab()->toString();
    }

    private function formFieldClass(string $field): string
    {
        return class_basename($this->formFieldImport($field));
    }

    private function isEmailField(string $field): bool
    {
        return str_contains(strtolower($field), 'email');
    }

    private function formRule(string $field, bool $required): string
    {
        $rules = [$required ? 'required' : 'nullable'];

        if ($this->usesDateField($field)) {
            $rules[] = 'date_format:Y-m-d';
        } elseif ($this->usesFileUploadField($field)) {
            $rules[] = 'file';
        } else {
            $rules[] = 'string';
        }

        $rulesList = implode(', ', array_map(static fn(string $rule): string => "'$rule'", $rules));

        return "                '$field' => [$rulesList],";
    }

    private function usesPasswordField(string $field): bool
    {
        return $field !== '' && (bool) preg_match('/(?:^|_)password(?:_|$)/i', $field);
    }

    private function usesDateField(string $field): bool
    {
        return $field !== '' && (bool) preg_match('/(?:^date$|_date$|_on$|^dob$)/i', $field);
    }

    private function usesFileUploadField(string $field): bool
    {
        return $field !== '' && (bool) preg_match('/(?:^|_)(?:avatar|image|photo|file|attachment|document|logo)(?:_|$)/i', $field);
    }

    private function usesRichTextField(string $field): bool
    {
        return $field !== '' && (bool) preg_match('/(?:^|_)(?:body|content)(?:_|$)/i', $field);
    }

    private function usesTextareaField(string $field): bool
    {
        if ($field === '') {
            return false;
        }

        return (bool) preg_match('/(?:description|notes)/i', $field);
    }

    private function renderMutateFormDataMethod(string $titleField, string $secondaryField): string
    {
        $passwordFields = array_values(array_unique(array_filter(
            [$titleField, $secondaryField],
            fn(string $field): bool => $this->usesPasswordField($field) && !str_ends_with($field, '_confirmation'),
        )));

        if ($passwordFields === []) {
            return '';
        }

        $lines = [
            '',
            '    /**',
            '     * @param array<string, mixed> $data',
            '     *',
            '     * @return array<string, mixed>',
            '     */',
            '    public static function mutateFormDataBeforeSave(array $data, ?\Illuminate\Database\Eloquent\Model $record = null): array',
            '    {',
        ];

        foreach ($passwordFields as $field) {
            $lines[] = "        if (isset(\$data['$field']) && \$data['$field'] !== '') {";
            $lines[] = "            \$data['$field'] = \\Illuminate\\Support\\Facades\\Hash::make((string) \$data['$field']);";
            $lines[] = '        }';
            $lines[] = '';
        }

        $lines[] = '        return $data;';
        $lines[] = '    }';

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function renderDetailMethod(
        string $titleField,
        string $secondaryField,
        bool $includeDetail,
    ): string {
        if (!$includeDetail) {
            return '';
        }

        return str_replace(
            [
                '{{ title_field }}',
                '{{ title_label }}',
                '{{ title_detail_entry }}',
                '{{ secondary_detail_entry }}',
            ],
            [
                $titleField,
                $this->fieldLabel($titleField),
                $this->primaryDetailEntry($titleField),
                $this->secondaryDetailEntry($secondaryField),
            ],
            $this->stubContents('resource-detail-method.stub'),
        );
    }

    private function primaryDetailEntry(string $titleField): string
    {
        if ($titleField === 'id' || $this->usesPasswordField($titleField)) {
            return '';
        }

        return implode(PHP_EOL, [
            "            TextEntry::make('$titleField')",
            "                ->label('" . $this->fieldLabel($titleField) . "'),",
        ]) . PHP_EOL;
    }

    private function secondaryDetailEntry(string $secondaryField): string
    {
        if ($secondaryField === '' || $this->usesPasswordField($secondaryField)) {
            return '';
        }

        $label = str($secondaryField)->headline()->value();

        return implode(PHP_EOL, [
            "            TextEntry::make('$secondaryField')",
            "                ->label('$label'),",
        ]) . PHP_EOL;
    }

    private function relativePath(string $path): string
    {
        $basePath = rtrim(base_path(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        return str_starts_with($path, $basePath)
            ? substr($path, strlen($basePath))
            : $path;
    }

    private function fieldLabel(string $field): string
    {
        return $field === 'id'
            ? 'ID'
            : str($field)->headline()->toString();
    }

    private function stubContents(string $stub): string
    {
        return (string) file_get_contents(dirname(__DIR__, 4) . "/stubs/$stub");
    }
}
