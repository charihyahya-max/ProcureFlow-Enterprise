<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('request_for_quotation_id')
                ->constrained('request_for_quotations')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('reference', 50);
            $table->string('status', 30)->default('Submitted');
            $table->decimal('total_amount', 15, 4)->default(0);
            $table->string('currency', 3)->default('MAD');
            $table->string('payment_terms', 180)->nullable();
            $table->unsignedInteger('delivery_days')->nullable();
            $table->date('valid_until')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'reference']);
            $table->unique(['request_for_quotation_id', 'supplier_id']);
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};