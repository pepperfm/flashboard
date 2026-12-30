<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\UI\States;

use Illuminate\Container\Attributes\Singleton;
use Pepperfm\Flashboard\Support\PanelText;

#[Singleton]
final class ScreenStateFactory
{
    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function make(array $payload): array
    {
        $table = $payload['table']['dataset'] ?? null;

        if (is_array($table) && isset($table['rows']) && $table['rows'] === []) {
            return [
                'kind' => 'empty',
                'message' => PanelText::get('empty'),
            ];
        }
        if (($payload['resource']['page'] ?? null) === 'create') {
            return [
                'kind' => 'ready',
                'message' => PanelText::get('create_hint'),
            ];
        }

        return [
            'kind' => 'ready',
            'message' => PanelText::get('ready'),
        ];
    }
}
