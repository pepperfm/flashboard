<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

final class AiHarnessCustomer extends Model
{
    public $timestamps = false;

    protected $table = 'ai_harness_customers';

    protected $guarded = [];
}
