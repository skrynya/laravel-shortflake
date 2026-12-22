<?php

namespace Skrynya\Laravel\Shortflake\Database\Schema;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;

final class ShortflakeColumns
{
    public static function register(): void
    {
        Blueprint::macro('snowflakeId', function (string $field = 'id'): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->unsignedBigInteger($field)->primary();
        });
    }
}
