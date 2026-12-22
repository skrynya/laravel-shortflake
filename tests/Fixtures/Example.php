<?php

namespace Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Skrynya\Laravel\Shortflake\Concerns\HasShortflakeId;

class Example extends Model
{
    use HasShortflakeId;

    protected $table = 'shortflake_examples';

    protected $primaryKey = 'external_id';

    public $timestamps = false;

    protected $guarded = [];
}
