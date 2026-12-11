<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deployments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->string('destination');
            $table->string('assigned_team')->nullable();
            $table->date('deployment_date')->index();
            $table->date('expected_return_date')->nullable();
            $table->text('purpose')->nullable();
            $table->string('status')->default('active')->index();
            $table->string('responsible_person')->nullable();
            $table->string('condition_before')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('borrower_type')->default('personnel');
            $table->string('borrower_name')->nullable();
            $table->string('borrower_contact')->nullable();
            $table->string('borrower_address')->nullable();
            $table->string('borrower_id_type')->nullable();
            $table->string('borrower_id_number')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable()->index();
            $table->text('deletion_reason')->nullable();

            $table->index('asset_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deployments');
    }
};
