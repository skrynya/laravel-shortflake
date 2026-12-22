<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Skrynya\Laravel\IdGenerator\Contracts\IdGenerator;
use Skrynya\Laravel\Shortflake\Epoch;
use Skrynya\Laravel\Shortflake\Identifiers\ShortflakeIdGenerator;
use Skrynya\Laravel\Shortflake\Shortflake;
use Symfony\Component\Process\Process;
use Tests\Fixtures\Example;
use Tests\Fixtures\FixedClock;

it('encodes and decodes the 41/4/4/4 bit layout without database state', function (): void {
    $clock = new FixedClock(Shortflake::DEFAULT_EPOCH_MS + 999);
    $generator = new Shortflake(3, 7, Shortflake::DEFAULT_EPOCH_MS, $clock);

    $a = $generator->next();
    $b = $generator->next();

    expect($a)->toBe((1000 << 12) | (3 << 8) | (7 << 4))
        ->and($b)->toBe($a + 1)
        ->and($generator->decode($b))->toBe([
            'timestamp_ms' => Shortflake::DEFAULT_EPOCH_MS + 1000,
            'datacenter_id' => 3, 'worker_id' => 7, 'sequence' => 1,
        ])
        ->and(Schema::hasTable('shortflake_state'))->toBeFalse();
});

it('waits for a new millisecond after sequence exhaustion', function (): void {
    $clock = new FixedClock(Shortflake::DEFAULT_EPOCH_MS + 999);
    $generator = new Shortflake(3, 8, Shortflake::DEFAULT_EPOCH_MS, $clock);
    for ($i = 0; $i <= 15; $i++) {
        $id = $generator->next();
        expect($generator->decode($id)['sequence'])->toBe($i);
    }

    $clock->advanceAfterRead = true;
    $next = $generator->decode($generator->next());
    expect($next['timestamp_ms'])->toBe(Shortflake::DEFAULT_EPOCH_MS + 1001)
        ->and($next['sequence'])->toBe(0);
});

it('does not reuse IDs across generator instances in the same execution', function (): void {
    $clock = new FixedClock(Shortflake::DEFAULT_EPOCH_MS + 2000);
    $first = new Shortflake(3, 9, Shortflake::DEFAULT_EPOCH_MS, $clock);
    $id = $first->next();
    $clock->advanceAfterRead = true;
    $second = new Shortflake(3, 9, Shortflake::DEFAULT_EPOCH_MS, $clock);
    $next = $second->next();
    expect($next)->toBeGreaterThan($id)
        ->and($first->next())->toBe($next + 1);
});

it('fails closed when the clock moves backwards during an execution', function (): void {
    $clock = new FixedClock(Shortflake::DEFAULT_EPOCH_MS + 2000);
    $generator = new Shortflake(3, 10, Shortflake::DEFAULT_EPOCH_MS, $clock);
    $generator->next();
    $clock->time -= 100;

    expect(fn () => $generator->next())->toThrow(RuntimeException::class, 'clock moved backwards');
});

it('rejects invalid identities and out-of-range timestamps and checks import cutovers', function (): void {
    expect(fn () => new Shortflake(-1, 0))->toThrow(InvalidArgumentException::class);
    expect(fn () => new Shortflake(0, 16))->toThrow(InvalidArgumentException::class);
    expect(fn () => new Shortflake(16, 0))->toThrow(InvalidArgumentException::class);
    $clock = new FixedClock(Shortflake::DEFAULT_EPOCH_MS - 1);
    $generator = new Shortflake(3, 11, Shortflake::DEFAULT_EPOCH_MS, $clock);
    expect(fn () => $generator->next())->toThrow(OverflowException::class);

    $clock->time = Shortflake::DEFAULT_EPOCH_MS + 10;
    $generator->assertCanResumeAfter(9 << 12);
    expect(fn () => $generator->assertCanResumeAfter(10 << 12))->toThrow(RuntimeException::class)
        ->and(fn () => $generator->assertCanResumeAfter(Shortflake::MAX + 1))->toThrow(OverflowException::class);
});

it('never reuses a reservation when the host transaction rolls back', function (): void {
    DB::beginTransaction();
    try {
        $record = Example::create(['name' => 'Rollback']);
        $id = $record->getKey();
    } finally {
        DB::rollBack();
    }

    $this->assertDatabaseMissing('shortflake_examples', ['external_id' => $id]);
    expect(Example::create(['name' => 'Next'])->getKey())->toBeGreaterThan($id);
});

it('preserves explicitly assigned IDs and supports a custom primary key', function (): void {
    $generated = Example::create(['name' => 'Generated']);
    $explicit = Example::create(['external_id' => 500, 'name' => 'Explicit']);

    expect($generated->getKey())->toBeInt()->toBeGreaterThan(0)->toBeLessThanOrEqual(Shortflake::MAX)
        ->and($generated->getIncrementing())->toBeFalse()
        ->and($explicit->getKey())->toBe(500);
});

it('allocates unique IDs across eight simultaneous PHP processes with distinct worker IDs', function (): void {
    $processes = [];
    for ($i = 0; $i < 8; $i++) {
        $process = new Process([PHP_BINARY, __DIR__.'/../Fixtures/worker.php', (string) $i]);
        $process->setTimeout(60);
        $process->start();
        $processes[] = $process;
    }

    $ids = [];
    try {
        foreach ($processes as $worker => $process) {
            $process->wait();
            expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
            $batch = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            expect(array_unique(array_map(fn ($id) => ($id >> 4) & 15, $batch)))->toBe([$worker]);
            array_push($ids, ...$batch);
        }
    } finally {
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop();
            }
        }
    }

    expect($ids)->toHaveCount(640)
        ->and(array_unique($ids))->toHaveCount(640)
        ->and(max($ids))->toBeLessThanOrEqual(Shortflake::MAX);
});

it('generates database queue and failed job identifiers and preserves the failed job UUID contract', function (): void {
    $queue = Queue::connection('database');
    $id = $queue->pushRaw('{}');
    expect((int) $id)->toBeGreaterThan(0)->toBeLessThanOrEqual(Shortflake::MAX);
    $this->assertDatabaseHas('jobs', ['id' => $id]);

    $uuid = (string) Str::uuid();
    $logged = app('queue.failer')->log('database', 'default', json_encode(['uuid' => $uuid]), new RuntimeException('synthetic failure'));

    expect($logged)->toBe($uuid)
        ->and((int) DB::table('failed_jobs')->where('uuid', $uuid)->value('id'))->toBeGreaterThan((int) $id)->toBeLessThanOrEqual(Shortflake::MAX);
});

it('requires an explicit worker identity or resolver', function (): void {
    config(['shortflake.worker_id' => null, 'shortflake.worker_id_resolver' => null]);
    app()->forgetInstance(Shortflake::class);

    expect(fn () => app(Shortflake::class))->toThrow(LogicException::class, 'worker ID');
});

it('parses readable UTC dates and ISO-8601 offsets without changing the default epoch', function (): void {
    expect(Epoch::milliseconds(Shortflake::DEFAULT_EPOCH))->toBe(Shortflake::DEFAULT_EPOCH_MS)
        ->and(Epoch::milliseconds('2019-04-01'))->toBe(Shortflake::DEFAULT_EPOCH_MS)
        ->and(Epoch::milliseconds('2019-04-01T02:00:00+02:00'))->toBe(Shortflake::DEFAULT_EPOCH_MS);

    foreach (['2019-02-30', '2019-04-01T00:00:00', '2019-04-01T00:00:00+16:00', '1969-12-31', '1554076800000', 1554076800000] as $bad) {
        expect(fn () => Epoch::milliseconds($bad))->toThrow(InvalidArgumentException::class);
    }
});

it('uses the readable epoch from Laravel configuration when generating identifiers', function (): void {
    config(['shortflake.epoch' => '2020-01-01T00:00:00Z', 'shortflake.worker_id' => 12]);
    app()->forgetInstance(Shortflake::class);
    $generator = app(Shortflake::class);
    $id = $generator->next();

    expect(($id >> 12) + Epoch::milliseconds('2020-01-01T00:00:00Z'))
        ->toBe($generator->decode($id)['timestamp_ms']);
});

it('shares the configured generator with other packages through the common contract', function (): void {
    app()->bind(IdGenerator::class, ShortflakeIdGenerator::class);
    $adapter = app(IdGenerator::class);
    $core = app(Shortflake::class);
    $first = $adapter->next();
    $second = $core->next();
    $third = app(IdGenerator::class)->next();

    expect($adapter)->toBeInstanceOf(IdGenerator::class)
        ->and($second)->toBeGreaterThan($first)
        ->and($third)->toBeGreaterThan($second)
        ->and($core->decode($third)['worker_id'])->toBe(15)
        ->and($core->decode($third)['datacenter_id'])->toBe(15);
});
