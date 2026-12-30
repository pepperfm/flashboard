<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Pepperfm\Flashboard\Ai\ModelCatalog;
use Pepperfm\Flashboard\Ai\ResourceManager;
use Pepperfm\Flashboard\Integration\Laravel\FlashboardServiceProvider;
use Pepperfm\Flashboard\Tests\Fixtures\Models\AiProbeRecord;
use Pepperfm\Flashboard\Tests\Fixtures\Resources\BrowserOrderResource;

$root = getenv('FLASHBOARD_BROWSER_ROOT');
if (PHP_SAPI !== 'cli-server' || !$root || getenv('APP_ENV') !== 'testing') {
    exit(1);
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/favicon.ico' || str_starts_with((string) $path, '/vendor/flashboard/build/')) {
    return false;
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$request = Request::capture();
$app = Application::configure(basePath: $root)
    ->withProviders([Inertia\ServiceProvider::class, FlashboardServiceProvider::class])
    ->withRouting(health: '/up')
    ->withMiddleware()
    ->withExceptions()
    ->create();

$prepareHost = static function () use ($root, $request, $app): void {
    $app->setLocale($request->getPreferredLanguage(['en', 'ru']) ?? 'en');
    $app['config']->set('database.connections.sqlite.url', null);
    $app['config']->set('database.connections.sqlite.database', $root . '/database.sqlite');
    if (!Schema::hasTable('ai_probe_records')) {
        Schema::create('ai_probe_records', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('notes')->nullable();
            $table->string('reference')->default('REFERENCE-123456789-ABCDEFGHIJKLMNOP');
            $table->integer('state')->default(0);
            $table->date('occurred_on');
            $table->timestamps();
        });

        foreach ([0, 1] as $state) {
            AiProbeRecord::query()->create([
                'name' => "Order-$state",
                'state' => $state,
                'occurred_on' => '2026-12-01',
            ]);
        }
    }

    // Exercise the real read-only generator in the disposable host.
    $path = $root . '/HistoryResource.php';
    if (!is_file($path)) {
        $manager = new ResourceManager(
            new ModelCatalog(null, 'Pepperfm\Flashboard\Tests\Fixtures\Models\\'),
            new Filesystem(),
            $root
        );
        $spec = [
            'resource' => 'History',
            'model' => AiProbeRecord::class,
            'read_only' => true,
            'fields' => [['name' => 'name']],
            'metrics' => [['kind' => 'count', 'key' => 'total']],
        ];
        $preview = $manager->preview($spec);
        $manager->create($spec, $preview['proposal_hash']);
    }
    require $path;
    $app['config']->set('flashboard.discovery.resources', [BrowserOrderResource::class, 'App\Flashboard\Ai\HistoryResource']);
};

$app->booting(static function () use ($app, $prepareHost): void {
    $app->getProvider(FlashboardServiceProvider::class)->booting($prepareHost);
});

$app->booted(static function (): void {
    Gate::define('accessFlashboard', static fn(GenericUser $user): bool => $user->getAuthIdentifier() === 1);
    auth()->guard()->setUser(new GenericUser(['id' => 1]));
});

$app->handleRequest($request);
