<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_request_approvals', function (Blueprint $table) {
            $table->id();

            $table->foreignId('organization_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('purchase_request_id')
                ->constrained('purchase_requests')
                ->cascadeOnDelete();

            $table->foreignId('workflow_id')
                ->constrained('approval_workflows')
                ->restrictOnDelete();

            // Nullable so approval history survives step deletion.
            $table->foreignId('approval_step_id')
                ->nullable()
                ->constrained('approval_steps')
                ->nullOnDelete();

            // Snapshot of the step at the time the request was submitted.
            $table->unsignedSmallInteger('step_order');
            $table->string('step_name', 150);
            $table->string('approver_role', 50);

            $table->foreignId('assigned_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('decided_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('status', 30)->default('Pending');

            $table->text('comments')->nullable();

            $table->timestamp('decided_at')->nullable();

            $table->timestamps();

            $table->unique(
                ['purchase_request_id', 'step_order'],
                'purchase_request_approvals_request_step_unique'
            );

            $table->index(
                ['organization_id', 'status'],
                'purchase_request_approvals_org_status_index'
            );

            $table->index(
                ['assigned_user_id', 'status'],
                'purchase_request_approvals_assignee_status_index'
            );

            $table->index(
                ['organization_id', 'purchase_request_id'],
                'purchase_request_approvals_org_request_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_request_approvals');
    }
};