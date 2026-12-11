<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reported_asset_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reported_asset_id')->constrained('reported_assets')->cascadeOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('reported_asset_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reported_asset_status_histories');
    }
};
