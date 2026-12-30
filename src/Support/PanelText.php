<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Support;

/** @internal */
final class PanelText
{
    public static function get(string $key): string
    {
        if (function_exists('app') && app()->bound('translator')) {
            $path = "flashboard::panel.$key";
            $message = trans($path);
            if (is_string($message) && $message !== $path) {
                return $message;
            }
        }

        // The standalone DSL can also run without a booted Laravel translator.
        static $english = null;
        $english ??= require dirname(__DIR__, 2) . '/resources/lang/en/panel.php';

        return $english[$key];
    }
}
