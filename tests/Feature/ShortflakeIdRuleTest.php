<?php

use Illuminate\Support\Facades\Validator;
use Skrynya\Laravel\Shortflake\Rules\ShortflakeId;
use Skrynya\Laravel\Shortflake\Shortflake;

it('accepts positive 53-bit identifiers as integers and form strings', function (int|string $id) {
    expect(Validator::make(['id' => $id], ['id' => ['required', new ShortflakeId]])->passes())->toBeTrue();
})->with([
    1, '1', 123456789, '123456789', Shortflake::MAX, (string) Shortflake::MAX,
]);

it('rejects values outside the identifier range and invalid types without coercion', function (mixed $id) {
    expect(Validator::make(['id' => $id], ['id' => ['required', new ShortflakeId]])->fails())->toBeTrue();
})->with([
    'zero' => [0],
    'negative' => [-1],
    'above maximum' => [Shortflake::MAX + 1],
    'oversized string' => [(string) (Shortflake::MAX + 1)],
    'overflow string' => ['999999999999999999999999999'],
    'fraction' => [1.5],
    'whole float' => [1.0],
    'boolean' => [true],
    'boolean false' => [false],
    'decimal string' => ['1.0'],
    'exponent string' => ['1e3'],
    'hex string' => ['0x10'],
    'nonnumeric' => ['abc'],
    'null' => [null],
    'array' => [[1]],
]);

it('combines with required, nullable, sometimes and array element validation', function () {
    $rule = new ShortflakeId;
    expect(Validator::make([], ['id' => ['required', $rule]])->fails())->toBeTrue()
        ->and(Validator::make(['id' => null], ['id' => ['nullable', $rule]])->passes())->toBeTrue()
        ->and(Validator::make([], ['id' => ['sometimes', $rule]])->passes())->toBeTrue()
        ->and(Validator::make(['ids' => [1, '2']], ['ids' => ['required', 'array'], 'ids.*' => [$rule]])->passes())->toBeTrue()
        ->and(Validator::make(['ids' => [1, Shortflake::MAX + 1]], ['ids' => ['required', 'array'], 'ids.*' => [$rule]])->errors()->has('ids.1'))->toBeTrue();
});

it('uses the application validation translations and limit placeholders', function () {
    app('translator')->addLines([
        'validation.integer' => 'ID: ціле число.',
        'validation.min.numeric' => 'ID: мінімум :min.',
        'validation.max.numeric' => 'ID: максимум :max.',
    ], 'uk');
    app()->setLocale('uk');
    $message = fn ($value) => Validator::make(['id' => $value], ['id' => [new ShortflakeId]])->errors()->first('id');

    expect($message('bad'))->toBe('ID: ціле число.')
        ->and($message(0))->toBe('ID: мінімум 1.')
        ->and($message(Shortflake::MAX + 1))->toBe('ID: максимум '.Shortflake::MAX.'.');
});
