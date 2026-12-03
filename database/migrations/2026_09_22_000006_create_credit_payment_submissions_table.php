<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('credit_payment_submissions', function (Blueprint $table) {
            $table->id();
            $table->string('submission_number', 50)->unique();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->string('customer_name');
            $table->foreignId('credit_ledger_id')->constrained('credit_ledgers')->restrictOnDelete();
            $table->foreignId('credit_payment_id')->nullable()->unique()->constrained('credit_payments')->nullOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('payment_method', 50);
            $table->string('reference_number', 100);
            $table->string('proof_path', 255);
            $table->string('proof_original_name', 255)->nullable();
            $table->string('proof_mime_type', 100)->nullable();
            $table->unsignedBigInteger('proof_size')->nullable();
            $table->text('customer_notes')->nullable();
            $table->string('status', 30)->default('Pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reviewed_by_name')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_remarks')->nullable();
            $table->text('owner_notes')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credit_payment_submissions');
    }
};
