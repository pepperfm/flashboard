<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Fixtures\Models;

final class BelongsToCategory extends \Illuminate\Database\Eloquent\Model
{
    public $timestamps = false;

    protected $table = 'belongs_to_categories';

    /**
     * @var list<string>
     */
    protected $guarded = [];
}
