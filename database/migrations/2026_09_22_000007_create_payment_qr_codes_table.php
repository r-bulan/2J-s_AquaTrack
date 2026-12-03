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
        Schema::create('payment_qr_codes', function (Blueprint $table) {
            $table->id();
            $table->string('provider_name', 100);
            $table->string('account_name', 150)->nullable();
            $table->string('account_number', 100)->nullable();
            $table->text('instructions')->nullable();
            $table->string('qr_image_path', 255);
            $table->string('qr_original_name', 255)->nullable();
            $table->string('qr_mime_type', 100)->nullable();
            $table->unsignedBigInteger('qr_size')->nullable();
            $table->boolean('is_enabled')->default(true)->index();
            $table->unsignedInteger('display_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('credit_payment_submissions', function (Blueprint $table) {
            $table->foreignId('payment_qr_code_id')
                ->nullable()
                ->after('credit_ledger_id')
                ->constrained('payment_qr_codes')
                ->nullOnDelete();

            $table->string('reference_number', 100)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('credit_payment_submissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_qr_code_id');
        });

        Schema::dropIfExists('payment_qr_codes');
    }
};
