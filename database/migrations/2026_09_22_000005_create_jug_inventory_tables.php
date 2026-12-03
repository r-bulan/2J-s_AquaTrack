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
        Schema::create('jug_inventories', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('total_owned_jugs')->default(0);
            $table->unsignedInteger('damaged_jugs')->default(0);
            $table->unsignedInteger('missing_jugs')->default(0);
            $table->timestamp('last_reconciled_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('jug_inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jug_inventory_id')->constrained('jug_inventories')->restrictOnDelete();
            $table->string('movement_type', 50)->index();
            $table->string('target_bucket', 30); // total_owned, damaged, missing, available, customer, rider
            $table->integer('previous_quantity');
            $table->integer('quantity_change');
            $table->integer('new_quantity');
            $table->integer('previous_available');
            $table->integer('new_available');
            $table->text('reason');
            $table->date('movement_date')->index();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('customer_name')->nullable();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('delivery_id')->nullable()->constrained('deliveries')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recorded_by_name')->nullable();
            $table->timestamps();

            $table->index(['movement_date', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('jug_inventory_movements');
        Schema::dropIfExists('jug_inventories');
    }
};
