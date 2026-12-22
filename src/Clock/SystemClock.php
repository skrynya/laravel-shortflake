<?php

namespace Skrynya\Laravel\Shortflake\Clock;

use Skrynya\Laravel\Shortflake\Contracts\Clock;

final class SystemClock implements Clock
{
    public function milliseconds(): int
    {
        return (int) floor(microtime(true) * 1000);
    }
}
