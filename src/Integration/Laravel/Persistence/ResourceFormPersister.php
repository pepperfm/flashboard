<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Integration\Laravel\Persistence;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Pepperfm\Flashboard\Contracts\Forms\FieldRenderer;
use Pepperfm\Flashboard\Contracts\Forms\FormContract;
use Pepperfm\Flashboard\Contracts\Resources\Resource;
use Pepperfm\Flashboard\Core\Extensions\ExtensionRegistry;
use Pepperfm\Flashboard\Core\Forms\Builders\Form;
use Pepperfm\Flashboard\Core\Forms\Fields\BelongsTo;
use Pepperfm\Flashboard\Core\Forms\Fields\BelongsToMany;
use Pepperfm\Flashboard\Core\Forms\Fields\Field;
use Pepperfm\Flashboard\Core\Forms\Fields\FileUpload;
use Pepperfm\Flashboard\Core\Forms\Relations\BelongsToManyRelationMetadata;
use Pepperfm\Flashboard\Core\Forms\Relations\BelongsToManyRelationMetadataResolver;
use Pepperfm\Flashboard\Core\Forms\Relations\BelongsToRelationMetadataResolver;
use Pepperfm\Flashboard\Core\Hooks\RuntimeHookDispatcher;
use Pepperfm\Flashboard\Core\Registry\ResourceRegistry;
use Pepperfm\Flashboard\Core\Authorization\Visibility\ScreenAccessResolver;
use Pepperfm\Flashboard\Integration\Laravel\Auth\PolicyBridge;
use Pepperfm\Flashboard\Integration\Laravel\Relations\RelationOptionAccess;
use Pepperfm\Flashboard\Support\PanelText;

#[Singleton]
final readonly class ResourceFormPersister
{
    private const string REDACTED_VALUE = '[redacted]';

    private const string SYNC_FIELD_KEY = 'field_key';

    private const string SYNC_IDS = 'ids';

    private const string SYNC_RELATIONSHIP = 'relationship';

    private const string SYNC_METADATA = 'metadata';

    private const string SYNC_MODIFIER = 'modifier';

    private RelationSelectionValidator $selectionValidator;

    public function __construct(
        private RuntimeHookDispatcher $runtimeHookDispatcher,
        private ?ResourceRegistry $resourceRegistry = null,
        ?ExtensionRegistry $extensionRegistry = null,
        ?RelationOptionAccess $relationOptionAccess = null,
    ) {
        $access = $relationOptionAccess ?? new RelationOptionAccess(
            $extensionRegistry ?? new ExtensionRegistry(),
            new ScreenAccessResolver(new PolicyBridge()),
        );
        $this->selectionValidator = new RelationSelectionValidator($access);
    }

    /**
     * @param class-string<resource> $resourceClass
     */
    public function create(string $resourceClass, array $payload, ?Authenticatable $user = null): Model
    {
        $form = $resourceClass::form(Form::make());
        $fields = $form->fieldSchema();

        $this->runtimeHookDispatcher->dispatch($resourceClass, 'resource.create.before', [
            'payload' => $this->safeHookPayload($payload, $fields),
        ]);

        $payload = $this->withoutEmptyPasswordFields($payload, $fields);
        $payload = $this->withoutPasswordConfirmationFields($payload, $fields);
        $payload = $this->normalizeBelongsToFieldData($resourceClass, $payload, $fields);
        $payload = $this->normalizeBelongsToManyFieldData($payload, $fields);
        $data = $form->mutateData($payload);
        $data = $resourceClass::mutateFormDataBeforeSave($data, null);
        $this->validateBelongsToSelections($resourceClass, $form, $data, $fields, $user);
        [$data, $belongsToManySyncs] = $this->extractBelongsToManySyncs(
            $resourceClass,
            $form,
            $data,
            $fields,
            $user,
        );
        $data = $this->normalizeFileFieldData($data, $fields, isUpdate: false);
        $modelClass = $resourceClass::model();
        $record = new $modelClass();

        return $record->getConnection()->transaction(function () use ($record, $data, $belongsToManySyncs, $form, $resourceClass, $fields, $user): Model {
            $record->forceFill($data);
            $record->save();

            $this->syncBelongsToManyRelations($record, $belongsToManySyncs, $user);

            $form->runAfterSave($record, $data);
            $resourceClass::afterSave($record, $data);
            $this->runtimeHookDispatcher->dispatch($resourceClass, 'resource.create.after', [
                'payload' => $this->safeHookPayload($data, $fields),
                'record' => $this->safeHookRecord($record, $fields),
            ]);

            return $record;
        });
    }

    /**
     * @param class-string<resource> $resourceClass
     */
    public function update(string $resourceClass, Model $record, array $payload, ?Authenticatable $user = null): Model
    {
        $form = $resourceClass::form(Form::make());
        $fields = $form->fieldSchema();

        $this->runtimeHookDispatcher->dispatch($resourceClass, 'resource.update.before', [
            'payload' => $this->safeHookPayload($payload, $fields),
            'record' => $this->safeHookRecord($record, $fields),
        ]);

        $payload = $this->withoutEmptyPasswordFields($payload, $fields);
        $payload = $this->withoutPasswordConfirmationFields($payload, $fields);
        $payload = $this->normalizeBelongsToFieldData($resourceClass, $payload, $fields);
        $payload = $this->normalizeBelongsToManyFieldData($payload, $fields);
        $data = $form->mutateData($payload, $record);
        $data = $resourceClass::mutateFormDataBeforeSave($data, $record);
        $this->validateBelongsToSelections($resourceClass, $form, $data, $fields, $user);
        [$data, $belongsToManySyncs] = $this->extractBelongsToManySyncs(
            $resourceClass,
            $form,
            $data,
            $fields,
            $user,
        );
        $data = $this->normalizeFileFieldData($data, $fields, isUpdate: true);

        return $record->getConnection()->transaction(function () use ($record, $data, $belongsToManySyncs, $form, $resourceClass, $fields, $user): Model {
            $record->forceFill($data);
            $record->save();

            $this->syncBelongsToManyRelations($record, $belongsToManySyncs, $user);

            $form->runAfterSave($record, $data);
            $resourceClass::afterSave($record, $data);
            $this->runtimeHookDispatcher->dispatch($resourceClass, 'resource.update.after', [
                'payload' => $this->safeHookPayload($data, $fields),
                'record' => $this->safeHookRecord($record, $fields),
            ]);

            return $record;
        });
    }

    /**
     * @param class-string<resource> $resourceClass
     */
    public function delete(string $resourceClass, Model $record): void
    {
        $recordKey = $record->getKey();

        $this->runtimeHookDispatcher->dispatch($resourceClass, 'resource.delete.before', [
            'record_key' => $recordKey,
        ]);

        $record->delete();

        $this->runtimeHookDispatcher->dispatch($resourceClass, 'resource.delete.after', [
            'record_key' => $recordKey,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, mixed>
     */
    private function withoutEmptyPasswordFields(array $payload, array $fields): array
    {
        foreach ($fields as $field) {
            if (!$this->isPasswordField($field)) {
                continue;
            }

            $key = trim((string) Arr::get($field, 'key', ''));

            if ($key === '' || !array_key_exists($key, $payload)) {
                continue;
            }

            if ($payload[$key] === null || $payload[$key] === '') {
                unset($payload[$key]);
            }
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, mixed>
     */
    private function withoutPasswordConfirmationFields(array $payload, array $fields): array
    {
        foreach ($fields as $field) {
            if (!$this->isPasswordField($field)) {
                continue;
            }

            $key = trim((string) Arr::get($field, 'key', ''));

            if ($key === '') {
                continue;
            }

            unset($payload[$key . '_confirmation']);

            if (str_ends_with($key, '_confirmation')) {
                unset($payload[$key]);
            }
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $data
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, mixed>
     */
    private function normalizeFileFieldData(array $data, array $fields, bool $isUpdate): array
    {
        foreach ($fields as $field) {
            if (!$this->isFileField($field)) {
                continue;
            }

            $key = trim((string) Arr::get($field, 'key', ''));

            if ($key === '') {
                continue;
            }

            $removeKey = $key . FileUpload::REMOVE_REQUEST_SUFFIX;
            $shouldRemove = $this->isTruthyRemoveValue(Arr::get($data, $removeKey, false));
            unset($data[$removeKey]);

            if (!array_key_exists($key, $data)) {
                if ($shouldRemove) {
                    $data[$key] = $this->removedFileFieldValue($field);
                }

                continue;
            }

            if ($this->containsUploadedFile($data[$key])) {
                if ((bool) Arr::get($field, FileUpload::ATTRIBUTE_STORE_FILES, false)) {
                    $data[$key] = $this->storeUploadedFileValue($data[$key], $field);
                    continue;
                }

                unset($data[$key]);
                continue;
            }

            if ($shouldRemove) {
                $data[$key] = $this->removedFileFieldValue($field);
                continue;
            }

            if ($this->isEmptyFileFieldValue($data[$key]) && $isUpdate) {
                unset($data[$key]);
            }
        }

        return $data;
    }

    /**
     * @param class-string<resource> $resourceClass
     * @param array<string, mixed> $payload
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, mixed>
     */
    private function normalizeBelongsToFieldData(string $resourceClass, array $payload, array $fields): array
    {
        $resolver = new BelongsToRelationMetadataResolver($this->resourceRegistry);

        foreach ($fields as $field) {
            if (!$this->isBelongsToField($field)) {
                continue;
            }

            $key = trim((string) Arr::get($field, 'key', ''));
            if ($key === '' || !array_key_exists($key, $payload)) {
                continue;
            }
            if ($payload[$key] === '') {
                $payload[$key] = null;
            }

            $metadata = $resolver->resolve($resourceClass, $field);
            $foreignKey = trim($metadata->foreignKey);
            if ($foreignKey === '' || $foreignKey === $key) {
                continue;
            }

            $payload[$foreignKey] = $payload[$key];
            unset($payload[$key]);
        }

        return $payload;
    }

    /**
     * @param class-string<resource> $resourceClass
     * @param array<string, mixed> $data
     * @param list<array<string, mixed>> $fields
     */
    private function validateBelongsToSelections(
        string $resourceClass,
        FormContract $form,
        array $data,
        array $fields,
        ?Authenticatable $user,
    ): void {
        $resolver = new BelongsToRelationMetadataResolver($this->resourceRegistry);
        $modifiers = $this->relationQueryModifiers($form);
        $validator = $this->selectionValidator;

        foreach ($fields as $field) {
            if (!$this->isBelongsToField($field)) {
                continue;
            }

            $metadata = $resolver->resolve($resourceClass, $field);
            if (!array_key_exists($metadata->foreignKey, $data)) {
                continue;
            }

            $validator->validateSingle(
                $metadata,
                $data[$metadata->foreignKey],
                $modifiers[$metadata->fieldKey] ?? null,
                $user,
            );
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, mixed>
     */
    private function normalizeBelongsToManyFieldData(array $payload, array $fields): array
    {
        foreach ($fields as $field) {
            if (!$this->isBelongsToManyField($field)) {
                continue;
            }

            $key = trim((string) Arr::get($field, 'key', ''));
            if ($key === '' || !array_key_exists($key, $payload)) {
                continue;
            }

            $payload[$key] = $this->normalizeBelongsToManyValues(
                $payload[$key],
                $key,
                $this->positiveIntegerFieldValue($field, BelongsToMany::ATTRIBUTE_MAX_ITEMS),
            );
        }

        return $payload;
    }

    /**
     * @param class-string<resource> $resourceClass
     * @param array<string, mixed> $data
     * @param list<array<string, mixed>> $fields
     *
     * @return array{0: array<string, mixed>, 1: list<array{field_key: string, relationship: string, ids: list<bool|int|string>, metadata: BelongsToManyRelationMetadata, modifier: \Closure|null}>}
     */
    private function extractBelongsToManySyncs(
        string $resourceClass,
        FormContract $form,
        array $data,
        array $fields,
        ?Authenticatable $user,
    ): array {
        $syncs = [];
        $queryModifiers = $this->relationQueryModifiers($form);
        $resolver = new BelongsToManyRelationMetadataResolver($this->resourceRegistry);

        foreach ($fields as $field) {
            if (!$this->isBelongsToManyField($field)) {
                continue;
            }

            $key = trim((string) Arr::get($field, 'key', ''));
            if ($key === '' || !array_key_exists($key, $data)) {
                continue;
            }

            $metadata = $resolver->resolve($resourceClass, $field);
            $values = $this->normalizeBelongsToManyValues($data[$key], $key, $metadata->maxItems);
            unset($data[$key]);

            $syncs[] = [
                self::SYNC_FIELD_KEY => $key,
                self::SYNC_RELATIONSHIP => $metadata->relationship,
                self::SYNC_METADATA => $metadata,
                self::SYNC_MODIFIER => $queryModifiers[$key] ?? null,
                self::SYNC_IDS => $this->selectionValidator->authorizedIds(
                    $metadata,
                    $values,
                    $queryModifiers[$key] ?? null,
                    $user,
                ),
            ];
        }

        return [$data, $syncs];
    }

    /**
     * @return list<bool|int|string>
     */
    private function normalizeBelongsToManyValues(mixed $value, string $fieldKey, ?int $maxItems): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $values = is_array($value) ? $value : [$value];
        $normalized = [];

        foreach ($values as $item) {
            if ($item === null || $item === '') {
                continue;
            }
            if (!is_scalar($item) && !$item instanceof \Stringable) {
                throw ValidationException::withMessages([
                    $fieldKey => [PanelText::get('invalid_records')],
                ]);
            }

            $isIntItem = is_int($item) ? $item : (string) $item;
            $normalizedValue = is_bool($item) ? $item : $isIntItem;
            $normalized[(string) $normalizedValue] = $normalizedValue;
        }

        if ($maxItems !== null && count($normalized) > $maxItems) {
            throw ValidationException::withMessages([
                $fieldKey => [str_replace(':max', (string) $maxItems, PanelText::get('selection_limit'))],
            ]);
        }

        return array_values($normalized);
    }

    /**
     * @param list<array{field_key: string, relationship: string, ids: list<bool|int|string>, metadata: BelongsToManyRelationMetadata, modifier: \Closure|null}> $syncs
     */
    private function syncBelongsToManyRelations(Model $record, array $syncs, ?Authenticatable $user): void
    {
        foreach ($syncs as $sync) {
            if (!method_exists($record, $sync[self::SYNC_RELATIONSHIP])) {
                throw ValidationException::withMessages([
                    $sync[self::SYNC_FIELD_KEY] => [PanelText::get('invalid_relation')],
                ]);
            }

            $relation = $record->{$sync[self::SYNC_RELATIONSHIP]}();
            if (!$relation instanceof \Illuminate\Database\Eloquent\Relations\BelongsToMany) {
                throw ValidationException::withMessages([
                    $sync[self::SYNC_FIELD_KEY] => [PanelText::get('invalid_relation')],
                ]);
            }

            // A filtered-out or denied membership is absent from the editable
            // selection. Never detach it as a side effect of submitting the form.
            $current = $relation->allRelatedIds()->all();
            $visible = $this->selectionValidator->visibleIds(
                $sync[self::SYNC_METADATA],
                $current,
                $sync[self::SYNC_MODIFIER],
                $user,
            );
            $detach = array_diff($visible, $sync[self::SYNC_IDS]);
            if ($detach !== []) {
                $relation->detach(array_values($detach));
            }

            $relation->syncWithoutDetaching($sync[self::SYNC_IDS]);
        }
    }

    /**
     * @return array<string, \Closure>
     */
    private function relationQueryModifiers(FormContract $form): array
    {
        if (!$form instanceof Form) {
            return [];
        }

        $modifiers = [];

        foreach ($form->fieldNodes() as $field) {
            if ((!$field instanceof BelongsToMany && !$field instanceof BelongsTo) || $field->queryModifier() === null) {
                continue;
            }

            $modifiers[$field->key()] = $field->queryModifier();
        }

        return $modifiers;
    }

    /**
     * @param array<string, mixed> $field
     */
    private function isPasswordField(array $field): bool
    {
        $type = (string) Arr::get($field, Field::ATTRIBUTE_TYPE, '');
        $inputType = (string) Arr::get($field, Field::ATTRIBUTE_INPUT_TYPE, '');

        return $type === Field::TYPE_PASSWORD || $inputType === 'password';
    }

    /**
     * @param array<string, mixed> $field
     */
    private function isFileField(array $field): bool
    {
        $type = (string) Arr::get($field, Field::ATTRIBUTE_TYPE, '');
        $inputType = (string) Arr::get($field, Field::ATTRIBUTE_INPUT_TYPE, '');
        $renderer = (string) Arr::get($field, Field::ATTRIBUTE_RENDERER, '');

        return $type === Field::TYPE_FILE
            || $inputType === 'file'
            || $renderer === FieldRenderer::FileUpload->value;
    }

    /**
     * @param array<string, mixed> $field
     */
    private function isBelongsToField(array $field): bool
    {
        $type = (string) Arr::get($field, Field::ATTRIBUTE_TYPE, '');
        $renderer = (string) Arr::get($field, Field::ATTRIBUTE_RENDERER, '');

        return $type === Field::TYPE_BELONGS_TO
            || $renderer === FieldRenderer::RelationSelect->value
            || (
                $type !== Field::TYPE_BELONGS_TO_MANY
                && $renderer !== FieldRenderer::RelationMultiSelect->value
                && Arr::has($field, BelongsTo::ATTRIBUTE_RELATIONSHIP)
            );
    }

    /**
     * @param array<string, mixed> $field
     */
    private function isBelongsToManyField(array $field): bool
    {
        $type = (string) Arr::get($field, Field::ATTRIBUTE_TYPE, '');
        $renderer = (string) Arr::get($field, Field::ATTRIBUTE_RENDERER, '');

        return $type === Field::TYPE_BELONGS_TO_MANY
            || $renderer === FieldRenderer::RelationMultiSelect->value;
    }

    /**
     * @param array<string, mixed> $field
     */
    private function positiveIntegerFieldValue(array $field, string $key): ?int
    {
        $value = Arr::get($field, $key);

        return is_int($value) && $value > 0 ? $value : null;
    }

    private function isEmptyFileFieldValue(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    private function isTruthyRemoveValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value === 1;
        }
        if (is_string($value)) {
            return in_array(strtolower($value), ['1', 'true', 'on', 'yes'], true);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $field
     */
    private function removedFileFieldValue(array $field): mixed
    {
        return Arr::get($field, FileUpload::ATTRIBUTE_MULTIPLE, false) ? [] : null;
    }

    private function containsUploadedFile(mixed $value): bool
    {
        if ($value instanceof UploadedFile) {
            return true;
        }
        if (!is_array($value)) {
            return false;
        }

        return array_any($value, fn($item) => $this->containsUploadedFile($item));
    }

    /**
     * @param array<string, mixed> $field
     */
    private function storeUploadedFileValue(mixed $value, array $field): mixed
    {
        if ($value instanceof UploadedFile) {
            return $this->storeUploadedFile($value, $field);
        }
        if (!is_array($value)) {
            return $value;
        }

        $stored = [];

        foreach ($value as $item) {
            if ($item instanceof UploadedFile) {
                $stored[] = $this->storeUploadedFile($item, $field);
            }
        }

        return $stored;
    }

    /**
     * @param array<string, mixed> $field
     */
    private function storeUploadedFile(UploadedFile $file, array $field): string
    {
        $key = trim((string) Arr::get($field, 'key', ''));
        $directory = trim((string) Arr::get($field, FileUpload::ATTRIBUTE_DIRECTORY, $key));
        $disk = Arr::get($field, FileUpload::ATTRIBUTE_DISK);
        $options = [];

        if (is_string($disk) && $disk !== '') {
            $options['disk'] = $disk;
        }

        try {
            $path = $file->store($directory, $options);

            if ($path === false) {
                throw new \RuntimeException('Uploaded file could not be stored.');
            }

            return $path;
        } catch (\Throwable $e) {
            logger()->warning('Flashboard file upload storage failed.', [
                'field' => $key,
                'exception' => $e::class,
            ]);

            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, mixed>
     */
    private function safeHookPayload(array $payload, array $fields): array
    {
        foreach ($fields as $field) {
            $key = trim((string) Arr::get($field, 'key', ''));

            if ($key === '') {
                continue;
            }
            if ($this->isPasswordField($field)) {
                $payload = $this->redactPasswordPayloadKeys($payload, $key);
                continue;
            }
            if (!array_key_exists($key, $payload)) {
                continue;
            }
            if (!$this->isFileField($field)) {
                continue;
            }
            if ($this->containsUploadedFile($payload[$key])) {
                $payload[$key] = $this->safeUploadedFilePayload($payload[$key]);
                continue;
            }
            if (!$this->isEmptyFileFieldValue($payload[$key])) {
                $payload[$key] = $this->safeStoredFilePayload($payload[$key]);
            }
        }

        return $payload;
    }

    /**
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, mixed>
     */
    private function safeHookRecord(Model $record, array $fields): array
    {
        return $this->safeHookPayload($record->attributesToArray(), $fields);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function redactPasswordPayloadKeys(array $payload, string $key): array
    {
        if (array_key_exists($key, $payload)) {
            $payload[$key] = $this->redactedPasswordValue($payload[$key]);
        }

        $confirmationKey = $key . '_confirmation';
        if (array_key_exists($confirmationKey, $payload)) {
            $payload[$confirmationKey] = $this->redactedPasswordValue($payload[$confirmationKey]);
        }

        return $payload;
    }

    private function redactedPasswordValue(mixed $value): mixed
    {
        return $value === null || $value === '' ? $value : self::REDACTED_VALUE;
    }

    private function safeUploadedFilePayload(mixed $value): mixed
    {
        if ($value instanceof UploadedFile) {
            return [
                'uploaded' => true,
                'mime_type' => $value->getClientMimeType(),
                'size' => $value->getSize(),
            ];
        }

        if (!is_array($value)) {
            return $value;
        }

        return array_map(fn(mixed $item): mixed => $this->safeUploadedFilePayload($item), $value);
    }

    /**
     * @return array{stored: true, count?: int}
     */
    private function safeStoredFilePayload(mixed $value): array
    {
        if (is_array($value) && array_is_list($value)) {
            return [
                'stored' => true,
                'count' => count($value),
            ];
        }

        return ['stored' => true];
    }
}
