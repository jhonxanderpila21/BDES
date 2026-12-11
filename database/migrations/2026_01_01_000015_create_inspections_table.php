<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->string('inspector')->nullable();
            $table->date('inspection_date');
            $table->enum('result', ['passed', 'failed', 'conditional_pass'])->default('passed');
            $table->text('findings')->nullable();
            $table->date('next_due_date')->nullable();
            $table->enum('status', ['scheduled', 'completed', 'overdue'])->default('scheduled');
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable()->index();
            $table->text('deletion_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspections');
    }
};
