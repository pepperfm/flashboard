<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

final class AiHarnessItem extends Model
{
    public $timestamps = false;

    protected $table = 'ai_harness_items';

    protected $guarded = [];
}
