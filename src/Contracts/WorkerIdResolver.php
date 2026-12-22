<?php

namespace Skrynya\Laravel\Shortflake\Contracts;

interface WorkerIdResolver
{
    /** Return an exclusively assigned worker ID for the generator's entire lifetime. */
    public function resolve(): int;
}
