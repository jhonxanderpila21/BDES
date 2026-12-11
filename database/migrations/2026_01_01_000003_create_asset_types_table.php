<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('asset_categories')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('serialized')->default(false);
            $table->boolean('borrowable')->default(false);
            $table->boolean('requires_maintenance')->default(false);
            $table->boolean('requires_inspection')->default(false);
            $table->boolean('has_accessories')->default(false);
            $table->boolean('has_attachments')->default(false);
            $table->boolean('requires_operational_requirements')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable()->index();
            $table->text('deletion_reason')->nullable();

            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_types');
    }
};
