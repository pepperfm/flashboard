<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Fixtures\Models;

final class NumericMetricProbe extends \Illuminate\Database\Eloquent\Model
{
    public $timestamps = false;

    protected $table = 'flashboard_numeric_probe';
}
