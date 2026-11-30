<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A round can be the project's storyboard: the optional first step of the
 * journey in the flow view, before Round 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('new_feedback', function (Blueprint $table) {
            $table->boolean('is_storyboard')->default(false)->after('is_approved');
        });
    }

    public function down(): void
    {
        Schema::table('new_feedback', function (Blueprint $table) {
            $table->dropColumn('is_storyboard');
        });
    }
};
