<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Fixtures\Models;

final class LazyFilterOptionRecord extends \Illuminate\Database\Eloquent\Model
{
    public $timestamps = false;

    protected $table = 'lazy_filter_option_records';

    /**
     * @var list<string>
     */
    protected $guarded = [];
}
