<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The files of a delivered transfer (App\Services\Delivery\DeliveryBuilder):
 * one row per mother zip, with where it came from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_transfer_id')->constrained()->cascadeOnDelete();
            $table->string('folder')->default('');
            $table->string('name');
            $table->string('path');
            $table->string('kind', 16)->default('main'); // main | backup | companion | bundle
            $table->unsignedBigInteger('size')->default(0);
            $table->string('source_type', 16)->nullable(); // banner | gif | video | social
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_transfer_items');
    }
};
