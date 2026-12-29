<?php

namespace Tests\Feature\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Production's mentions table predates nullable timestamps: created_at and updated_at are
 * NOT NULL DEFAULT '0000-00-00 00:00:00', which Laravel's strict mode rejects on any rebuild.
 */
class DropReadFromMentionsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Schema changes commit implicitly in MySQL, so this test can't run inside a transaction.
     *
     * @return array<int, string|null>
     */
    protected function connectionsToTransact(): array
    {
        return [];
    }

    #[Test]
    public function it_drops_read_from_a_legacy_mentions_table_and_keeps_its_rows(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Zero-date defaults only exist on MySQL and MariaDB.');
        }

        $migration = $this->migration();
        $migration->down();
        $this->makeTimestampsLikeProduction();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $id = DB::table('mentions')->insertGetId([
            'post_id' => 999999, 'user_id' => 999999, 'read' => false,
            'created_at' => '2016-08-01 12:34:56', 'updated_at' => '2016-08-02 12:34:56',
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        try {
            $migration->up();

            $this->assertFalse(Schema::hasColumn('mentions', 'read'));
            $this->assertSame('2016-08-01 12:34:56', (string) DB::table('mentions')->where('id', $id)->value('created_at'));
            $this->assertSame('2016-08-02 12:34:56', (string) DB::table('mentions')->where('id', $id)->value('updated_at'));
            $this->assertSame(['YES', 'YES'], DB::table('information_schema.columns')
                ->where('table_schema', DB::getDatabaseName())
                ->where('table_name', 'mentions')
                ->whereIn('column_name', ['created_at', 'updated_at'])
                ->pluck('is_nullable')->all());
        } finally {
            DB::table('mentions')->where('id', $id)->delete();
        }
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_28_215717_drop_read_from_mentions_table.php');
    }

    /**
     * Zero-date defaults can only be created with strict mode off, as they were in 2016.
     */
    private function makeTimestampsLikeProduction(): void
    {
        $sqlMode = DB::scalar('SELECT @@SESSION.sql_mode');
        DB::statement("SET SESSION sql_mode = ''");
        DB::statement("ALTER TABLE `mentions` MODIFY `created_at` TIMESTAMP NOT NULL DEFAULT '0000-00-00 00:00:00', MODIFY `updated_at` TIMESTAMP NOT NULL DEFAULT '0000-00-00 00:00:00'");
        DB::statement('SET SESSION sql_mode = ?', [$sqlMode]);
    }
}
