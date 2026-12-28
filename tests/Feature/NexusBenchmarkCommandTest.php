<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The benchmark command seeds and migrates its own scratch database,
 * so these tests deliberately do not use RefreshDatabase.
 */
class NexusBenchmarkCommandTest extends TestCase
{
    #[Test]
    public function it_benchmarks_before_and_after_the_migration_against_a_scratch_database(): void
    {
        $this->artisan('nexus:benchmark', [
            '--database' => 'testing_benchmark_test',
            '--posts' => 2000,
            '--iterations' => 1,
            '--fresh' => true,
        ])
            ->expectsOutputToContain('Using scratch database testing_benchmark_test')
            ->expectsOutputToContain('HTTP: Next topic (GET /leap, last subscription updated)')
            ->expectsOutputToContain('HTTP: Jump to unread posts (GET /topic, 30 unread)')
            ->expectsOutputToContain('posts_topic_id_deleted_at_created_at_index')
            ->assertSuccessful();
    }

    #[Test]
    public function it_refuses_a_database_that_is_not_a_scratch_database(): void
    {
        $this->artisan('nexus:benchmark', ['--database' => 'nexus'])
            ->expectsOutputToContain('must start with "testing"')
            ->assertFailed();
    }

    #[Test]
    public function it_refuses_the_app_database_even_when_it_looks_like_a_scratch_database(): void
    {
        config(['database.connections.mysql.database' => 'testing']);

        $this->artisan('nexus:benchmark', ['--database' => 'testing'])
            ->expectsOutputToContain('must start with "testing"')
            ->assertFailed();
    }

    #[Test]
    public function it_refuses_a_missing_migration(): void
    {
        $this->artisan('nexus:benchmark', [
            '--database' => 'testing_benchmark_test',
            '--migration' => 'database/migrations/does_not_exist.php',
        ])
            ->expectsOutputToContain('Migration not found')
            ->assertFailed();
    }

    #[Test]
    public function it_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('nexus:benchmark')
            ->expectsOutputToContain('Refusing to run in production.')
            ->assertFailed();
    }
}
