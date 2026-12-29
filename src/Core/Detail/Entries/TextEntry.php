<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Core\Detail\Entries;

class TextEntry extends Entry
{
    private ?\Closure $stateFormatter = null;

    public function formatStateUsing(\Closure $formatter): static
    {
        $this->stateFormatter = $formatter;

        return $this;
    }

    public function stateFormatter(): ?\Closure
    {
        return $this->stateFormatter;
    }

    public static function make(string $key, ?string $label = null): static
    {
        return parent::make($key, $label)->type('text');
    }
}
