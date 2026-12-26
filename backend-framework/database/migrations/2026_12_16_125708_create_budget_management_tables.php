
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Composite unique keys allow MySQL to enforce
         * organization ownership across financial relations.
         */
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->unique(
                ['organization_id', 'id'],
                'pr_org_id_unique'
            );
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->unique(
                ['organization_id', 'id'],
                'po_org_id_unique'
            );
        });

        // 1. Annual budgets
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('organization_id');
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('code', 40);
            $table->string('name', 180);
            $table->unsignedSmallInteger('fiscal_year');
            $table->char('currency', 3)->default('MAD');

            $table->date('starts_on');
            $table->date('ends_on');

            $table->string('status', 20)->default('Draft');

            $table->timestamps();

            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();

            $table->unique(
                ['organization_id', 'code'],
                'budgets_org_code_unique'
            );

            $table->unique(
                ['organization_id', 'fiscal_year'],
                'budgets_org_year_unique'
            );

            $table->unique(
                ['organization_id', 'id'],
                'budgets_org_id_unique'
            );

            $table->index(
                ['organization_id', 'status', 'fiscal_year'],
                'budgets_org_status_year_idx'
            );
        });

        // 2. Budget categories / lines
        Schema::create('budget_lines', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('budget_id');

            $table->string('code', 40);
            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->string('category', 80)->nullable();
            $table->string('status', 20)->default('Active');

            $table->timestamps();

            $table->foreign(
                ['organization_id', 'budget_id'],
                'budget_lines_org_budget_fk'
            )->references(
                ['organization_id', 'id']
            )->on('budgets')->restrictOnDelete();

            $table->unique(
                ['budget_id', 'code'],
                'budget_lines_budget_code_unique'
            );

            $table->unique(
                ['organization_id', 'id'],
                'budget_lines_org_id_unique'
            );

            $table->index(
                ['organization_id', 'budget_id', 'status'],
                'budget_lines_org_budget_status_idx'
            );
        });

        // 3. Budget allocations by branch / department
        Schema::create('budget_allocations', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('budget_line_id');

            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();

            $table->decimal('allocated_amount', 18, 4);

            $table->string('status', 20)->default('Active');
            $table->text('notes')->nullable();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->foreign(
                ['organization_id', 'budget_line_id'],
                'budget_allocations_org_line_fk'
            )->references(
                ['organization_id', 'id']
            )->on('budget_lines')->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'branch_id'],
                'budget_allocations_org_branch_fk'
            )->references(
                ['organization_id', 'id']
            )->on('branches')->restrictOnDelete();

            $table->foreign(
                ['branch_id', 'department_id'],
                'budget_allocations_branch_dept_fk'
            )->references(
                ['branch_id', 'id']
            )->on('departments')->restrictOnDelete();

            $table->unique(
                ['budget_line_id', 'branch_id', 'department_id'],
                'budget_allocations_scope_unique'
            );

            $table->unique(
                ['organization_id', 'id'],
                'budget_allocations_org_id_unique'
            );

            $table->index(
                ['organization_id', 'branch_id', 'status'],
                'budget_allocations_org_branch_status_idx'
            );
        });

        // 4. Reservations against approved purchase requests
        Schema::create('budget_commitments', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('budget_allocation_id');
            $table->unsignedBigInteger('purchase_request_id');

            $table->decimal('amount', 18, 4);

            $table->string('status', 20)->default('Reserved');

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('released_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('released_at')->nullable();
            $table->string('release_reason', 500)->nullable();

            $table->timestamps();

            $table->foreign(
                ['organization_id', 'budget_allocation_id'],
                'budget_commitments_org_allocation_fk'
            )->references(
                ['organization_id', 'id']
            )->on('budget_allocations')->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'purchase_request_id'],
                'budget_commitments_org_pr_fk'
            )->references(
                ['organization_id', 'id']
            )->on('purchase_requests')->restrictOnDelete();

            $table->unique(
                'purchase_request_id',
                'budget_commitments_pr_unique'
            );

            $table->index(
                ['organization_id', 'status'],
                'budget_commitments_org_status_idx'
            );

            $table->index(
                ['budget_allocation_id', 'status'],
                'budget_commitments_allocation_status_idx'
            );
        });

        // 5. Actual financial ledger
        Schema::create('budget_transactions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('budget_allocation_id');

            $table->unsignedBigInteger('purchase_request_id')->nullable();
            $table->unsignedBigInteger('purchase_order_id')->nullable();

            $table->string('reference', 80);
            $table->string('transaction_type', 30);

            // Always store a positive amount.
            // The transaction type determines its financial meaning.
            $table->decimal('amount', 18, 4);

            $table->date('transaction_date');
            $table->string('description', 500)->nullable();

            $table->string('status', 20)->default('Posted');

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->foreign(
                ['organization_id', 'budget_allocation_id'],
                'budget_transactions_org_allocation_fk'
            )->references(
                ['organization_id', 'id']
            )->on('budget_allocations')->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'purchase_request_id'],
                'budget_transactions_org_pr_fk'
            )->references(
                ['organization_id', 'id']
            )->on('purchase_requests')->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'purchase_order_id'],
                'budget_transactions_org_po_fk'
            )->references(
                ['organization_id', 'id']
            )->on('purchase_orders')->restrictOnDelete();

            $table->unique(
                ['organization_id', 'reference'],
                'budget_transactions_org_reference_unique'
            );

            $table->index(
                ['organization_id', 'transaction_date', 'status'],
                'budget_transactions_org_date_status_idx'
            );

            $table->index(
                ['budget_allocation_id', 'transaction_type'],
                'budget_transactions_allocation_type_idx'
            );
        });

        // 6. Transfers between allocations
        Schema::create('budget_transfers', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('organization_id');

            $table->unsignedBigInteger('from_allocation_id');
            $table->unsignedBigInteger('to_allocation_id');

            $table->decimal('amount', 18, 4);

            $table->string('status', 20)->default('Draft');
            $table->string('reason', 500);

            $table->foreignId('requested_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('decided_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('decided_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->timestamps();

            $table->foreign(
                ['organization_id', 'from_allocation_id'],
                'budget_transfers_org_from_fk'
            )->references(
                ['organization_id', 'id']
            )->on('budget_allocations')->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'to_allocation_id'],
                'budget_transfers_org_to_fk'
            )->references(
                ['organization_id', 'id']
            )->on('budget_allocations')->restrictOnDelete();

            $table->index(
                ['organization_id', 'status', 'created_at'],
                'budget_transfers_org_status_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_transfers');
        Schema::dropIfExists('budget_transactions');
        Schema::dropIfExists('budget_commitments');
        Schema::dropIfExists('budget_allocations');
        Schema::dropIfExists('budget_lines');
        Schema::dropIfExists('budgets');

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropUnique('po_org_id_unique');
        });

        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->dropUnique('pr_org_id_unique');
        });
    }
};
