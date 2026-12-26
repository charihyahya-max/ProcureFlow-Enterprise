<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('supplier_code', 40);
            $table->string('name', 180);
            $table->string('contact_name', 180)->nullable();
            $table->string('email', 180)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('tax_identifier', 80)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('country', 100)->default('Morocco');
            $table->string('payment_terms', 100)->nullable();
            $table->string('status', 30)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'supplier_code'], 'suppliers_org_code_unique');
            $table->index(['organization_id', 'status'], 'suppliers_org_status_index');
            $table->index(['organization_id', 'name'], 'suppliers_org_name_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};