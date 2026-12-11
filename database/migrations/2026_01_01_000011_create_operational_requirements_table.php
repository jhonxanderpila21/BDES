<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operational_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_type_id')->nullable()->constrained('asset_types')->cascadeOnDelete();
            $table->string('requirement_type');
            $table->text('description');
            $table->string('unit');
            $table->decimal('current_level', 10, 2)->default(0);
            $table->decimal('minimum_level', 10, 2)->default(0);
            $table->decimal('maximum_capacity', 10, 2);
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable()->index();
            $table->text('deletion_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_requirements');
    }
};
