<?php

namespace Skrynya\Laravel\Shortflake\Queue;

use Illuminate\Database\Connection;
use Illuminate\Queue\Connectors\DatabaseConnector;
use LogicException;

class ShortflakeDatabaseConnector extends DatabaseConnector
{
    public function connect(array $config)
    {
        $database = $this->connections->connection($config['connection'] ?? null);
        if (! $database instanceof Connection) {
            throw new LogicException('The Shortflake database queue requires a Laravel database connection.');
        }

        return new ShortflakeDatabaseQueue(
            $database,
            $config['table'],
            $config['queue'],
            $config['retry_after'] ?? 60,
            $config['after_commit'] ?? null,
        );
    }
}
