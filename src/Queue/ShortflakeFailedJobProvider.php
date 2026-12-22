<?php

namespace Skrynya\Laravel\Shortflake\Queue;

use Illuminate\Queue\Failed\DatabaseUuidFailedJobProvider;
use Illuminate\Support\Facades\Date;
use Skrynya\Laravel\Shortflake\Shortflake;

class ShortflakeFailedJobProvider extends DatabaseUuidFailedJobProvider
{
    public function log($connection, $queue, $payload, $exception)
    {
        $uuid = json_decode($payload, true)['uuid'];

        $this->getTable()->insert([
            'id' => app(Shortflake::class)->next(),
            'uuid' => $uuid,
            'connection' => $connection,
            'queue' => $queue,
            'payload' => $payload,
            'exception' => mb_convert_encoding((string) $exception, 'UTF-8'),
            'failed_at' => Date::now(),
        ]);

        return $uuid;
    }
}
