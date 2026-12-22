<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected array $branchScopedTables = [
        'users',
        'product_batches',
        'sales',
        'grns',
        'sale_returns',
        'purchase_returns',
        'stock_adjustments',
    ];

    public function up(): void
    {
        // 1. Branches table (multiple locations per Pharmacy Tenant / Shop Owner)
        if (!Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('name', 150);
                $table->string('code', 40);
                $table->string('phone', 50)->nullable();
                $table->string('address', 255)->nullable();
                $table->boolean('is_main')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['tenant_id', 'code'], 'branches_tenant_code_unique');
            });
        }

        // 2. Add branch_id to operational & user tables
        foreach ($this->branchScopedTables as $tableName) {
            if (Schema::hasTable($tableName) && !Schema::hasColumn($tableName, 'branch_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->foreignId('branch_id')->nullable()->after('tenant_id')->constrained('branches')->nullOnDelete();
                });
            }
        }

        // 3. Seed a default "Main Branch" for every existing tenant & assign all existing records to it
        $tenants = DB::table('tenants')->get();
        foreach ($tenants as $tenant) {
            $mainBranchId = DB::table('branches')
                ->where('tenant_id', $tenant->id)
                ->where('is_main', true)
                ->value('id');

            if (!$mainBranchId) {
                $mainBranchId = DB::table('branches')->insertGetId([
                    'tenant_id' => $tenant->id,
                    'name' => 'Main Branch',
                    'code' => 'BR-001',
                    'phone' => $tenant->phone ?? null,
                    'address' => $tenant->address ?? null,
                    'is_main' => true,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Assign existing operational records to Main Branch
            foreach (['product_batches', 'sales', 'grns', 'sale_returns', 'purchase_returns', 'stock_adjustments'] as $tbl) {
                if (Schema::hasTable($tbl)) {
                    DB::table($tbl)
                        ->where('tenant_id', $tenant->id)
                        ->whereNull('branch_id')
                        ->update(['branch_id' => $mainBranchId]);
                }
            }

            // Assign existing non-admin staff users (manager, cashier, staff) to Main Branch by default
            $adminRoleIds = DB::table('roles')->whereIn('name', ['admin', 'super_admin'])->pluck('id')->all();
            DB::table('users')
                ->where('tenant_id', $tenant->id)
                ->whereNull('branch_id')
                ->when(!empty($adminRoleIds), fn($q) => $q->whereNotIn('role_id', $adminRoleIds))
                ->update(['branch_id' => $mainBranchId]);
        }

        // 4. Update product_batches unique index from (product_id, batch_number) to (branch_id, product_id, batch_number)
        //    so the same batch number can exist cleanly in multiple branches (e.g. after Inter-Branch Stock Transfer).
        try {
            Schema::table('product_batches', function (Blueprint $table) {
                $table->index('product_id', 'product_batches_product_id_idx');
            });
        } catch (\Throwable $e) {
            // Ignore if index already exists
        }

        try {
            Schema::table('product_batches', function (Blueprint $table) {
                $table->dropUnique('product_batch_unique');
            });
        } catch (\Throwable $e) {
            // Ignore if already dropped
        }

        try {
            Schema::table('product_batches', function (Blueprint $table) {
                $table->unique(['branch_id', 'product_id', 'batch_number'], 'product_batches_branch_product_batch_unique');
            });
        } catch (\Throwable $e) {
            // Ignore if already exists
        }

        // 5. Inter-Branch Stock Transfers (Internal GRN — Non-Monetary Movement)
        if (!Schema::hasTable('stock_transfers')) {
            Schema::create('stock_transfers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('transfer_number', 60)->unique();
                $table->foreignId('from_branch_id')->constrained('branches')->restrictOnDelete();
                $table->foreignId('to_branch_id')->constrained('branches')->restrictOnDelete();
                $table->date('transfer_date');
                $table->enum('status', ['in_transit', 'completed', 'cancelled'])->default('completed');
                $table->integer('total_items')->default(0);
                $table->integer('total_quantity')->default(0);
                // Reference cost valuation ONLY (non-monetary internal transfer; does not affect revenue or supplier AP)
                $table->decimal('reference_cost_value', 14, 2)->default(0.00);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('received_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('stock_transfer_items')) {
            Schema::create('stock_transfer_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
                $table->foreignId('source_batch_id')->nullable()->constrained('product_batches')->nullOnDelete();
                $table->foreignId('dest_batch_id')->nullable()->constrained('product_batches')->nullOnDelete();
                $table->string('batch_number', 100);
                $table->date('expiry_date');
                $table->integer('quantity');
                $table->decimal('unit_cost_snapshot', 12, 2)->default(0.00);
                $table->decimal('unit_retail_snapshot', 12, 2)->default(0.00);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');

        foreach ($this->branchScopedTables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'branch_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('branch_id');
                });
            }
        }

        Schema::dropIfExists('branches');
    }
};
