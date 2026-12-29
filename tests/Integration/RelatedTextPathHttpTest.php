<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Integration;

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase;
use Pepperfm\Flashboard\Contracts\Detail\DetailContract;
use Pepperfm\Flashboard\Contracts\Resources\Resource;
use Pepperfm\Flashboard\Contracts\Tables\TableContract;
use Pepperfm\Flashboard\Core\Detail\Entries\BooleanEntry;
use Pepperfm\Flashboard\Core\Detail\Entries\DateEntry;
use Pepperfm\Flashboard\Core\Detail\Entries\JsonEntry;
use Pepperfm\Flashboard\Core\Detail\Layout\Section;
use Pepperfm\Flashboard\Core\Detail\Entries\TextEntry;
use Pepperfm\Flashboard\Core\Registry\ResourceRegistry;
use Pepperfm\Flashboard\Core\Tables\Columns\TextColumn;
use Pepperfm\Flashboard\Integration\Laravel\FlashboardServiceProvider;
use Pepperfm\Flashboard\Integration\Laravel\Routing\PanelRouteRegistrar;
use Pepperfm\Flashboard\Tests\PostgresTestConnection;

final class RelatedTextPathHttpTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [FlashboardServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
        $app['config']->set('session.driver', 'array');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:']);
    }

    public function test_sqlite_related_paths(): void
    {
        $this->assertPaths();
    }

    public function test_postgresql_related_paths(): void
    {
        $this->app['config']->set('database.connections.testing', PostgresTestConnection::configuration());
        DB::purge('testing');
        $this->assertPaths();
    }

    private function assertPaths(): void
    {
        Schema::create('dot_people', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('tenant');
            $table->string('name');
            $table->string('private_label');
            $table->boolean('enabled');
            $table->string('expires_at')->default('2027-01-12 19:56:22+00');
            $table->string('display_name')->default('Zed 100%');
        });
        Schema::create('dot_profiles', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('person_id');
            $table->string('label');
            $table->string('expires_at')->default('2027-01-12 19:56:22+00');
        });
        Schema::create('dot_records', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('tenant');
            $table->integer('user_id')->nullable();
            $table->string('title');
            $table->timestamp('registered_at')->default('2026-12-29 19:56:22');
            $table->boolean('active')->default(false);
            $table->text('metadata')->nullable();
            $table->text('hidden_metadata')->nullable();
        });

        try {
            DB::table('dot_people')->insert([
                ['id' => 1, 'tenant' => 1, 'name' => 'Zed 100%', 'private_label' => 'hidden-label', 'enabled' => true],
                ['id' => 2, 'tenant' => 1, 'name' => 'Alice', 'private_label' => 'hidden-label', 'enabled' => true],
                ['id' => 3, 'tenant' => 2, 'name' => 'Foreign person', 'private_label' => 'hidden-label', 'enabled' => true],
                ['id' => 4, 'tenant' => 1, 'name' => 'Disabled person', 'private_label' => 'hidden-label', 'enabled' => false],
            ]);
            DB::table('dot_profiles')->insert([
                ['person_id' => 1, 'label' => 'Profile Z'], ['person_id' => 2, 'label' => 'Profile A'],
            ]);
            foreach ([[1, 1, 1, 'sample'], [2, 1, 2, 'sample'], [3, 1, 3, 'other'], [4, 1, null, 'other'], [5, 2, 1, 'sample'], [6, 1, 4, 'other']] as [$id, $tenant, $user, $title]) {
                DB::table('dot_records')->insert([
                    'id' => $id, 'tenant' => $tenant, 'user_id' => $user, 'title' => $title,
                    'metadata' => '{"label":"<script>probe</script>","count":2}',
                    'hidden_metadata' => '{"label":"hidden-json-marker"}',
                ]);
            }

            Gate::define('accessFlashboard', static fn(GenericUser $user): bool => true);
            $this->actingAs(new GenericUser(['id' => 1]));
            $registry = $this->app->make(ResourceRegistry::class);
            $registry->registerMany([DotRecordResource::class, DotPersonResource::class]);
            $this->app->make(PanelRouteRegistrar::class)->register();
            $base = '/admin/resources/dot_record';

            $response = $this->getJson($base . '?search=sample&sort=user.name&direction=asc')->assertOk()
                ->assertJsonPath('payload.table.dataset.pagination.total', 2);
            $rows = $response->json('payload.table.dataset.rows');
            $this->assertSame([2, 1], array_column($rows, 'id'));
            $this->assertSame(['Alice', 'Zed 100%'], array_map(static fn(array $row): mixed => $row['attributes']['user.name'], $rows));
            $this->assertSame(['Profile A', 'Profile Z'], array_map(static fn(array $row): mixed => $row['attributes']['user.profile.label'], $rows));

            $this->getJson($base . '?search=sample&sort=user.name&direction=desc')->assertOk()
                ->assertJsonPath('payload.table.dataset.rows.0.id', 1);
            foreach (['Alice' => 1, 'Profile Z' => 1, '%' => 1, 'Foreign person' => 0, 'Disabled person' => 0, 'hidden-label' => 0] as $search => $total) {
                $this->getJson($base . '?' . http_build_query(['search' => $search]))->assertOk()
                    ->assertJsonPath('payload.table.dataset.pagination.total', $total);
            }

            $response = $this->getJson($base)->assertOk()->assertJsonPath('payload.table.dataset.pagination.total', 5);
            $rows = array_column($response->json('payload.table.dataset.rows'), 'attributes', 'id');
            foreach ([3, 4, 6] as $id) {
                $this->assertNull($rows[$id]['user.name']);
            }
            $this->assertArrayNotHasKey('user.private_label', $rows[1]);
            $this->app['config']->set('flashboard.timezone', 'Europe/Moscow');
            $this->app['config']->set('flashboard.date_format', 'd.m.Y H:i');
            $detail = $this->getJson($base . '/1')->assertOk()->assertDontSee('hidden-json-marker')->assertDontSee('hidden-label');
            $entries = array_column($detail->json('payload.detail.entries'), 'value', 'key');
            $this->assertSame('Zed 100%', $entries['user.name']);
            $this->assertSame('Profile Z', $entries['user.profile.label']);
            $this->assertSame('29.12.2026 22:56', $entries['registered_at']);
            $this->assertSame('12.01.2027 22:56', $entries['user.profile.expires_at']);
            $this->assertSame('19:56 UTC', $entries['user.expires_at']);
            $this->assertSame('Да', $entries['user.enabled']);
            $this->assertSame('Нет', $entries['active']);
            $this->assertSame('sample #1', $entries['title']);
            $this->assertSame('ZED 100%', $entries['user.display_name']);
            $this->assertSame(
                ['key' => 'title', 'label' => 'Title', 'type' => 'text'],
                $detail->json('payload.detail.sections.0.schema.0'),
            );
            $missing = $this->getJson($base . '/3')->assertOk();
            $missingEntries = array_column($missing->json('payload.detail.entries'), 'value', 'key');
            $this->assertNull($missingEntries['user.enabled']);
            $this->assertNull($missingEntries['user.expires_at']);
            $this->assertNull($missingEntries['user.display_name']);
            $this->assertSame('ok', $entries['metadata']['status']);
            $this->assertStringContainsString('<script>probe</script>', $entries['metadata']['text']);
            $this->assertArrayNotHasKey('hidden_metadata', $entries);
            $this->assertArrayNotHasKey('user.private_label', $entries);

            $this->get($base . '/1')->assertOk()->assertDontSee('<script>probe</script>', false);
            $this->get($base . '/1', ['X-Inertia' => 'true', 'Accept' => 'text/html'])->assertOk()
                ->assertHeader('X-Inertia', 'true')->assertDontSee('hidden-json-marker');
            $missing->assertDontSee('Foreign person');
            $this->getJson($base . '/5')->assertNotFound();
        } finally {
            Schema::dropIfExists('dot_records');
            Schema::dropIfExists('dot_profiles');
            Schema::dropIfExists('dot_people');
        }
    }
}

final class DotRecord extends Model
{
    public $timestamps = false;

    protected $table = 'dot_records';

    protected $hidden = ['hidden_metadata'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'active' => 'boolean', 'registered_at' => 'immutable_datetime'];
    }

    public function user(): BelongsTo
    {
        $relation = $this->belongsTo(DotPerson::class, 'user_id');
        $relation->where('enabled', true);

        return $relation;
    }
}

final class DotPerson extends Model
{
    public $timestamps = false;

    protected $table = 'dot_people';

    protected $hidden = ['private_label'];

    public function profile(): HasOne
    {
        return $this->hasOne(DotProfile::class, 'person_id');
    }
}

final class DotProfile extends Model
{
    public $timestamps = false;

    protected $table = 'dot_profiles';
}

final class DotRecordResource extends Resource
{
    public static function model(): string
    {
        return DotRecord::class;
    }

    public static function key(): string
    {
        return 'dot_record';
    }

    public static function query(): Builder
    {
        return DotRecord::query()->where('tenant', 1);
    }

    public static function table(TableContract $table): TableContract
    {
        return $table->columns([
            TextColumn::make('title')->searchable(),
            TextColumn::make('user.name')->searchable()->sortable(),
            TextColumn::make('user.profile.label')->searchable()->sortable(),
            TextColumn::make('user.private_label')->searchable()->sortable(),
        ]);
    }

    public static function detail(DetailContract $detail): DetailContract
    {
        return $detail->entries([
            TextEntry::make('user.name'),
            TextEntry::make('user.profile.label'),
            TextEntry::make('user.private_label')->formatStateUsing(static fn() => throw new \LogicException('Denied field')),
            TextEntry::make('user.display_name')->formatStateUsing(static fn(string $name): string => strtoupper($name)),
            DateEntry::make('registered_at'),
            DateEntry::make('user.profile.expires_at'),
            BooleanEntry::make('user.enabled')->labels('Да', 'Нет'),
            JsonEntry::make('metadata'),
            JsonEntry::make('hidden_metadata'),
        ])->sections([
            Section::make('summary')->schema([
                TextEntry::make('title')->formatStateUsing(static fn(string $title, DotRecord $record): string => $title . ' #' . $record->getKey()),
                BooleanEntry::make('active')->labels('Да', 'Нет'),
                DateEntry::make('user.expires_at')->format('H:i T')->timezone('UTC'),
            ]),
        ]);
    }
}

final class DotPersonResource extends Resource
{
    public static function model(): string
    {
        return DotPerson::class;
    }

    public static function key(): string
    {
        return 'dot_person';
    }

    public static function query(): Builder
    {
        return DotPerson::query()->where('tenant', 1);
    }
}
