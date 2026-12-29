<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * mentions.read was never used: a mention is unread for as long as its row exists,
 * and reading or clearing mentions deletes the rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->allowNullTimestamps();

        Schema::table('mentions', function (Blueprint $table) {
            $table->dropColumn('read');
        });
    }

    public function down(): void
    {
        Schema::table('mentions', function (Blueprint $table) {
            $table->boolean('read')->default(false)->after('user_id');
        });
    }

    /**
     * Tables created before Laravel 5.3 (mentions dates from 2016) have
     * created_at/updated_at as NOT NULL DEFAULT '0000-00-00 00:00:00'. Laravel's strict
     * sql_mode rejects that default, and MySQL re-checks every column whenever it rebuilds
     * the table, so dropping any column fails. Changing both in one statement makes them
     * what timestamps() creates today, and leaves the stored dates alone.
     */
    private function allowNullTimestamps(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::statement('ALTER TABLE `mentions` MODIFY `created_at` TIMESTAMP NULL DEFAULT NULL, MODIFY `updated_at` TIMESTAMP NULL DEFAULT NULL');
    }
};
