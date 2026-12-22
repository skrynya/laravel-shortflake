<?php

namespace Skrynya\Laravel\Shortflake\Concerns;

use Illuminate\Database\Eloquent\Model;
use Skrynya\Laravel\Shortflake\Shortflake;

trait HasShortflakeId
{
    public function getIncrementing(): bool
    {
        return false;
    }

    public static function bootHasShortflakeId(): void
    {
        static::creating(function (Model $model): void {
            if ($model->getKey() === null) {
                $model->setAttribute($model->getKeyName(), app(Shortflake::class)->next());
            }
        });
    }
}
