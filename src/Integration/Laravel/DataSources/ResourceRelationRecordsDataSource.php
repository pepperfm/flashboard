<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Integration\Laravel\DataSources;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Pepperfm\Flashboard\Contracts\Resources\Relations\RelationDefinitionContract;
use Pepperfm\Flashboard\Contracts\Resources\Resource;
use Pepperfm\Flashboard\Core\Authorization\Visibility\ScreenAccessResolver;
use Pepperfm\Flashboard\Core\Extensions\ExtensionRegistry;
use Pepperfm\Flashboard\Core\Registry\ResourceRegistry;
use Pepperfm\Flashboard\Core\Relations\HasMany;
use Pepperfm\Flashboard\Core\Relations\HasOne;
use Pepperfm\Flashboard\Core\Relations\RelationManagerDefinition;
use Pepperfm\Flashboard\Core\Relations\RelationPayloadFactory;
use Pepperfm\Flashboard\Core\Resources\ResourceSurfaceResolver;
use Pepperfm\Flashboard\Integration\Laravel\Auth\PanelAuthenticator;
use Pepperfm\Flashboard\Integration\Laravel\Relations\RelationManagerMetadata;
use Pepperfm\Flashboard\Integration\Laravel\Relations\RelationManagerMetadataResolver;
use Pepperfm\Flashboard\Integration\Laravel\Relations\RelationQueryModifier;
use Pepperfm\Flashboard\Support\PanelText;

#[Singleton]
final readonly class ResourceRelationRecordsDataSource
{
    private const int MAX_PER_PAGE = 100;

    public function __construct(
        private PanelAuthenticator $authenticator,
        private ScreenAccessResolver $screenAccessResolver,
        private ExtensionRegistry $extensionRegistry,
        private ResourceRegistry $resourceRegistry,
        private ResourceSurfaceResolver $resourceSurfaceResolver,
    ) {
    }

    /**
     * @param class-string<resource> $resourceClass
     *
     * @return list<array<string, mixed>>
     */
    public function initialPayloads(
        string $resourceClass,
        ?Model $record,
        ?\Illuminate\Contracts\Auth\Authenticatable $user,
        string $placement = 'detail',
    ): array {
        if ($record === null) {
            return [];
        }

        $payloads = [];

        foreach ($resourceClass::relations() as $relation) {
            $definition = $relation->toArray();
            if (!$this->isRelationManager($definition) || !$this->isVisibleOnPlacement($definition, $placement)) {
                continue;
            }
            if (!$this->screenAccessResolver->canViewRelation($resourceClass, (string) Arr::get($definition, 'key', ''), $user)) {
                continue;
            }

            $payloads[] = $this->payload($resourceClass, $record, $relation, $definition, $user, 1);
        }

        return $payloads;
    }

    /**
     * @param class-string<resource> $resourceClass
     *
     * @return array<string, mixed>
     */
    public function resolve(string $resourceClass, Model $record, string $relationKey, \Illuminate\Http\Request $request): array
    {
        $relation = $this->findRelationManager($resourceClass, $relationKey);
        if ($relation === null) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException();
        }
        $definition = $relation->toArray();

        $user = $this->authenticator->user();
        if (!$this->screenAccessResolver->canViewRelation($resourceClass, $relationKey, $user)) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException();
        }

        $page = max(1, (int) $request->query('page', '1'));

        return $this->payload($resourceClass, $record, $relation, $definition, $user, $page);
    }

    /**
     * @param class-string<resource> $resourceClass
     * @param array<string, mixed> $definition
     *
     * @return array<string, mixed>
     */
    private function payload(
        string $resourceClass,
        Model $record,
        RelationDefinitionContract $relation,
        array $definition,
        ?\Illuminate\Contracts\Auth\Authenticatable $user,
        int $page,
    ): array {
        $metadata = $this->metadataResolver()->resolve($resourceClass, $definition);
        $perPage = min(self::MAX_PER_PAGE, max(1, $metadata->perPage));
        $records = $this->records($metadata, $record, $relation, $user, $page, $perPage);
        $hasMore = count($records) > $perPage;
        $records = array_slice($records, 0, $perPage);

        return array_merge($definition, [
            'type' => $metadata->type,
            'relationship' => $metadata->relationship,
            'related_model' => $metadata->relatedModel,
            'related_resource' => $metadata->relatedResource,
            'local_key' => $metadata->localKey,
            'foreign_key' => $metadata->foreignKey,
            'record_key_name' => $metadata->recordKeyName,
            'title_attribute' => $metadata->titleAttribute,
            'search_columns' => $metadata->searchColumns,
            'per_page' => $metadata->perPage,
            'records_url' => $this->recordsUrl($resourceClass, $record, $metadata),
            'options_url' => $metadata->attachable ? $this->optionsUrl($resourceClass, $record, $metadata) : null,
            'actions' => $this->actions($resourceClass, $record, $metadata, $user),
            'records' => $records,
            'selected_record' => $metadata->type === HasOne::TYPE ? ($records[0] ?? null) : null,
            'selected_records' => $metadata->type === HasMany::TYPE ? $records : [],
            'pagination' => $metadata->type === HasMany::TYPE ? [
                'current_page' => $page,
                'per_page' => $perPage,
                'has_more' => $hasMore,
                'next_page' => $hasMore ? $page + 1 : null,
            ] : null,
            'empty_state' => RelationPayloadFactory::emptyState(),
            'read_only' => $metadata->readOnly,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function records(
        RelationManagerMetadata $metadata,
        Model $record,
        RelationDefinitionContract $relation,
        ?\Illuminate\Contracts\Auth\Authenticatable $user,
        int $page,
        int $perPage,
    ): array {
        $query = $this->relationQuery($metadata, $record, $relation);

        if ($metadata->type === HasOne::TYPE) {
            $relatedRecord = $query->first();

            return $relatedRecord instanceof Model
                ? array_values(array_filter([$this->recordPayload($metadata, $relatedRecord, $user)]))
                : [];
        }

        if ($metadata->timeline !== null) {
            $timeline = $metadata->timeline;
            if (!$timeline->canExpose($metadata, $query->getModel(), $timeline->dateAttribute, $user, $this->screenAccessResolver)) {
                return [];
            }

            $query->whereNotNull($query->getModel()->qualifyColumn($timeline->dateAttribute))
                ->reorder($query->getModel()->qualifyColumn($timeline->dateAttribute), 'desc')
                ->orderBy($query->getModel()->qualifyColumn($metadata->recordKeyName), 'desc');
        } else {
            $query->orderBy($metadata->orderColumn ?? $metadata->titleAttribute)->orderBy($metadata->recordKeyName);
        }

        return new AuthorizedOptionPage()->resolve(
            $query,
            $page,
            $perPage,
            fn(Model $item): ?array => $this->recordPayload($metadata, $item, $user),
            $metadata->relatedResource !== null && $metadata->relatedResource::policy() !== null,
        );
    }

    /**
     * @return Builder<Model>
     */
    private function relationQuery(
        RelationManagerMetadata $metadata,
        Model $record,
        RelationDefinitionContract $relation,
    ): Builder {
        $eloquentRelation = $record->{$metadata->relationship}();
        $query = $eloquentRelation->getQuery();

        if ($metadata->relatedResource !== null) {
            // Constrain related rows by the Resource's own query as well as by
            // the Eloquent relation; query extensions alone are insufficient.
            $related = $metadata->relatedResource;
            $visible = $this->extensionRegistry
                ->extendQuery($related, $related::query())
                ->select($metadata->relatedTable . '.' . $metadata->recordKeyName);
            $query->whereIn($metadata->relatedTable . '.' . $metadata->recordKeyName, $visible);
        }

        return RelationQueryModifier::apply(
            modifier: $this->recordsQueryModifier($relation),
            query: $query,
            context: "$metadata->key:records",
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function recordPayload(
        RelationManagerMetadata $metadata,
        Model $record,
        ?\Illuminate\Contracts\Auth\Authenticatable $user,
    ): ?array {
        // A relation can contain records that the current user cannot view.
        // Filter them server-side rather than relying on link visibility.
        if (
            $metadata->relatedResource !== null && (
                !$this->screenAccessResolver->canAccessResource($metadata->relatedResource, $user)
                || !$this->screenAccessResolver->canViewRecord($metadata->relatedResource, $user, $record)
            )
        ) {
            return null;
        }

        $key = $this->scalarValue(data_get($record, $metadata->recordKeyName));
        if ($key === null) {
            return null;
        }

        $canViewTitle = $metadata->relatedResource === null
            || $this->screenAccessResolver->canViewField($metadata->relatedResource, $metadata->titleAttribute, $user);

        $timeline = $metadata->timeline;
        if ($timeline !== null) {
            $canViewTitle = $timeline->canExpose($metadata, $record, $metadata->titleAttribute, $user, $this->screenAccessResolver);
        }

        $payload = [
            'key' => $key,
            'title' => $canViewTitle && $timeline === null
                ? (string) ($this->scalarValue(data_get($record, $metadata->titleAttribute)) ?? $key)
                : (string) $key,
            // The relation UI only needs key/title/links. Never send arbitrary model attributes.
            'attributes' => [],
            'links' => [
                'detail' => $this->detailUrl($metadata, $record, $user),
                'edit' => $timeline === null ? $this->editUrl($metadata, $record, $user) : null,
            ],
        ];

        if ($timeline !== null) {
            if (!$timeline->canExpose($metadata, $record, $timeline->dateAttribute, $user, $this->screenAccessResolver)) {
                return null;
            }

            $payload['title'] = $canViewTitle ? ($timeline->text($record, $metadata->titleAttribute, 512) ?? (string) $key) : (string) $key;
            $payload['date'] = $timeline->text($record, $timeline->dateAttribute, 128);
            $payload['description'] = $timeline->descriptionAttribute !== null
                && $timeline->canExpose($metadata, $record, $timeline->descriptionAttribute, $user, $this->screenAccessResolver)
                ? $timeline->text($record, $timeline->descriptionAttribute, 2048)
                : null;
        }

        $payload['actions'] = array_values(array_filter([
            $payload['links']['detail'] !== null ? [
                'key' => 'view',
                'label' => PanelText::get('view'),
                'icon' => 'i-lucide-eye',
                'method' => 'get',
                'url' => $payload['links']['detail'],
            ] : null,
            $payload['links']['edit'] !== null ? [
                'key' => 'edit',
                'label' => PanelText::get('edit'),
                'icon' => 'i-lucide-pencil',
                'method' => 'get',
                'url' => $payload['links']['edit'],
            ] : null,
        ]));

        return $payload;
    }

    private function detailUrl(
        RelationManagerMetadata $metadata,
        Model $record,
        ?\Illuminate\Contracts\Auth\Authenticatable $user,
    ): ?string {
        if (
            $metadata->relatedResource === null
            || !$this->resourceSurfaceResolver->hasDetailSurfaceForResource($metadata->relatedResource)
            || !$this->screenAccessResolver->canViewRecord($metadata->relatedResource, $user, $record)
        ) {
            return null;
        }

        return route(
            config('flashboard.route_name_prefix', 'flashboard.')
            . 'resources.' . $metadata->relatedResource::key() . '.detail',
            ['record' => $record->getKey()],
        );
    }

    private function editUrl(
        RelationManagerMetadata $metadata,
        Model $record,
        ?\Illuminate\Contracts\Auth\Authenticatable $user,
    ): ?string {
        if (
            $metadata->relatedResource === null
            || !$this->screenAccessResolver->canEditRecord($metadata->relatedResource, $user, $record)
        ) {
            return null;
        }

        return route(
            config('flashboard.route_name_prefix', 'flashboard.')
            . 'resources.' . $metadata->relatedResource::key() . '.edit',
            ['record' => $record->getKey()],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function actions(
        string $resourceClass,
        Model $record,
        RelationManagerMetadata $metadata,
        ?\Illuminate\Contracts\Auth\Authenticatable $user,
    ): array {
        $canCreateRelated = !$metadata->readOnly && $metadata->relatedResource !== null
            && $this->screenAccessResolver->canEditRecord($resourceClass, $user, $record)
            && $this->screenAccessResolver->canViewRelation($resourceClass, $metadata->key, $user)
            && $this->resourceSurfaceResolver->hasFormSurfaceForResource($metadata->relatedResource)
            && $this->screenAccessResolver->canCreateRecord($metadata->relatedResource, $user);

        return array_values(array_filter([
            $canCreateRelated ? [
                'key' => 'create',
                'label' => PanelText::get('create'),
                'icon' => 'i-lucide-plus',
                'method' => 'get',
                'url' => $this->createUrl($metadata, $resourceClass, $record),
                'visible' => true,
                'requires_confirmation' => false,
            ] : null,
            $metadata->attachable ? [
                'key' => 'attach',
                'label' => PanelText::get('attach'),
                'icon' => 'i-lucide-link',
                'method' => 'post',
                'url' => $this->mutationUrl($resourceClass, $record, $metadata, 'attach'),
                'visible' => true,
                'requires_confirmation' => false,
            ] : null,
            $metadata->detachable ? [
                'key' => 'detach',
                'label' => PanelText::get('detach'),
                'icon' => 'i-lucide-unlink',
                'method' => 'delete',
                'url' => $this->mutationUrl($resourceClass, $record, $metadata, 'detach'),
                'visible' => true,
                'requires_confirmation' => true,
            ] : null,
            $metadata->replaceable ? [
                'key' => 'replace',
                'label' => PanelText::get('replace'),
                'icon' => 'i-lucide-refresh-cw',
                'method' => 'patch',
                'url' => $this->mutationUrl($resourceClass, $record, $metadata, 'replace'),
                'visible' => true,
                'requires_confirmation' => true,
            ] : null,
            $metadata->syncable ? [
                'key' => 'sync',
                'label' => PanelText::get('sync'),
                'icon' => 'i-lucide-list-checks',
                'method' => 'patch',
                'url' => $this->mutationUrl($resourceClass, $record, $metadata, 'sync'),
                'visible' => true,
                'requires_confirmation' => true,
            ] : null,
        ]));
    }

    /**
     * @param RelationManagerMetadata $metadata
     * @param class-string<resource> $resourceClass
     * @param Model $record
     *
     * @return string
     */
    private function createUrl(RelationManagerMetadata $metadata, string $resourceClass, Model $record): string
    {
        if ($metadata->relatedResource === null) {
            throw new \InvalidArgumentException('Relation manager create requires related resource.');
        }

        return route(
            config('flashboard.route_name_prefix', 'flashboard.')
            . 'resources.' . $metadata->relatedResource::key() . '.create',
            [
                'parent_resource' => $resourceClass::key(),
                'parent_record' => $record->getKey(),
                'relation' => $metadata->key,
            ],
        );
    }

    /**
     * @param class-string<resource> $resourceClass
     */
    private function recordsUrl(string $resourceClass, Model $record, RelationManagerMetadata $metadata): string
    {
        return route(
            config('flashboard.route_name_prefix', 'flashboard.') . 'resources.' . $resourceClass::key() . '.relations.records',
            ['record' => $record->getKey(), 'relation' => $metadata->key],
        );
    }

    /**
     * @param class-string<resource> $resourceClass
     */
    private function optionsUrl(string $resourceClass, Model $record, RelationManagerMetadata $metadata): string
    {
        return route(
            config('flashboard.route_name_prefix', 'flashboard.') . 'resources.' . $resourceClass::key() . '.relations.attach-options',
            ['record' => $record->getKey(), 'relation' => $metadata->key],
        );
    }

    /**
     * @param class-string<resource> $resourceClass
     */
    private function mutationUrl(string $resourceClass, Model $record, RelationManagerMetadata $metadata, string $action): string
    {
        return route(
            config('flashboard.route_name_prefix', 'flashboard.') . 'resources.' . $resourceClass::key() . '.relations.' . $action,
            ['record' => $record->getKey(), 'relation' => $metadata->key],
        );
    }

    /**
     * @param class-string<resource> $resourceClass
     * @param string $relationKey
     *
     * @return RelationDefinitionContract|null
     */
    private function findRelationManager(string $resourceClass, string $relationKey): ?RelationDefinitionContract
    {
        foreach ($resourceClass::relations() as $relation) {
            $definition = $relation->toArray();
            if ((string) Arr::get($definition, 'key', '') !== $relationKey) {
                continue;
            }

            return $this->isRelationManager($definition) ? $relation : null;
        }

        return null;
    }

    private function recordsQueryModifier(RelationDefinitionContract $relation): ?\Closure
    {
        return $relation instanceof RelationManagerDefinition ? $relation->recordsQueryModifier() : null;
    }

    /**
     * @param array<string, mixed> $definition
     */
    private function isRelationManager(array $definition): bool
    {
        return in_array(
            (string) Arr::get($definition, RelationManagerDefinition::ATTRIBUTE_TYPE, ''),
            [HasOne::TYPE, HasMany::TYPE],
            true
        );
    }

    /**
     * @param array<string, mixed> $definition
     */
    private function isVisibleOnPlacement(array $definition, string $placement): bool
    {
        if ((bool) Arr::get($definition, RelationManagerDefinition::ATTRIBUTE_VISIBLE, true) === false) {
            return false;
        }
        if ($placement === 'edit') {
            return (bool) Arr::get($definition, RelationManagerDefinition::ATTRIBUTE_SHOW_ON_EDIT, false);
        }

        return (bool) Arr::get($definition, RelationManagerDefinition::ATTRIBUTE_SHOW_ON_DETAIL, true);
    }

    private function metadataResolver(): RelationManagerMetadataResolver
    {
        return new RelationManagerMetadataResolver($this->resourceRegistry);
    }

    private function scalarValue(mixed $value): bool|int|string|null
    {
        if (is_string($value) || is_int($value) || is_bool($value)) {
            return $value;
        }
        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        return null;
    }
}
