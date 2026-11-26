<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('viewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('device_id', 64);
            $table->string('session_id', 64)->nullable(); // the play this answer came from (joins to video_analytics)

            $table->boolean('helpful');                  // Q1: Was this video helpful?
            $table->unsignedTinyInteger('rating');       // Q2: 1-5
            $table->text('improvement')->nullable();     // Q3: What could we improve?
            $table->timestamps();

            // One answer per viewer (device) per video; resubmitting updates it.
            $table->unique(['account_id', 'device_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_feedback');
    }
};
