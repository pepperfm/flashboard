<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Core\Detail\Entries;

final class DateEntry extends Entry
{
    public const string TYPE = 'date';

    public static function make(string $key, ?string $label = null): static
    {
        return parent::make($key, $label)->type(self::TYPE);
    }

    public function format(string $format): static
    {
        return $this->attribute('format', $format);
    }

    public function timezone(string $timezone): static
    {
        return $this->attribute('timezone', $timezone);
    }
}
