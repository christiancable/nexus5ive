<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * mentions.read was never used: a mention is unread for as long as its row exists,
 * and reading or clearing mentions deletes the rows.
 */
return new class extends Migration
{
    public function up(): void
    {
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
};
