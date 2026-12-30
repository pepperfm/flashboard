<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Core\Relations;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Model;
use Pepperfm\Flashboard\Contracts\Resources\Resource;
use Pepperfm\Flashboard\Contracts\Resources\Relations\RelationDefinitionContract;

#[Singleton]
final class RelationPayloadFactory
{
    /**
     * @param class-string<resource> $resourceClass
     *
     * @return list<array<string, mixed>>
     */
    public function make(string $resourceClass, ?Model $record = null): array
    {
        return array_values(array_map(
            fn(RelationDefinitionContract $relation): array => array_merge(
                $relation->toArray(),
                [
                    'records' => $this->relationRecords($relation, $record),
                    'empty_state' => self::emptyState(),
                ],
            ),
            array_values(array_filter(
                $resourceClass::relations(),
                fn(RelationDefinitionContract $relation): bool => $this->isLegacyRelation($relation),
            )),
        ));
    }

    /** @return array{title: string, description: string} */
    public static function emptyState(): array
    {
        if (app()->bound('translator')) {
            $state = trans('flashboard::relations.empty');
            if (is_array($state)) {
                return $state;
            }
        }

        return (require dirname(__DIR__, 3) . '/resources/lang/en/relations.php')['empty'];
    }

    private function isLegacyRelation(RelationDefinitionContract $relation): bool
    {
        $definition = $relation->toArray();
        $type = (string) ($definition['type'] ?? RelationDefinition::TYPE);

        return !in_array($type, [HasOne::TYPE, HasMany::TYPE], true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function relationRecords(RelationDefinitionContract $relation, ?Model $record): array
    {
        if ($record === null) {
            return [];
        }

        $definition = $relation->toArray();
        $key = (string) ($definition['relationship'] ?? $definition['key'] ?? '');
        if ($key === '' || !method_exists($record, $key)) {
            return [];
        }

        $related = $record->{$key}()->limit(10)->get();
        $titleAttribute = (string) ($definition['title_attribute'] ?? 'name');
        $recordKeyName = (string) ($definition['record_key_name'] ?? 'id');

        return array_values(array_map(
            static fn(Model $item): array => [
                'key' => $item->getAttribute($recordKeyName),
                'title' => $item->getAttribute($titleAttribute),
            ],
            $related->all(),
        ));
    }
}
