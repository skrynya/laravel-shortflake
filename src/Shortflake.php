<?php

namespace Skrynya\Laravel\Shortflake;

use InvalidArgumentException;
use OverflowException;
use RuntimeException;
use Skrynya\Laravel\Shortflake\Clock\SystemClock;
use Skrynya\Laravel\Shortflake\Contracts\Clock;
use Skrynya\Laravel\Shortflake\Contracts\WorkerIdResolver;

/**
 * 41 timestamp bits, 4 datacenter bits, 4 worker bits, 4 sequence bits.
 * Counters exist only in the current PHP execution; no database or external state.
 */
final class Shortflake
{
    public const MAX = 9007199254740991;

    public const DEFAULT_EPOCH = '2019-04-01T00:00:00Z';

    public const DEFAULT_EPOCH_MS = 1554076800000;

    public const MAX_DATACENTER_ID = 15;

    public const MAX_WORKER_ID = 15;

    public const MAX_SEQUENCE = 15;

    private const TIMESTAMP_MAX = self::MAX >> 12;

    /** @var array<string, array{timestamp: int, sequence: int}> */
    private static array $counters = [];

    private bool $started = false;

    public function __construct(
        private readonly int $datacenterId,
        private readonly int $workerId,
        private readonly int $epochMs = self::DEFAULT_EPOCH_MS,
        private readonly Clock $clock = new SystemClock,
        private readonly ?WorkerIdResolver $workerIdLease = null,
    ) {
        if (PHP_INT_SIZE < 8 || $epochMs < 0) {
            throw new InvalidArgumentException('Shortflake requires 64-bit PHP and a nonnegative epoch.');
        }

        if ($datacenterId < 0 || $datacenterId > self::MAX_DATACENTER_ID
            || $workerId < 0 || $workerId > self::MAX_WORKER_ID) {
            throw new InvalidArgumentException('Shortflake datacenter and worker IDs must be between 0 and 15.');
        }
    }

    public function next(): int
    {
        $key = $this->epochMs.':'.$this->datacenterId.':'.$this->workerId;
        $counter = self::$counters[$key] ?? null;
        $timestamp = $this->timestamp();

        if ($counter !== null && $timestamp < $counter['timestamp']) {
            throw new RuntimeException('The Shortflake clock moved backwards.');
        }

        // A new execution must not generate in the same millisecond as a previous owner
        // of an exclusively assigned worker identity. No persistent high-water mark is kept.
        if (! $this->started) {
            $timestamp = $this->waitAfter($timestamp);
            $this->started = true;
        }

        $sequence = 0;
        if ($counter !== null && $timestamp === $counter['timestamp']) {
            if ($counter['sequence'] === self::MAX_SEQUENCE) {
                $timestamp = $this->waitAfter($timestamp);
            } else {
                $sequence = $counter['sequence'] + 1;
            }
        }

        self::$counters[$key] = ['timestamp' => $timestamp, 'sequence' => $sequence];

        return ($timestamp << 12) | ($this->datacenterId << 8) | ($this->workerId << 4) | $sequence;
    }

    /** Check a restore cutover; this never advances a persistent counter. */
    public function assertCanResumeAfter(int $maxImportedId): void
    {
        if ($maxImportedId < 0 || $maxImportedId > self::MAX) {
            throw new OverflowException('Imported ID is outside the 53-bit Shortflake range.');
        }

        if ($this->timestamp() <= ($maxImportedId >> 12)) {
            throw new RuntimeException('Wait until the clock is strictly past the highest imported timestamp before allowing writes.');
        }
    }

    /** @return array{timestamp_ms: int, datacenter_id: int, worker_id: int, sequence: int} */
    public function decode(int $id): array
    {
        if ($id < 0 || $id > self::MAX) {
            throw new OverflowException('ID is outside the 53-bit Shortflake range.');
        }

        return [
            'timestamp_ms' => ($id >> 12) + $this->epochMs,
            'datacenter_id' => ($id >> 8) & self::MAX_DATACENTER_ID,
            'worker_id' => ($id >> 4) & self::MAX_WORKER_ID,
            'sequence' => $id & self::MAX_SEQUENCE,
        ];
    }

    private function timestamp(): int
    {
        $elapsed = $this->clock->milliseconds() - $this->epochMs;
        if ($elapsed < 0 || $elapsed > self::TIMESTAMP_MAX) {
            throw new OverflowException('Shortflake timestamp is outside the supported range.');
        }

        return $elapsed;
    }

    private function waitAfter(int $previous): int
    {
        $deadline = hrtime(true) + 1_000_000_000;
        do {
            usleep(100);
            $timestamp = $this->timestamp();
            if ($timestamp < $previous) {
                throw new RuntimeException('The Shortflake clock moved backwards.');
            }
            if ($timestamp > $previous) {
                return $timestamp;
            }
        } while (hrtime(true) < $deadline);

        throw new RuntimeException('The Shortflake clock did not advance within one second.');
    }
}
