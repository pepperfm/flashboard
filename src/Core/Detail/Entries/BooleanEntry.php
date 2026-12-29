<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Core\Detail\Entries;

final class BooleanEntry extends Entry
{
    public const string TYPE = 'boolean';

    public static function make(string $key, ?string $label = null): static
    {
        return parent::make($key, $label)->type(self::TYPE);
    }

    public function labels(string $true, string $false): static
    {
        return $this->attributes([
            'true_label' => $true,
            'false_label' => $false,
        ]);
    }
}
