<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('branch_user', function (Blueprint $table) {
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('user_id');

            $table->foreignId('assigned_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->primary(['branch_id', 'user_id']);

            $table->foreign(
                ['organization_id', 'branch_id'],
                'branch_user_branch_org_fk'
            )->references(
                ['organization_id', 'id']
            )->on('branches')->cascadeOnDelete();

            $table->foreign(
                ['organization_id', 'user_id'],
                'branch_user_org_user_fk'
            )->references(
                ['organization_id', 'user_id']
            )->on('organization_user')->cascadeOnDelete();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_user');
    }
};