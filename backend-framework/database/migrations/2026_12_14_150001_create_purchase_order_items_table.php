<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('purchase_order_id')
                ->constrained()->cascadeOnDelete();

            $table->foreignId('quotation_item_id')
                ->constrained('quotation_items')->restrictOnDelete();

            $table->string('description', 255);
            $table->text('specifications')->nullable();
            $table->string('unit', 30)->default('unit');

            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_price', 15, 4);
            $table->decimal('total_price', 18, 4);

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(
                ['purchase_order_id', 'quotation_item_id'],
                'po_item_quotation_item_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
    }
};