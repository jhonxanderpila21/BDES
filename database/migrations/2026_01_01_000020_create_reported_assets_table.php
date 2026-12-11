<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reported_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->string('asset_category');
            $table->string('asset_name');
            $table->foreignId('reported_by')->constrained('users')->cascadeOnDelete();
            $table->string('reported_type')->index();
            $table->string('status')->default('Pending')->index();
            $table->string('location');
            $table->text('description')->nullable();
            $table->string('action')->nullable();
            $table->date('reported_date');
            $table->date('resolved_date')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable()->index();
            $table->text('deletion_reason')->nullable();

            $table->index('asset_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reported_assets');
    }
};
