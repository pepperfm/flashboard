<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\UI\Renderers;

use Inertia\Middleware;
use Illuminate\Container\Attributes\Singleton;
use Pepperfm\Flashboard\Contracts\Panel\PanelDefinitionContract;
use Pepperfm\Flashboard\UI\Contracts\ScreenRendererContract;
use Pepperfm\Flashboard\UI\Panel\PanelShell;

#[Singleton]
final class InertiaScreenRenderer implements ScreenRendererContract
{
    public function render(
        \Illuminate\Http\Request $request,
        PanelDefinitionContract $panel,
        PanelShell $shell,
        array $layout,
        array $payload,
        ?\Illuminate\Contracts\Auth\Authenticatable $user,
        string $version,
    ): \Symfony\Component\HttpFoundation\Response {
        $inertia = inertia();
        $inertia->setRootView($shell->view());

        $props = [
            'layout' => $layout,
            'panel' => [
                'name' => $panel->name(),
                'path' => $panel->path(),
                'logout_url' => route($panel->routeNamePrefix() . 'auth.logout'),
                'route_name_prefix' => $panel->routeNamePrefix(),
            ],
            'payload' => $payload,
            'user' => $user?->getAuthIdentifier(),
            'version' => $version,
        ];

        // Standalone hosts may only run Laravel's web group. Keep host-provided error bags intact.
        if (!array_key_exists('errors', $inertia->getShared())) {
            $props['errors'] = $inertia->always(new Middleware()->resolveValidationErrors($request));
        }

        return $inertia->render($shell->component(), $props)->toResponse($request);
    }
}
