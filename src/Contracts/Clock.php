<?php

namespace Skrynya\Laravel\Shortflake\Contracts;

interface Clock
{
    public function milliseconds(): int;
}
