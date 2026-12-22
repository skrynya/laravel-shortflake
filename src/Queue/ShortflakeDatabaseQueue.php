<?php

namespace Skrynya\Laravel\Shortflake\Queue;

use Illuminate\Queue\DatabaseQueue;
use Skrynya\Laravel\Shortflake\Shortflake;

class ShortflakeDatabaseQueue extends DatabaseQueue
{
    protected function buildDatabaseRecord($queue, $payload, $availableAt, $attempts = 0)
    {
        return ['id' => app(Shortflake::class)->next()] + parent::buildDatabaseRecord($queue, $payload, $availableAt, $attempts);
    }
}
