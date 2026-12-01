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
        Schema::create('new_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('new_categories')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(false);
            // In review -> Approved -> Delivered (App\Services\RoundLifecycle).
            // Approved by the client in the viewer (a user or a guest), or by staff
            // on the client's behalf.
            $table->boolean('is_approved')->default(false);
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by_guest')->nullable()->constrained('guests')->nullOnDelete();
            $table->text('approval_note')->nullable();
            $table->boolean('is_delivered')->default(false);
            $table->timestamp('delivered_at')->nullable();
            // The opening round of a project: sketches / storyboard, not creatives.
            $table->boolean('is_storyboard')->default(false);
            $table->timestamps();
        });

        // file_transfers is created before this table, so its round link is added here.
        Schema::table('file_transfers', function (Blueprint $table) {
            $table->foreign('feedback_id')->references('id')->on('new_feedback')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('file_transfers', fn (Blueprint $table) => $table->dropForeign(['feedback_id']));
        Schema::dropIfExists('new_feedback');
    }
};
