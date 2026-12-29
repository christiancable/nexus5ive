<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            // Covers the Topic 'with_most_recent_post' global scope, which runs a correlated
            // subquery for every topic loaded: WHERE topic_id = ? ORDER BY created_at DESC LIMIT 1
            // not if the later (topic_id, deleted_at, created_at) replacement is already there
            if (! Schema::hasIndex('posts', 'posts_topic_id_created_at_index')
                && ! Schema::hasIndex('posts', 'posts_topic_id_deleted_at_created_at_index')) {
                $table->index(['topic_id', 'created_at'], 'posts_topic_id_created_at_index');
            }

            // Covers TopicHelper::recentTopics (Latest Posts):
            // WHERE deleted_at IS NULL GROUP BY topic_id / MAX(id)
            if (! Schema::hasIndex('posts', 'posts_deleted_at_topic_id_id_index')) {
                $table->index(['deleted_at', 'topic_id', 'id'], 'posts_deleted_at_topic_id_id_index');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            if (Schema::hasIndex('posts', 'posts_deleted_at_topic_id_id_index')) {
                $table->dropIndex('posts_deleted_at_topic_id_id_index');
            }

            // a later migration replaces this one with (topic_id, deleted_at, created_at)
            if (Schema::hasIndex('posts', 'posts_topic_id_created_at_index')) {
                $table->dropIndex('posts_topic_id_created_at_index');
            }
        });
    }
};
