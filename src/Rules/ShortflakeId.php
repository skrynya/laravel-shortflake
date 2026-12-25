<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Shortflake\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Skrynya\Laravel\Shortflake\Shortflake;

/** Validate a positive, JavaScript-safe Shortflake identifier without querying storage. */
final class ShortflakeId implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Form and route values may be numeric strings; do not coerce floats, booleans or arrays.
        $id = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;

        if ($id === false) {
            $fail('validation.integer')->translate();

            return;
        }

        if ($id < 1) {
            $fail('validation.min.numeric')->translate(['min' => 1]);

            return;
        }

        if ($id > Shortflake::MAX) {
            $fail('validation.max.numeric')->translate(['max' => Shortflake::MAX]);
        }
    }
}
