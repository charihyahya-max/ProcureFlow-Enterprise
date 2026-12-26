<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('requester_id');

            $table->string('reference', 40);
            $table->string('title', 180);
            $table->text('description')->nullable();

            $table->decimal('amount', 18, 4);
            $table->char('currency', 3)->default('MAD');

            $table->string('status', 40)->default('Draft');
            $table->string('priority', 20)->default('Normal');
            $table->date('needed_by')->nullable();
            $table->timestamp('submitted_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // Branch must belong to the selected organization.
            $table->foreign(
                ['organization_id', 'branch_id'],
                'pr_org_branch_fk'
            )->references(
                ['organization_id', 'id']
            )->on('branches')->restrictOnDelete();

            // Department must belong to the selected branch.
            $table->foreign(
                ['branch_id', 'department_id'],
                'pr_branch_department_fk'
            )->references(
                ['branch_id', 'id']
            )->on('departments')->restrictOnDelete();

            // Requester must be a member of the same organization.
            $table->foreign(
                ['organization_id', 'requester_id'],
                'pr_org_requester_fk'
            )->references(
                ['organization_id', 'user_id']
            )->on('organization_user')->restrictOnDelete();

            $table->unique(
                ['organization_id', 'reference'],
                'pr_org_reference_unique'
            );

            $table->index(
                ['organization_id', 'branch_id', 'status', 'created_at'],
                'pr_org_branch_status_idx'
            );

            $table->index(
                ['department_id', 'status'],
                'pr_department_status_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_requests');
    }
};