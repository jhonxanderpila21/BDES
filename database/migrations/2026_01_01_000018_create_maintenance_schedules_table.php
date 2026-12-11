<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->string('asset_type');
            $table->string('maintenance_task');
            $table->enum('interval_type', ['Monthly', 'Quarterly', 'Yearly'])->index();
            $table->integer('interval_days');
            $table->date('last_maintenance_date');
            $table->date('next_due_date')->index();
            $table->enum('status', ['Monitoring Only', 'Maintenance Due', 'Overdue'])->default('Monitoring Only')->index();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable()->index();
            $table->text('deletion_reason')->nullable();

            $table->index('asset_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_schedules');
    }
};
