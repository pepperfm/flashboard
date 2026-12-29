<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Feature;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Database\Capsule\Manager as Capsule;
use Pepperfm\Flashboard\Contracts\Detail\DetailContract;
use Pepperfm\Flashboard\Contracts\Resources\Resource;
use Pepperfm\Flashboard\Contracts\Tables\TableContract;
use Pepperfm\Flashboard\Core\Authorization\Visibility\ScreenAccessResolver;
use Pepperfm\Flashboard\Core\Detail\Entries\TextEntry;
use Pepperfm\Flashboard\Core\Extensions\ExtensionRegistry;
use Pepperfm\Flashboard\Core\Hooks\RuntimeHookDispatcher;
use Pepperfm\Flashboard\Core\Resources\ResourceSurfaceResolver;
use Pepperfm\Flashboard\Core\Runtime\Assemblers\TablePayloadAssembler;
use Pepperfm\Flashboard\Core\Tables\Actions\DeleteAction;
use Pepperfm\Flashboard\Core\Tables\Actions\EditAction;
use Pepperfm\Flashboard\Core\Tables\Actions\TableAction;
use Pepperfm\Flashboard\Core\Tables\Columns\TextColumn;
use Pepperfm\Flashboard\Integration\Laravel\Auth\PanelAuthenticator;
use Pepperfm\Flashboard\Integration\Laravel\Auth\PolicyBridge;
use Pepperfm\Flashboard\Integration\Laravel\DataSources\ResourceListDataSource;
use Pepperfm\Flashboard\Tests\Fixtures\Models\BelongsToCategory;
use Pepperfm\Flashboard\Tests\Fixtures\Models\BelongsToProduct;
use Pepperfm\Flashboard\Tests\Fixtures\Models\LazyFilterOptionRecord;
use Pepperfm\Flashboard\Tests\Fixtures\Resources\LazyFilterOptionsResource;
use Pepperfm\Flashboard\Tests\Fixtures\Resources\VisibilityRestrictedListResource;
use Pepperfm\Flashboard\Tests\TestCase;

final class ResourceListDataSourceTest extends TestCase
{
    private Capsule $database;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('url', new class {
            public function route(string $name, array $parameters = [], bool $absolute = true): string
            {
                $suffix = $parameters === [] ? '' : '/' . implode('/', array_map('strval', $parameters));

                return '/' . ltrim($name . $suffix, '/');
            }
        });

        $this->database = new Capsule();
        $this->database->addConnection([
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $this->database->setAsGlobal();
        $this->database->bootEloquent();
        $this->database->schema()->create('lazy_filter_option_records', static function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->increments('id');
            $table->string('status');
            $table->string('status_label');
            $table->date('published_on')->nullable();
            $table->dateTime('reviewed_at')->nullable();
        });

        $records = [
            [
                'status' => 'draft',
                'published_on' => '2026-05-21',
                'reviewed_at' => '2026-05-20 09:00:00',
            ],
            [
                'status' => 'published',
                'published_on' => '2026-05-22',
                'reviewed_at' => '2026-05-22 15:30:00',
            ],
        ];

        foreach ($records as $record) {
            LazyFilterOptionRecord::query()->create([
                'status' => $record['status'],
                'status_label' => str($record['status'])->headline()->value(),
                'published_on' => $record['published_on'],
                'reviewed_at' => $record['reviewed_at'],
            ]);
        }
    }

    public function test_resource_list_page_size_is_bounded_even_with_untrusted_query_input(): void
    {
        $large = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', ['per_page' => '1000000']),
        );
        $this->assertSame(100, $large['pagination']['per_page']);

        $small = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', ['per_page' => '0']),
        );
        $this->assertSame(1, $small['pagination']['per_page']);
    }

    public function test_resource_lists_apply_global_search_to_searchable_columns(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'search' => 'publish',
            ]),
        );

        $this->assertSame('publish', $payload['search']);
        $this->assertCount(1, $payload['rows']);
        $this->assertSame('published', $payload['rows'][0]['attributes']['status']);
    }

    public function test_resource_lists_do_not_search_non_searchable_columns(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'search' => '2026-05-21',
            ]),
        );

        $this->assertSame('2026-05-21', $payload['search']);
        $this->assertCount(0, $payload['rows']);
    }

    public function test_resource_lists_treat_global_search_wildcards_as_literals(): void
    {
        LazyFilterOptionRecord::query()->create([
            'status' => '50%_discount',
            'status_label' => 'Discount status',
        ]);

        $percentPayload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'search' => '%',
            ]),
        );

        $this->assertSame('%', $percentPayload['search']);
        $this->assertCount(1, $percentPayload['rows']);
        $this->assertSame('50%_discount', $percentPayload['rows'][0]['attributes']['status']);

        $underscorePayload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'search' => '_',
            ]),
        );

        $this->assertSame('_', $underscorePayload['search']);
        $this->assertCount(1, $underscorePayload['rows']);
        $this->assertSame('50%_discount', $underscorePayload['rows'][0]['attributes']['status']);
    }

    public function test_resource_lists_do_not_search_hidden_searchable_columns(): void
    {
        $this->bindGateDenying('view-hidden');
        LazyFilterOptionRecord::query()
            ->where('status', 'draft')
            ->update(['status_label' => 'secret-only']);

        $payload = $this->dataSource()->resolve(
            VisibilityRestrictedListResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'search' => 'secret-only',
            ]),
        );

        $this->assertSame(['id', 'status'], array_column($payload['columns'], 'key'));
        $this->assertSame('secret-only', $payload['search']);
        $this->assertCount(0, $payload['rows']);
    }

    public function test_resource_lists_do_not_sort_hidden_sortable_columns(): void
    {
        $this->bindGateDenying('view-hidden');
        LazyFilterOptionRecord::query()
            ->where('status', 'draft')
            ->update(['status_label' => 'zzz-hidden']);
        LazyFilterOptionRecord::query()
            ->where('status', 'published')
            ->update(['status_label' => 'aaa-hidden']);

        $payload = $this->dataSource()->resolve(
            VisibilityRestrictedListResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'sort' => 'status_label',
                'direction' => 'asc',
            ]),
        );

        $this->assertSame(['id', 'status'], array_column($payload['columns'], 'key'));
        $this->assertSame('status_label', $payload['sort']);
        $this->assertSame('asc', $payload['direction']);
        $this->assertSame(
            [1, 2],
            array_map(static fn(array $row): int => (int) $row['id'], $payload['rows']),
        );
    }

    public function test_resource_lists_apply_sort_only_to_sortable_columns(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'sort' => 'status',
                'direction' => 'desc',
            ]),
        );

        $this->assertSame('status', $payload['sort']);
        $this->assertSame('desc', $payload['direction']);
        $this->assertSame(
            ['published', 'draft'],
            array_map(static fn(array $row): string => $row['attributes']['status'], $payload['rows']),
        );
    }

    public function test_resource_lists_ignore_undeclared_sort_columns(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'sort' => 'published_on',
                'direction' => 'desc',
            ]),
        );

        $this->assertSame('published_on', $payload['sort']);
        $this->assertSame('desc', $payload['direction']);
        $this->assertSame(
            ['draft', 'published'],
            array_map(static fn(array $row): string => $row['attributes']['status'], $payload['rows']),
        );
    }

    public function test_resource_lists_include_configured_row_actions_for_available_surfaces(): void
    {
        $payload = $this->dataSource()->resolve(
            $this->detailAwareResourceClass(),
            \Illuminate\Http\Request::create('/'),
        );

        $this->assertSame(['view', 'edit'], array_column($payload['rows'][0]['actions'], 'key'));
        $this->assertSame('get', $payload['rows'][0]['actions'][0]['method']);
        $this->assertSame('/flashboard.resources.detail_aware_records.detail/1', $payload['rows'][0]['actions'][0]['url']);
        $this->assertSame('/flashboard.resources.detail_aware_records.edit/1', $payload['rows'][0]['actions'][1]['url']);
    }

    public function test_record_actions_are_scoped_and_filtered_per_row(): void
    {
        $resourceClass = get_class(new class extends Resource {
            public static function model(): string
            {
                return LazyFilterOptionRecord::class;
            }

            public static function key(): string
            {
                return 'scoped_action_records';
            }

            public static function actions(): array
            {
                return [
                    EditAction::make(),
                    \Pepperfm\Flashboard\Core\Actions\Builders\Action::make('grant')
                        ->scope(\Pepperfm\Flashboard\Contracts\Actions\ActionScope::Record)
                        ->visibleWhen(static fn(array $context): bool => $context['model']?->getKey() === 1),
                    \Pepperfm\Flashboard\Core\Actions\Builders\Action::make('collection')
                        ->scope(\Pepperfm\Flashboard\Contracts\Actions\ActionScope::Collection),
                ];
            }
        });
        $payload = $this->dataSource()->resolve($resourceClass, \Illuminate\Http\Request::create('/'));

        $this->assertSame(['edit', 'grant'], array_column($payload['rows'][0]['actions'], 'key'));
        $this->assertSame(['edit'], array_column($payload['rows'][1]['actions'], 'key'));
        $this->assertSame('post', $payload['rows'][0]['actions'][1]['method']);
        $this->assertSame('/flashboard.resources.scoped_action_records.actions.record/1/grant', $payload['rows'][0]['actions'][1]['url']);
    }

    public function test_resource_lists_omit_row_actions_when_resource_actions_are_empty(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/'),
        );

        $this->assertSame([], $payload['rows'][0]['actions']);
        $this->assertNull($payload['rows'][0]['links']['detail']);
    }

    public function test_resource_lists_include_configured_delete_row_action_when_allowed(): void
    {
        $payload = $this->dataSource()->resolve(
            $this->deleteActionResourceClass(),
            \Illuminate\Http\Request::create('/'),
        );

        $this->assertSame(['edit', 'delete'], array_column($payload['rows'][0]['actions'], 'key'));
        $this->assertSame('delete', $payload['rows'][0]['actions'][1]['method']);
        $this->assertTrue($payload['rows'][0]['actions'][1]['requires_confirmation']);
        $this->assertSame('/flashboard.resources.delete_action_records.destroy/1', $payload['rows'][0]['actions'][1]['url']);
    }

    public function test_resource_lists_omit_configured_delete_row_action_when_policy_denies_delete(): void
    {
        $this->bindGateDenying('delete');

        $payload = $this->dataSource()->resolve(
            $this->deleteRestrictedResourceClass(),
            \Illuminate\Http\Request::create('/'),
        );

        $this->assertSame(['edit'], array_column($payload['rows'][0]['actions'], 'key'));
    }

    public function test_resource_lists_fall_back_to_ascending_sort_direction(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'sort' => 'id',
                'direction' => 'sideways',
            ]),
        );

        $this->assertSame('id', $payload['sort']);
        $this->assertSame('asc', $payload['direction']);
        $this->assertSame(
            [1, 2],
            array_map(static fn(array $row): int => (int) $row['id'], $payload['rows']),
        );
    }

    public function test_resource_lists_apply_only_declared_filter_keys(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'status' => 'draft',
                    'unknown' => 'value',
                ],
            ]),
        );

        $this->assertSame(['status' => 'draft'], $payload['active_filters']);
        $this->assertCount(1, $payload['rows']);
        $this->assertSame('draft', $payload['rows'][0]['attributes']['status']);
    }

    public function test_resource_lists_apply_multiple_filters_with_where_in(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'statuses' => ['draft', 'published'],
                ],
            ]),
        );

        $this->assertSame(['statuses' => ['draft', 'published']], $payload['active_filters']);
        $this->assertCount(2, $payload['rows']);
        $this->assertSame(
            ['draft', 'published'],
            array_map(static fn(array $row): string => $row['attributes']['status'], $payload['rows']),
        );
    }

    public function test_resource_lists_accept_scalar_input_for_multiple_filters(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'statuses' => 'draft',
                ],
            ]),
        );

        $this->assertSame(['statuses' => ['draft']], $payload['active_filters']);
        $this->assertCount(1, $payload['rows']);
        $this->assertSame('draft', $payload['rows'][0]['attributes']['status']);
    }

    public function test_resource_lists_ignore_empty_multiple_filter_values(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'statuses' => ['', null, []],
                ],
            ]),
        );

        $this->assertSame([], $payload['active_filters']);
        $this->assertCount(2, $payload['rows']);
    }

    public function test_resource_lists_apply_exact_input_filters(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'status_label' => 'Draft',
                ],
            ]),
        );

        $this->assertSame(['status_label' => 'Draft'], $payload['active_filters']);
        $this->assertCount(1, $payload['rows']);
        $this->assertSame('draft', $payload['rows'][0]['attributes']['status']);
    }

    public function test_resource_lists_apply_contains_input_filters_to_query_column(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'status_text' => 'publish',
                ],
            ]),
        );

        $this->assertSame(['status_text' => 'publish'], $payload['active_filters']);
        $this->assertCount(1, $payload['rows']);
        $this->assertSame('published', $payload['rows'][0]['attributes']['status']);
    }

    public function test_resource_lists_treat_contains_input_filter_wildcards_as_literals(): void
    {
        LazyFilterOptionRecord::query()->create([
            'status' => '50%_discount',
            'status_label' => '50 percent discount',
        ]);

        $percentPayload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'status_text' => '%',
                ],
            ]),
        );

        $this->assertSame(['status_text' => '%'], $percentPayload['active_filters']);
        $this->assertCount(1, $percentPayload['rows']);
        $this->assertSame('50%_discount', $percentPayload['rows'][0]['attributes']['status']);

        $underscorePayload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'status_text' => '_',
                ],
            ]),
        );

        $this->assertSame(['status_text' => '_'], $underscorePayload['active_filters']);
        $this->assertCount(1, $underscorePayload['rows']);
        $this->assertSame('50%_discount', $underscorePayload['rows'][0]['attributes']['status']);
    }

    public function test_resource_lists_ignore_empty_input_filter_values(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'status_text' => '',
                ],
            ]),
        );

        $this->assertSame([], $payload['active_filters']);
        $this->assertCount(2, $payload['rows']);
    }

    public function test_resource_lists_apply_date_filters(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'published_on' => '2026-05-22',
                ],
            ]),
        );

        $this->assertSame(['published_on' => '2026-05-22'], $payload['active_filters']);
        $this->assertCount(1, $payload['rows']);
        $this->assertSame('published', $payload['rows'][0]['attributes']['status']);
    }

    public function test_resource_lists_apply_date_filters_to_query_column(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'reviewed_date' => '2026-05-22',
                ],
            ]),
        );

        $this->assertSame(['reviewed_date' => '2026-05-22'], $payload['active_filters']);
        $this->assertCount(1, $payload['rows']);
        $this->assertSame('published', $payload['rows'][0]['attributes']['status']);
    }

    public function test_date_range_filters_use_inclusive_calendar_days_and_keep_other_filters(): void
    {
        $range = ['start' => '2026-05-21', 'end' => '2026-05-22'];
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => ['published_range' => $range, 'status' => 'published'],
            ]),
        );

        $this->assertSame(['published_range' => $range, 'status' => 'published'], $payload['active_filters']);
        $this->assertSame(1, $payload['pagination']['total']);
        $this->assertSame('published', $payload['rows'][0]['attributes']['status']);
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => ['reviewed_range' => $range],
            ]),
        );

        $this->assertSame(1, $payload['pagination']['total']);
        $this->assertSame('published', $payload['rows'][0]['attributes']['status']);
    }

    public function test_invalid_date_ranges_are_rejected_instead_of_ignored(): void
    {
        foreach ([
            '2026-05-22',
            ['start' => '2026-05-22'],
            ['start' => '2026-05-23', 'end' => '2026-05-22'],
            ['start' => '2026-02-30', 'end' => '2026-03-01'],
            ['start' => '2026-05-22', 'end' => '2026-05-22', 'extra' => 'x'],
        ] as $range) {
            try {
                $this->dataSource()->resolve(
                    LazyFilterOptionsResource::class,
                    \Illuminate\Http\Request::create('/', 'GET', ['filters' => ['reviewed_range' => $range]]),
                );
                $this->fail('Invalid range was accepted.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                $this->assertSame(422, $exception->getStatusCode());
            }
        }
    }

    public function test_denied_range_filter_is_neither_exposed_nor_applied(): void
    {
        $this->bindGateDenying('view-hidden');
        $payload = $this->dataSource()->resolve(
            VisibilityRestrictedListResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => ['reviewed_range' => ['start' => '2026-05-22', 'end' => '2026-05-22']],
            ]),
        );

        $this->assertSame([], $payload['filters']);
        $this->assertSame([], $payload['active_filters']);
        $this->assertSame(2, $payload['pagination']['total']);
    }

    public function test_resource_lists_ignore_invalid_date_filter_values(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'published_on' => '2026-02-30',
                    'reviewed_date' => 'tomorrow',
                ],
            ]),
        );

        $this->assertSame([], $payload['active_filters']);
        $this->assertCount(2, $payload['rows']);
    }

    public function test_resource_lists_ignore_empty_date_filter_values(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'published_on' => '',
                ],
            ]),
        );

        $this->assertSame([], $payload['active_filters']);
        $this->assertCount(2, $payload['rows']);
    }

    public function test_resource_lists_ignore_array_date_filter_values(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'published_on' => ['2026-05-22'],
                ],
            ]),
        );

        $this->assertSame([], $payload['active_filters']);
        $this->assertCount(2, $payload['rows']);
    }

    public function test_date_columns_preserve_raw_values_unless_format_is_configured(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/'),
        );

        $this->assertSame('2026-05-21', $payload['rows'][0]['attributes']['published_on']);
        $this->assertSame('20.05.2026', $payload['rows'][0]['attributes']['reviewed_at']);
    }

    public function test_date_column_formats_override_the_panel_default(): void
    {
        $this->app['config']->set('flashboard.date_format', 'd/m/Y');
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/'),
        );

        $this->assertSame('21/05/2026', $payload['rows'][0]['attributes']['published_on']);
        $this->assertSame('20.05.2026', $payload['rows'][0]['attributes']['reviewed_at']);
    }

    public function test_resource_lists_limit_multiple_filter_values(): void
    {
        $values = array_merge(
            ['draft'],
            array_map(static fn(int $index): string => 'missing-' . $index, range(1, 250)),
            ['published'],
        );

        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/', 'GET', [
                'filters' => [
                    'statuses' => $values,
                ],
            ]),
        );

        $this->assertCount(200, $payload['active_filters']['statuses']);
        $this->assertSame('missing-199', $payload['active_filters']['statuses'][199]);
        $this->assertCount(1, $payload['rows']);
        $this->assertSame('draft', $payload['rows'][0]['attributes']['status']);
    }

    public function test_lazy_filters_receive_options_url_in_resource_list_payload(): void
    {
        $payload = $this->dataSource()->resolve(
            LazyFilterOptionsResource::class,
            \Illuminate\Http\Request::create('/'),
        );

        $this->assertSame(
            '/flashboard.resources.lazy_filter_options.filters.options/status',
            $payload['filters'][0]['options_url'],
        );
        $this->assertArrayNotHasKey('options', $payload['filters'][0]);
    }

    public function test_related_table_columns_can_be_eager_loaded_without_n_plus_one_queries(): void
    {
        $this->database->schema()->create('belongs_to_categories', static function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        $this->database->schema()->create('belongs_to_products', static function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category_id');
            $table->string('name');
        });

        $category = BelongsToCategory::query()->create(['name' => 'Catalog']);

        foreach (range(1, 25) as $number) {
            BelongsToProduct::query()->create([
                'category_id' => $category->getKey(),
                'name' => "Product $number",
            ]);
        }

        $resource = get_class(new class extends Resource {
            public static function model(): string
            {
                return BelongsToProduct::class;
            }

            public static function key(): string
            {
                return 'eager_loaded_products';
            }

            public static function query(): \Illuminate\Database\Eloquent\Builder
            {
                return BelongsToProduct::query()->with('category');
            }

            public static function table(TableContract $table): TableContract
            {
                return $table->columns([
                    TextColumn::make('id'),
                    TextColumn::make('category.name'),
                ])->pagination(25);
            }
        });

        $connection = $this->database->getConnection();
        $connection->enableQueryLog();
        $connection->flushQueryLog();

        $payload = $this->dataSource()->resolve($resource, \Illuminate\Http\Request::create('/'));

        $queries = $connection->getQueryLog();
        $connection->disableQueryLog();
        $this->assertLessThanOrEqual(5, count($queries), 'The 25-row fixture uses at most five queries.');
        $this->assertLessThanOrEqual(5000, strlen(json_encode($payload, JSON_THROW_ON_ERROR)));
        $categoryQueries = array_filter(
            $queries,
            static fn(array $query): bool => str_starts_with(strtolower((string) $query['query']), 'select * from "belongs_to_categories"'),
        );
        $projections = array_filter(
            $queries,
            static fn(array $query): bool => str_contains((string) $query['query'], '__fb_text_')
                && str_contains((string) $query['query'], 'belongs_to_categories'),
        );

        $this->assertCount(25, $payload['rows']);
        $this->assertSame('Catalog', $payload['rows'][0]['attributes']['category.name']);
        $this->assertSame('Catalog', $payload['rows'][24]['attributes']['category.name']);
        $this->assertCount(1, $categoryQueries, 'The explicitly requested eager load remains batched.');
        $this->assertCount(1, $projections, 'Related text is projected by the page query, not one query per record.');
    }

    private function dataSource(): ResourceListDataSource
    {
        $screenAccessResolver = new ScreenAccessResolver(new PolicyBridge());

        return new ResourceListDataSource(
            new TablePayloadAssembler(),
            $screenAccessResolver,
            $this->authenticator(),
            new ExtensionRegistry(),
            new RuntimeHookDispatcher(),
            new ResourceSurfaceResolver($screenAccessResolver),
        );
    }

    /**
     * @return class-string<resource>
     */
    private function detailAwareResourceClass(): string
    {
        return get_class(new class extends Resource {
            public static function model(): string
            {
                return LazyFilterOptionRecord::class;
            }

            public static function key(): string
            {
                return 'detail_aware_records';
            }

            public static function table(TableContract $table): TableContract
            {
                return $table->columns([
                    TextColumn::make('id')->label('ID'),
                ]);
            }

            public static function infolist(DetailContract $detail): DetailContract
            {
                return $detail->entries([
                    TextEntry::make('id')->label('ID'),
                ]);
            }

            public static function actions(): array
            {
                return [
                    TableAction::view(),
                    EditAction::make(),
                ];
            }
        });
    }

    /**
     * @return class-string<resource>
     */
    private function deleteActionResourceClass(): string
    {
        return get_class(new class extends Resource {
            public static function model(): string
            {
                return LazyFilterOptionRecord::class;
            }

            public static function key(): string
            {
                return 'delete_action_records';
            }

            public static function table(TableContract $table): TableContract
            {
                return $table->columns([
                    TextColumn::make('id')->label('ID'),
                ]);
            }

            public static function actions(): array
            {
                return [
                    EditAction::make(),
                    DeleteAction::make(),
                ];
            }
        });
    }

    /**
     * @return class-string<resource>
     */
    private function deleteRestrictedResourceClass(): string
    {
        return get_class(new class extends Resource {
            public static function model(): string
            {
                return LazyFilterOptionRecord::class;
            }

            public static function key(): string
            {
                return 'delete_restricted_records';
            }

            public static function policy(): string
            {
                return \stdClass::class;
            }

            public static function table(TableContract $table): TableContract
            {
                return $table->columns([
                    TextColumn::make('id')->label('ID'),
                ]);
            }

            public static function actions(): array
            {
                return [
                    EditAction::make(),
                    DeleteAction::make(),
                ];
            }
        });
    }

    private function authenticator(): PanelAuthenticator
    {
        return new PanelAuthenticator(new class implements Factory {
            public function guard($name = null): Guard|StatefulGuard
            {
                return new class implements StatefulGuard {
                    public function check(): bool
                    {
                        return false;
                    }

                    public function guest(): bool
                    {
                        return true;
                    }

                    public function user(): ?\Illuminate\Contracts\Auth\Authenticatable
                    {
                        return null;
                    }

                    public function id(): int|string|null
                    {
                        return null;
                    }

                    public function validate(array $credentials = []): bool
                    {
                        return false;
                    }

                    public function hasUser(): bool
                    {
                        return false;
                    }

                    public function setUser(\Illuminate\Contracts\Auth\Authenticatable $user): static
                    {
                        return $this;
                    }

                    public function attempt(array $credentials = [], $remember = false): bool
                    {
                        return false;
                    }

                    public function once(array $credentials = []): bool
                    {
                        return false;
                    }

                    public function login(\Illuminate\Contracts\Auth\Authenticatable $user, $remember = false): void
                    {
                    }

                    public function loginUsingId($id, $remember = false): false|\Illuminate\Contracts\Auth\Authenticatable
                    {
                        return false;
                    }

                    public function onceUsingId($id): false|\Illuminate\Contracts\Auth\Authenticatable
                    {
                        return false;
                    }

                    public function viaRemember(): bool
                    {
                        return false;
                    }

                    public function logout(): void
                    {
                    }
                };
            }

            public function shouldUse($name): void
            {
            }
        });
    }

    private function bindGateDenying(string $deniedAbility): void
    {
        $this->app->instance(Gate::class, new class ($deniedAbility) implements Gate {
            public function __construct(private readonly string $deniedAbility)
            {
            }

            public function has($ability): bool
            {
                return true;
            }

            public function define($ability, $callback): static
            {
                return $this;
            }

            public function resource($name, $class, ?array $abilities = null): static
            {
                return $this;
            }

            public function policy($class, $policy): static
            {
                return $this;
            }

            public function before(callable $callback): static
            {
                return $this;
            }

            public function after(callable $callback): static
            {
                return $this;
            }

            public function allows($ability, $arguments = []): bool
            {
                return $ability !== $this->deniedAbility;
            }

            public function denies($ability, $arguments = []): bool
            {
                return !$this->allows($ability, $arguments);
            }

            public function check($abilities, $arguments = []): bool
            {
                foreach ((array) $abilities as $ability) {
                    if (!$this->allows($ability, $arguments)) {
                        return false;
                    }
                }

                return true;
            }

            public function any($abilities, $arguments = []): bool
            {
                foreach ((array) $abilities as $ability) {
                    if ($this->allows($ability, $arguments)) {
                        return true;
                    }
                }

                return false;
            }

            public function authorize($ability, $arguments = []): \Illuminate\Auth\Access\Response
            {
                return $this->inspect($ability, $arguments);
            }

            public function inspect($ability, $arguments = []): \Illuminate\Auth\Access\Response
            {
                return new \Illuminate\Auth\Access\Response($this->allows($ability, $arguments));
            }

            public function raw($ability, $arguments = []): bool
            {
                return $this->allows($ability, $arguments);
            }

            public function getPolicyFor($class): mixed
            {
                return new \stdClass();
            }

            public function forUser($user): static
            {
                return $this;
            }

            public function abilities(): array
            {
                return [];
            }
        });
    }
}
