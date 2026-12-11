<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_needs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->string('asset_type');
            $table->string('requirement');
            $table->enum('unit', ['Liters', 'Units'])->index();
            $table->decimal('maximum_capacity', 10, 2);
            $table->decimal('minimum_level', 10, 2)->default(0);
            $table->decimal('current_level', 10, 2)->default(0);
            $table->enum('status', ['Monitoring Only', 'Requires Maintenance', 'Under Maintenance'])->default('Monitoring Only')->index();
            $table->timestamps();

            $table->index('asset_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_needs');
    }
};
