<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A round's history (App\Services\RoundLifecycle). The new_feedback columns
 * are the current state; these rows say how it got there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('round_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feedback_id')->constrained('new_feedback')->cascadeOnDelete();
            // approved | marked_approved | withdrawn | issue_reported | delivered | delivery_withdrawn
            $table->string('type', 32);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('guest_id')->nullable()->constrained('guests')->nullOnDelete();
            $table->text('note')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['feedback_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('round_events');
    }
};
