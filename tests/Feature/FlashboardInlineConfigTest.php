<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Feature;

use Pepperfm\Flashboard\Flashboard;
use Pepperfm\Flashboard\Tests\Fixtures\Flashboard\IconNavigationResource;
use Pepperfm\Flashboard\Tests\Fixtures\Flashboard\ReviewQueuePage;
use Pepperfm\Flashboard\Tests\Fixtures\Flashboard\UsersResource;
use Pepperfm\Flashboard\Tests\TestCase;

final class FlashboardInlineConfigTest extends TestCase
{
    protected function tearDown(): void
    {
        Flashboard::resetConfiguration();

        parent::tearDown();
    }

    public function test_date_settings_reset_between_panel_configurations(): void
    {
        Flashboard::configure()->dateFormat('Y-m-d')->timezone('UTC');
        Flashboard::resetConfiguration();
        Flashboard::configure()->withoutDiscovery();

        $config = Flashboard::resolvedConfig(['date_format' => 'd.m.Y', 'timezone' => 'Europe/Paris']);
        $this->assertSame('d.m.Y', $config['date_format']);
        $this->assertSame('Europe/Paris', $config['timezone']);
    }

    public function test_inline_configuration_overrides_panel_settings_and_appends_discovery(): void
    {
        Flashboard::configure()
            ->dateFormat('d.m.Y H:i')
            ->timezone('Europe/Moscow')
            ->path('panel')
            ->routeNamePrefix('panel')
            ->resource(UsersResource::class)
            ->page(ReviewQueuePage::class)
            ->withoutDiscovery()
            ->reportBoot();

        $resolved = Flashboard::resolvedConfig([
            'path' => 'admin',
            'route_name_prefix' => 'flashboard.',
            'discovery' => [
                'providers' => [],
                'resources' => [IconNavigationResource::class],
                'pages' => [],
            ],
            'logging' => [
                'report_boot' => false,
            ],
        ]);

        $this->assertSame('d.m.Y H:i', $resolved['date_format']);
        $this->assertSame('Europe/Moscow', $resolved['timezone']);
        $this->assertSame('panel', $resolved['path']);
        $this->assertSame('panel.', $resolved['route_name_prefix']);
        $this->assertSame(
            [IconNavigationResource::class, UsersResource::class],
            $resolved['discovery']['resources'],
        );
        $this->assertSame(
            [ReviewQueuePage::class],
            $resolved['discovery']['pages'],
        );
        $this->assertTrue($resolved['logging']['report_boot']);
    }
}
