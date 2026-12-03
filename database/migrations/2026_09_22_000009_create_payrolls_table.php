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
        Schema::create('payrolls', function (Blueprint $table) {
            $table->id();
            $table->string('payroll_number', 40)->unique();
            $table->string('payee_type', 20); // rider, user, staff
            $table->foreignId('rider_id')->nullable()->constrained('riders')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            // Historical employee snapshot columns
            $table->string('employee_name', 150);
            $table->string('employee_role', 80);
            $table->string('employee_contact', 120)->nullable();
            $table->decimal('wage_rate_snapshot', 10, 2)->nullable();

            // Salary period
            $table->date('period_start');
            $table->date('period_end');
            $table->string('period_label', 120)->nullable();

            // Compensation & deductions
            $table->decimal('basic_salary', 10, 2);
            $table->decimal('additional_compensation', 10, 2)->default(0);
            $table->string('additional_compensation_notes', 255)->nullable();
            $table->decimal('deductions', 10, 2)->default(0);
            $table->string('deduction_notes', 255)->nullable();
            $table->decimal('gross_pay', 10, 2);
            $table->decimal('net_pay', 10, 2);

            // Payment status & 1-to-1 financial expense integration
            $table->string('status', 20)->default('Unpaid'); // Unpaid, Paid
            $table->date('payment_date')->nullable();
            $table->string('payment_method', 50)->nullable();
            $table->string('reference_number', 100)->nullable();
            $table->foreignId('transaction_id')->nullable()->unique()->constrained('transactions')->nullOnDelete();
            $table->boolean('is_duplicate_override')->default(false);
            $table->text('notes')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index(['period_start', 'period_end']);
            $table->index(['payee_type', 'rider_id']);
            $table->index(['payee_type', 'user_id']);
            $table->index('payment_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payrolls');
    }
};
