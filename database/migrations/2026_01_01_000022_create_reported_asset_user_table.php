<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reported_asset_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reported_asset_id')->constrained('reported_assets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['reported_asset_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reported_asset_user');
    }
};
