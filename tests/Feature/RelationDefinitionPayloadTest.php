<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Feature;

use Pepperfm\Flashboard\Core\Relations\HasMany;
use Pepperfm\Flashboard\Core\Relations\HasOne;
use Pepperfm\Flashboard\Core\Relations\RelationDefinition;
use Pepperfm\Flashboard\Tests\Fixtures\Models\BelongsToCategory;
use Pepperfm\Flashboard\Tests\Fixtures\Resources\BelongsToCategoryResource;
use Pepperfm\Flashboard\Tests\TestCase;

final class RelationDefinitionPayloadTest extends TestCase
{
    public function test_has_one_accepts_key_label_and_relationship(): void
    {
        $payload = HasOne::make('primary_profile', 'Primary profile', 'profile')
            ->resource(BelongsToCategoryResource::class)
            ->model(BelongsToCategory::class)
            ->localKey('uuid')
            ->foreignKey('user_uuid')
            ->recordKeyName('uuid')
            ->titleAttribute('display_name')
            ->searchable(['display_name', 'email'])
            ->attachable()
            ->detachable()
            ->replaceable()
            ->showOnEdit()
            ->toArray();

        $this->assertSame('has_one', $payload['type']);
        $this->assertSame('primary_profile', $payload['key']);
        $this->assertSame('Primary profile', $payload['label']);
        $this->assertSame('profile', $payload['relationship']);
        $this->assertSame(BelongsToCategoryResource::class, $payload['related_resource']);
        $this->assertSame(BelongsToCategory::class, $payload['related_model']);
        $this->assertSame('uuid', $payload['local_key']);
        $this->assertSame('user_uuid', $payload['foreign_key']);
        $this->assertSame('uuid', $payload['record_key_name']);
        $this->assertSame('display_name', $payload['title_attribute']);
        $this->assertSame(['display_name', 'email'], $payload['search_columns']);
        $this->assertTrue($payload['attachable']);
        $this->assertTrue($payload['detachable']);
        $this->assertTrue($payload['replaceable']);
        $this->assertFalse($payload['syncable']);
        $this->assertTrue($payload['show_on_detail']);
        $this->assertTrue($payload['show_on_edit']);
    }

    public function test_has_many_accepts_overrides_and_sync_flags(): void
    {
        $payload = HasMany::make('recent_orders', 'Recent orders', 'orders')
            ->perPage(25)
            ->searchable('number')
            ->readOnly(false)
            ->attachable()
            ->detachable()
            ->syncable()
            ->toArray();

        $this->assertSame('has_many', $payload['type']);
        $this->assertSame('recent_orders', $payload['key']);
        $this->assertSame('Recent orders', $payload['label']);
        $this->assertSame('orders', $payload['relationship']);
        $this->assertSame(['number'], $payload['search_columns']);
        $this->assertSame(25, $payload['per_page']);
        $this->assertTrue($payload['attachable']);
        $this->assertTrue($payload['detachable']);
        $this->assertFalse($payload['replaceable']);
        $this->assertTrue($payload['syncable']);
    }

    public function test_relation_query_modifiers_are_server_only(): void
    {
        $definition = HasMany::make('items', 'Items')
            ->modifyQueryUsing(static fn(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder => $query);
        $payload = $definition->toArray();

        $this->assertInstanceOf(\Closure::class, $definition->recordsQueryModifier());
        $this->assertInstanceOf(\Closure::class, $definition->attachOptionsQueryModifier());
        $this->assertArrayNotHasKey('modify_query_using', $payload);
        $this->assertArrayNotHasKey('records_query_modifier', $payload);
        $this->assertArrayNotHasKey('attach_options_query_modifier', $payload);
    }

    public function test_relationship_defaults_to_relation_key(): void
    {
        $this->assertSame('profile', HasOne::make('profile')->toArray()['relationship']);
        $this->assertSame('orders', HasMany::make('orders')->toArray()['relationship']);
    }

    public function test_legacy_relation_definition_stays_backward_compatible(): void
    {
        $payload = RelationDefinition::make('items', 'Items', 'orderItems')
            ->titleAttribute('name')
            ->recordKeyName('uuid')
            ->visible(false)
            ->toArray();

        $this->assertSame('relation', $payload['type']);
        $this->assertSame('items', $payload['key']);
        $this->assertSame('Items', $payload['label']);
        $this->assertSame('orderItems', $payload['relationship']);
        $this->assertSame('name', $payload['title_attribute']);
        $this->assertSame('uuid', $payload['record_key_name']);
        $this->assertFalse($payload['visible']);
    }
}
