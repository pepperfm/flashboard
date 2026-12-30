<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Core\Pages;

use Pepperfm\Flashboard\Contracts\Pages\Page;
use Pepperfm\Flashboard\Contracts\Pages\PageType;
use Pepperfm\Flashboard\Support\PanelText;

final class DashboardPage extends Page
{
    public static function key(): string
    {
        return 'dashboard';
    }

    public static function title(): string
    {
        return PanelText::get('dashboard');
    }

    public static function type(): PageType
    {
        return PageType::Dashboard;
    }

    public static function uri(): string
    {
        return '/';
    }
}
