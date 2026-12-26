<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_steps', function (Blueprint $table) {
            $table->id();

            $table->foreignId('workflow_id')
                ->constrained('approval_workflows')
                ->cascadeOnDelete();

            $table->unsignedSmallInteger('step_order');

            $table->string('name', 150);

            $table->string('approver_role', 50);

            $table->foreignId('approver_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->boolean('is_required')->default(true);

            $table->timestamps();

            $table->unique(
                ['workflow_id', 'step_order'],
                'approval_steps_workflow_order_unique'
            );

            $table->index(
                ['approver_role', 'approver_user_id'],
                'approval_steps_approver_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_steps');
    }
};