<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Skrynya\Laravel\Shortflake\ShortflakeServiceProvider;

abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app): array
    {
        return [ShortflakeServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'shortflake_test');
        $app['config']->set('database.connections.shortflake_test', [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]);
        $app['config']->set('shortflake.datacenter_id', 15);
        $app['config']->set('shortflake.worker_id', 15);
        $app['config']->set('shortflake.queue.database', true);
        $app['config']->set('shortflake.queue.failed_jobs', true);
        $app['config']->set('queue.default', 'database');
        $app['config']->set('queue.connections.database', [
            'driver' => 'database', 'connection' => 'shortflake_test', 'table' => 'jobs', 'queue' => 'default',
        ]);
        $app['config']->set('queue.failed', [
            'driver' => 'database-uuids', 'database' => 'shortflake_test', 'table' => 'failed_jobs',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('shortflake_examples', function (Blueprint $table): void {
            $table->snowflakeId('external_id');
            $table->string('name');
        });
        Schema::create('jobs', function (Blueprint $table): void {
            $table->snowflakeId();
            $table->string('queue');
            $table->longText('payload');
            $table->unsignedSmallInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        Schema::create('failed_jobs', function (Blueprint $table): void {
            $table->snowflakeId();
            $table->string('uuid')->unique();
            $table->string('connection');
            $table->string('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }
}
