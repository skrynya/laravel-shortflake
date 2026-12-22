<?php

return [
    'epoch' => env('SHORTFLAKE_EPOCH', '2019-04-01T00:00:00Z'),
    'datacenter_id' => env('SHORTFLAKE_DATACENTER_ID', 0),
    'worker_id' => env('SHORTFLAKE_WORKER_ID'),
    // Optional resolver must ensure exclusive worker IDs across concurrent executions.
    'worker_id_resolver' => null,
    'queue' => [
        'database' => false,
        'failed_jobs' => false,
    ],
];
