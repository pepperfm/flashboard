<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Feature;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Pepperfm\Flashboard\Integration\Laravel\Console\BuildAssetsCommand;
use Pepperfm\Flashboard\Integration\Laravel\Console\Concerns\InteractsWithFrontendAssets;
use Pepperfm\Flashboard\Integration\Laravel\Console\InstallCommand;
use Pepperfm\Flashboard\Tests\TestCase;

final class InstallCommandTest extends TestCase
{
    public function test_install_command_declares_frontend_package_manager_options(): void
    {
        $attributes = new \ReflectionClass(InstallCommand::class)
            ->getAttributes(\Illuminate\Console\Attributes\Signature::class);
        $this->assertCount(1, $attributes);

        $signature = (string) $attributes[0]->getArguments()[0];

        $this->assertStringContainsString('{--bun ', $signature);
        $this->assertStringContainsString('{--npm ', $signature);
        $this->assertStringContainsString('{--pnpm ', $signature);
        $this->assertStringContainsString('{--yarn ', $signature);
        $this->assertStringContainsString('{--skip ', $signature);
    }

    public function test_provider_class_name_is_derived_from_panel_path(): void
    {
        $command = $this->makeCommand();
        $method = (new \ReflectionClass(InstallCommand::class))
            ->getMethod('providerClassNameForPanelPath');
        $method->setAccessible(true);

        $this->assertSame('PanelPanelProvider', $method->invoke($command, 'panel'));
        $this->assertSame('AdminPanelProvider', $method->invoke($command, 'admin'));
        $this->assertSame('PartnerBalancePanelProvider', $method->invoke($command, 'partner-balance'));
        $this->assertSame('InternalOpsPanelProvider', $method->invoke($command, 'internal/ops'));
    }

    public function test_panel_path_helper_returns_root_slash_for_empty_path(): void
    {
        $command = $this->makeCommand();
        $method = (new \ReflectionClass(InstallCommand::class))
            ->getMethod('panelPath');
        $method->setAccessible(true);

        $this->assertSame('/', $method->invoke($command, ''));
        $this->assertSame('/panel', $method->invoke($command, 'panel'));
    }

    public function test_default_package_manager_prefers_existing_lock_files(): void
    {
        $command = $this->makeCommand();
        $method = (new \ReflectionClass(InstallCommand::class))
            ->getMethod('defaultPackageManager');
        $method->setAccessible(true);

        $files = new Filesystem();
        $testDirectory = sys_get_temp_dir() . '/flashboard-install-' . bin2hex(random_bytes(8));
        $packageLockPath = $testDirectory . '/package-lock.json';
        $bunLockPath = $testDirectory . '/bun.lock';

        try {
            $files->ensureDirectoryExists($testDirectory);

            $files->put($packageLockPath, '{}');

            $this->assertSame('npm', $method->invoke($command, $files, $testDirectory));

            $files->put($bunLockPath, '');

            $this->assertSame('bun', $method->invoke($command, $files, $testDirectory));
        } finally {
            if ($files->isDirectory($testDirectory)) {
                $files->deleteDirectory($testDirectory);
            }
        }
    }

    public function test_frontend_install_command_uses_selected_package_manager(): void
    {
        $command = $this->makeBuildAssetsCommand();
        $method = (new \ReflectionClass(BuildAssetsCommand::class))
            ->getMethod('frontendInstallCommand');
        $method->setAccessible(true);

        $this->assertSame(['npm', 'install'], $method->invoke($command, 'npm'));
        $this->assertSame(['pnpm', 'install'], $method->invoke($command, 'pnpm'));
        $this->assertSame(['yarn', 'install'], $method->invoke($command, 'yarn'));
        $this->assertSame(['bun', 'install'], $method->invoke($command, 'bun'));
    }

    public function test_frontend_build_command_uses_selected_package_manager(): void
    {
        $command = $this->makeBuildAssetsCommand();
        $method = (new \ReflectionClass(BuildAssetsCommand::class))
            ->getMethod('frontendBuildCommand');
        $method->setAccessible(true);

        $this->assertSame(['npm', 'run', 'build'], $method->invoke($command, 'npm'));
        $this->assertSame(['pnpm', 'run', 'build'], $method->invoke($command, 'pnpm'));
        $this->assertSame(['yarn', 'run', 'build'], $method->invoke($command, 'yarn'));
        $this->assertSame(['bun', 'run', 'build'], $method->invoke($command, 'bun'));
    }

    public function test_build_assets_publish_refreshes_assets_without_forcing_views(): void
    {
        $publisher = new class extends Command {
            use InteractsWithFrontendAssets;

            /**
             * @var list<array{0: string, 1: array<string, mixed>}>
             */
            public array $calls = [];

            public function call($command, array $arguments = [])
            {
                $this->calls[] = [(string) $command, $arguments];

                return self::SUCCESS;
            }

            public function publishArtifacts(): void
            {
                $this->publishFrontendArtifacts();
            }
        };

        $publisher->publishArtifacts();

        $this->assertCount(1, $publisher->calls);
        $this->assertSame('flashboard-assets', $publisher->calls[0][1]['--tag'] ?? null);
        $this->assertTrue($publisher->calls[0][1]['--force'] ?? false);
    }

    private function makeCommand(): InstallCommand
    {
        $reflection = new \ReflectionClass(InstallCommand::class);

        return $reflection->newInstanceWithoutConstructor();
    }

    private function makeBuildAssetsCommand(): BuildAssetsCommand
    {
        $reflection = new \ReflectionClass(BuildAssetsCommand::class);

        return $reflection->newInstanceWithoutConstructor();
    }
}
