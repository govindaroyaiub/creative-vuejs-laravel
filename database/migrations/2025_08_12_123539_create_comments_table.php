<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comments on one creative of one round (App\Http\Controllers\ReviewController).
 * Replies point at their thread; the author is a user or a guest.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('preview_id')->constrained('new_previews')->cascadeOnDelete();
            $table->foreignId('feedback_id')->constrained('new_feedback')->cascadeOnDelete();
            $table->string('asset_type', 16); // banner | video | social | gif
            $table->unsignedBigInteger('asset_id');
            $table->foreignId('parent_id')->nullable()->constrained('comments')->cascadeOnDelete();
            $table->text('body');
            // A video comment can point at a moment (seconds).
            $table->decimal('timecode', 8, 2)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('guest_id')->nullable()->constrained('guests')->nullOnDelete();
            // Team only: a top-level comment dealt with.
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['feedback_id', 'asset_type', 'asset_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
    }
};
