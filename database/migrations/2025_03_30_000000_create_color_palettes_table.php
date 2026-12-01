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
        Schema::create('color_palettes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // The combination in Sanzo Wada's "A Dictionary of Color Combinations".
            $table->unsignedSmallInteger('wada_no')->nullable();
            // Two accents (UI only; creatives are never tinted).
            $table->string('primary');
            $table->string('secondary');
            // Optional overrides; otherwise derived from the accents (lib/palette-theme.ts).
            $table->string('background', 7)->nullable();
            $table->string('text', 7)->nullable();
            $table->boolean('status')->default(0);
            // The theme used when neither the preview nor its client has one.
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('color_palettes');
    }
};
