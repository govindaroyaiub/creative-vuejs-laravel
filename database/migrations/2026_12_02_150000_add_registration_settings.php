<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Self sign-up, controlled by a super_admin switch:
 *  - app_settings: small key/value store for app-wide switches
 *    (first: registration_open, off by default)
 *  - users.signed_up_at: set for people who registered themselves; only they
 *    must verify their email before using the app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('signed_up_at')->nullable()->after('email_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('signed_up_at'));
        Schema::dropIfExists('app_settings');
    }
};
