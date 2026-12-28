<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-topic "latest post" lookups filter on topic_id AND deleted_at IS NULL (every Eloquent
 * Post query does), then order by time or created_at. With only (topic_id, time) and
 * (topic_id, created_at), MariaDB prefers (deleted_at, topic_id, id) because it matches two
 * equality columns, and then reads and filesorts every post of the topic: on a busy topic,
 * all of them. Putting deleted_at second lets the lookup stop at the first row.
 *
 * Used by the Topic 'with_most_recent_post' global scope (every topics query) and
 * Topic::scopeWithLatestPostTime (the search menu's tree).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->swap(
            add: ['posts_topic_id_deleted_at_time_index' => ['topic_id', 'deleted_at', 'time'],
                'posts_topic_id_deleted_at_created_at_index' => ['topic_id', 'deleted_at', 'created_at']],
            drop: ['posts_topic_id_time_index', 'posts_topic_id_created_at_index'],
        );
    }

    public function down(): void
    {
        $this->swap(
            add: ['posts_topic_id_time_index' => ['topic_id', 'time'],
                'posts_topic_id_created_at_index' => ['topic_id', 'created_at']],
            drop: ['posts_topic_id_deleted_at_time_index', 'posts_topic_id_deleted_at_created_at_index'],
        );
    }

    /**
     * Adds the new indexes before dropping the old ones, so topic_id (a foreign key) always has
     * an index. Skips any already in the state wanted, because nexus:benchmark rolls back and
     * re-applies migrations on their own, out of order.
     *
     * @param  array<string, list<string>>  $add
     * @param  list<string>  $drop
     */
    private function swap(array $add, array $drop): void
    {
        Schema::table('posts', function (Blueprint $table) use ($add) {
            foreach ($add as $name => $columns) {
                if (! Schema::hasIndex('posts', $name)) {
                    $table->index($columns, $name);
                }
            }
        });

        Schema::table('posts', function (Blueprint $table) use ($drop) {
            foreach ($drop as $name) {
                if (Schema::hasIndex('posts', $name)) {
                    $table->dropIndex($name);
                }
            }
        });
    }
};
