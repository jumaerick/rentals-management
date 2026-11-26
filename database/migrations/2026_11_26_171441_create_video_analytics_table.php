<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_analytics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('viewer_id')->nullable()->constrained('users')->nullOnDelete();

            // One row per playback session (one page load that pressed play).
            $table->string('session_id', 64);
            // Anonymous per-browser id kept in localStorage; "unique viewers" = distinct device per day.
            $table->string('device_id', 64);
            $table->date('view_date');

            $table->unsignedInteger('seconds_watched')->default(0); // media seconds actually played
            $table->unsignedInteger('max_position')->default(0);    // furthest point reached (incl. seeks)
            $table->unsignedInteger('last_position')->default(0);   // where the viewer left = drop-off point
            $table->unsignedInteger('duration')->default(0);
            $table->json('watched_buckets')->nullable();            // sorted segment indexes actually played
            $table->boolean('completed')->default(false);
            $table->timestamps();

            $table->unique(['account_id', 'session_id']);
            $table->index(['account_id', 'view_date', 'device_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_analytics');
    }
};
