<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();

            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('purchase_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('request_for_quotation_id')
                ->constrained('request_for_quotations')->restrictOnDelete();
            $table->foreignId('quotation_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->string('reference', 50);
            $table->string('status', 30)->default('Draft');

            $table->char('currency', 3)->default('MAD');
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('tax_amount', 18, 4)->default(0);
            $table->decimal('total_amount', 18, 4)->default(0);

            $table->text('payment_terms')->nullable();
            $table->unsignedInteger('delivery_days')->nullable();
            $table->date('expected_delivery_date')->nullable();

            $table->timestamp('issued_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->text('cancellation_reason')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(
                ['organization_id', 'reference'],
                'po_org_reference_unique'
            );

            $table->index(
                ['organization_id', 'branch_id', 'status'],
                'po_org_branch_status_idx'
            );

            $table->index(
                ['organization_id', 'supplier_id'],
                'po_org_supplier_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};