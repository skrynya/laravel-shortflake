# Laravel Shortflake

English | [Українська](README.uk.md)

JavaScript-safe 53-bit Snowflake identifiers for Laravel 13. No database table, Redis counter, or persistent allocator state is required.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/skrynya/laravel-shortflake.svg?style=flat-square)](https://packagist.org/packages/skrynya/laravel-shortflake)
[![GitHub Tests Action Status](https://github.com/skrynya/laravel-shortflake/actions/workflows/tests.yml/badge.svg)](https://github.com/skrynya/laravel-shortflake/actions?query=workflow%3ATests+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/skrynya/laravel-shortflake.svg?style=flat-square)](https://packagist.org/packages/skrynya/laravel-shortflake)

## Identifier layout

| Field | Bits | Range |
| --- | --- | --- |
| Timestamp (milliseconds since epoch) | 41 | 0–2⁴¹−1 |
| Datacenter ID | 4 | 0–15 |
| Worker ID | 4 | 0–15 |
| Sequence | 4 | 0–15 |

The default epoch is 2019-04-01 00:00:00 UTC (`1554076800000`). The largest identifier is 9,007,199,254,740,991. Each worker can generate 16 identifiers per millisecond; across 256 distinct datacenter/worker combinations the aggregate capacity is 4096 per millisecond. Identifiers increase within a worker and are time-sortable across workers, not globally sequential.

## Installation

```bash
composer require skrynya/laravel-shortflake
php artisan vendor:publish --tag=shortflake-config
```

Requires 64-bit PHP 8.3+ and Laravel 13. There are no package migrations. The generator does not require a database connection.

## Configuration

Set a unique identity for each concurrent generator:

```dotenv
SHORTFLAKE_EPOCH=2019-04-01T00:00:00Z
SHORTFLAKE_DATACENTER_ID=0
SHORTFLAKE_WORKER_ID=1
```

The epoch is configured with `SHORTFLAKE_EPOCH`. Use `YYYY-MM-DD` (UTC midnight) or an ISO-8601 timestamp with an explicit timezone. Never change the epoch for an existing ID namespace after deployment.

Both IDs must be integers between 0 and 15. The pair, not just the server name or process ID, must be unique among concurrent writers. The package refuses to generate if a worker ID is not configured. Applications with PHP-FPM, multiple CLI processes, or multiple queue workers must assign different identities to concurrent executions.

The optional `worker_id_resolver` in `config/shortflake.php` may name a class implementing `Skrynya\Laravel\Shortflake\Contracts\WorkerIdResolver`. It must exclusively lease a worker ID for the generator lifetime. Fixed `worker_id` takes precedence. The generator retains the resolver object to maintain the lease.

The sequence is held only in the current PHP execution. On starting a generator and when its sequence is exhausted, it waits for the next millisecond. A detected backwards clock throws instead of generating. **Without a persistent high-water mark, clock rollback across process restarts or overlapping worker identities cannot be made collision-proof.** Keep clocks synchronized, avoid backwards time steps, and do not run two generators with the same identity concurrently. A reused worker identity must start after the old execution has stopped.

## Eloquent and migrations

```php
use Illuminate\Database\Eloquent\Model;
use Skrynya\Laravel\Shortflake\Concerns\HasShortflakeId;

class Item extends Model
{
    use HasShortflakeId;
}
```

```php
$table->snowflakeId();
```

The macro declares a bigint primary key without auto-increment. Custom primary key names are supported. The trait generates an ID on creation if a key has not been supplied. Query-builder and bulk inserts must generate IDs explicitly:

```php
use Skrynya\Laravel\Shortflake\Shortflake;

$id = app(Shortflake::class)->next();
$parts = app(Shortflake::class)->decode($id);
```

Explicitly supplied IDs are preserved.

The package implements the shared `skrynya/laravel-id-generator` contract through `Skrynya\Laravel\Shortflake\Identifiers\ShortflakeIdGenerator`. Consumers can configure this class directly, or bind the interface in their application service provider. The adapter delegates to the existing Shortflake singleton; it does not create a separate generator or worker identity.

```php
use Skrynya\Laravel\IdGenerator\Contracts\IdGenerator;
use Skrynya\Laravel\Shortflake\Identifiers\ShortflakeIdGenerator;

$this->app->singleton(IdGenerator::class, ShortflakeIdGenerator::class);
```

### Validating identifiers

Use the reusable Laravel validation rule for request, route or array-element IDs:

```php
use Skrynya\Laravel\Shortflake\Rules\ShortflakeId;

$request->validate([
    'organization_id' => ['required', new ShortflakeId],
    'parent_id' => ['nullable', new ShortflakeId],
    'item_ids' => ['array'],
    'item_ids.*' => [new ShortflakeId, 'distinct'],
]);
```

The rule validates positive integers up to `Shortflake::MAX` (inclusive), including integer strings from HTML forms and URL parameters. It rejects fractional values, booleans and out-of-range IDs. Standard Laravel validation messages are translated by the host application. Combine the rule with `required`, `nullable`, `sometimes`, `exists` or other rules as needed; it does not check record existence or authorization.

### Importing existing IDs or switching from the old allocator

Stop every writer, validate imported IDs, determine the highest timestamp encoded in any existing ID and ensure every writer's clock is strictly past it before enabling writes:

```php
app(Shortflake::class)->assertCanResumeAfter($maxImportedId);
```

The previous 41/12-bit layout has the same epoch and timestamp bits, so existing numeric identifiers remain valid. Its former low 12 bits are not historical datacenter/worker metadata. This check is local and read-only; repeat it on all writers. It cannot advance a global counter. No table is created for new installations; an old `shortflake_state` table may be removed by the host separately after completing cutover and reviewing its data.

## Database queues

For new database-backed queues, use `snowflakeId()` for `jobs.id` and `failed_jobs.id`. Keep the failed job UUID column unchanged. Configure the connection with driver `shortflake-database`, or enable `shortflake.queue.database` to replace the standard database connector. Enable `shortflake.queue.failed_jobs` only when the failed job driver is `database-uuids` and the table uses non-incrementing numeric IDs. Queue ID generation uses the same exclusive worker assignment.

Existing queue tables are not rewritten automatically.

## Tests

```bash
composer install
composer test
```

The generator is tested without a database; Eloquent and queue integration use isolated in-memory SQLite. The suite covers bit fields, clock rollback, sequence exhaustion, import cutover, rollback safety and concurrent PHP processes with distinct worker IDs. GitHub Actions runs on push and pull request with PHP 8.3, 8.4, 8.5 and 8.6.
