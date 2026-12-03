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
        Schema::table('deliveries', function (Blueprint $table) {
            $table->timestamp('eta_start')->nullable()->after('delivery_date');
            $table->timestamp('eta_end')->nullable()->after('eta_start');
            $table->text('eta_notes')->nullable()->after('eta_end');
            $table->boolean('is_delayed')->default(false)->after('eta_notes');
            $table->timestamp('eta_updated_at')->nullable()->after('is_delayed');
            $table->foreignId('eta_updated_by_user_id')->nullable()->after('eta_updated_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('delivery_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained('deliveries')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('event_type', 40);
            $table->string('status', 40);
            $table->string('title', 150);
            $table->text('message');
            $table->timestamp('eta_start')->nullable();
            $table->timestamp('eta_end')->nullable();
            $table->boolean('is_delayed')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('updated_by_name', 120)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['delivery_id', 'created_at']);
            $table->index(['customer_id', 'read_at']);
            $table->index('order_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('delivery_updates');

        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('eta_updated_by_user_id');
            $table->dropColumn([
                'eta_start',
                'eta_end',
                'eta_notes',
                'is_delayed',
                'eta_updated_at',
            ]);
        });
    }
};
