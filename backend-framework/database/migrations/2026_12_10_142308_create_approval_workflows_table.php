<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_workflows', function (Blueprint $table) {
            $table->id();

            $table->foreignId('organization_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('branch_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->foreignId('department_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->string('name', 150);
            $table->text('description')->nullable();

            $table->decimal('min_amount', 18, 4)->nullable();
            $table->decimal('max_amount', 18, 4)->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique(
                ['organization_id', 'name'],
                'approval_workflows_org_name_unique'
            );

            $table->index(
                ['organization_id', 'is_active'],
                'approval_workflows_org_active_index'
            );

            $table->index(
                ['organization_id', 'branch_id', 'department_id'],
                'approval_workflows_scope_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_workflows');
    }
};