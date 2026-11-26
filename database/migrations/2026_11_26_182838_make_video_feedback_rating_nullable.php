<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Q1 ("Was this video helpful?") is saved on its own with one tap, so the
 * star rating may be filled in later or never.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_feedback', function (Blueprint $table) {
            $table->unsignedTinyInteger('rating')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('video_feedback', function (Blueprint $table) {
            $table->unsignedTinyInteger('rating')->nullable(false)->change();
        });
    }
};
