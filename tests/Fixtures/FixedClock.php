<?php

namespace Tests\Fixtures;

use Skrynya\Laravel\Shortflake\Contracts\Clock;

final class FixedClock implements Clock
{
    public bool $advanceAfterRead = true;

    public function __construct(public int $time) {}

    public function milliseconds(): int
    {
        $value = $this->time;
        if ($this->advanceAfterRead) {
            $this->time++;
            $this->advanceAfterRead = false;
        }

        return $value;
    }
}
