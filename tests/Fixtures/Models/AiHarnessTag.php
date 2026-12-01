<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

final class AiHarnessTag extends Model
{
    public $timestamps = false;

    protected $table = 'ai_harness_tags';

    protected $guarded = [];
}
