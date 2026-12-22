<?php

namespace Skrynya\Laravel\Shortflake;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Queue\Failed\DatabaseUuidFailedJobProvider;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\ServiceProvider;
use LogicException;
use Skrynya\Laravel\Shortflake\Contracts\WorkerIdResolver;
use Skrynya\Laravel\Shortflake\Database\Schema\ShortflakeColumns;
use Skrynya\Laravel\Shortflake\Queue\ShortflakeDatabaseConnector;
use Skrynya\Laravel\Shortflake\Queue\ShortflakeFailedJobProvider;

final class ShortflakeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/shortflake.php', 'shortflake');
        ShortflakeColumns::register();

        $this->app->singleton(Shortflake::class, function (Application $app): Shortflake {
            $worker = config('shortflake.worker_id');
            $resolver = null;
            $resolverClass = config('shortflake.worker_id_resolver');
            if ($worker === null && is_string($resolverClass) && $resolverClass !== '') {
                $resolver = $app->make($resolverClass);
                if (! $resolver instanceof WorkerIdResolver) {
                    throw new LogicException('Shortflake worker resolver must implement WorkerIdResolver.');
                }
                $worker = $resolver->resolve();
            }

            return new Shortflake(
                $this->identity(config('shortflake.datacenter_id'), 'datacenter'),
                $this->identity($worker, 'worker'),
                Epoch::milliseconds(config('shortflake.epoch', Shortflake::DEFAULT_EPOCH)),
                workerIdLease: $resolver,
            );
        });

        // Use the explicit driver name, or opt in to replacing the standard database driver.
        $this->app->extend('queue', function (QueueManager $manager, Application $app): QueueManager {
            $connector = fn () => new ShortflakeDatabaseConnector($app->make('db'));
            $manager->addConnector('shortflake-database', $connector);
            if (config('shortflake.queue.database', false)) {
                $manager->addConnector('database', $connector);
            }

            return $manager;
        });

        $this->app->extend('queue.failer', function (FailedJobProviderInterface $provider, Application $app): FailedJobProviderInterface {
            if (! config('shortflake.queue.failed_jobs', false) || ! $provider instanceof DatabaseUuidFailedJobProvider) {
                return $provider;
            }

            return new ShortflakeFailedJobProvider(
                $app->make('db'),
                config('queue.failed.database'),
                config('queue.failed.table'),
            );
        });
    }

    private function identity(mixed $value, string $label): int
    {
        if (! is_int($value) && (! is_string($value) || ! preg_match('/^[0-9]{1,2}$/D', $value))) {
            throw new LogicException("Configure an exclusive Shortflake {$label} ID between 0 and 15.");
        }

        return (int) $value;
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/shortflake.php' => config_path('shortflake.php')], 'shortflake-config');
    }
}
