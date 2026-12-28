<?php

namespace Tests;

use App\Models\Theme;
use Illuminate\Foundation\Testing\DatabaseTruncation;

/**
 * Base test case for browser tests.
 *
 * Browser tests can't run inside a transaction (the browser's requests use their own
 * connection), so the tables are truncated instead. DatabaseTruncation only truncates
 * before each test, which left the last browser test's rows behind for any suite run after
 * this one in the same process (CI runs every suite in one `php artisan test`), where
 * RefreshDatabase tests then found extra sections. So the tables are truncated after each
 * test too, leaving the database as the migrations made it.
 *
 * The default theme is seeded by a migration rather than a seeder, so it is recreated
 * after each truncation.
 */
abstract class BrowserTestCase extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedDefaultTheme();
    }

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();
        $this->seedDefaultTheme();

        parent::tearDown();
    }

    private function seedDefaultTheme(): void
    {
        Theme::firstOrCreate(
            ['name' => 'Default'],
            ['path' => 'resources/sass/app.scss']
        );
    }
}
