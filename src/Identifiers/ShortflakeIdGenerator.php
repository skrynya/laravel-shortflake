<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Shortflake\Identifiers;

use Skrynya\Laravel\IdGenerator\Contracts\IdGenerator;
use Skrynya\Laravel\Shortflake\Shortflake;

/** Delegates to the same configured Shortflake singleton as models and queues. */
class ShortflakeIdGenerator implements IdGenerator
{
    public function __construct(private readonly Shortflake $shortflake) {}

    public function next(): int
    {
        return $this->shortflake->next();
    }
}
