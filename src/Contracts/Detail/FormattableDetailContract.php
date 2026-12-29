<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Contracts\Detail;

interface FormattableDetailContract extends DetailContract
{
    /** @return array<string, \Closure> */
    public function stateFormatters(): array;
}
