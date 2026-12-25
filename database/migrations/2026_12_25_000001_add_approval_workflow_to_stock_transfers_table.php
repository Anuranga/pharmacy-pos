<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_transfers')) {
            // Convert status to VARCHAR(30) so it supports pending_approval, in_transit, completed, rejected, cancelled cleanly
            try {
                $driver = DB::getDriverName();
                if ($driver === 'mysql' || $driver === 'mariadb') {
                    DB::statement("ALTER TABLE `stock_transfers` MODIFY `status` VARCHAR(30) NOT NULL DEFAULT 'pending_approval'");
                }
            } catch (\Throwable $e) {
                // Safe fallback
            }

            Schema::table('stock_transfers', function (Blueprint $table) {
                if (!Schema::hasColumn('stock_transfers', 'approved_by')) {
                    $table->foreignId('approved_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('stock_transfers', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable()->after('approved_by');
                }
                if (!Schema::hasColumn('stock_transfers', 'rejected_by')) {
                    $table->foreignId('rejected_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('stock_transfers', 'rejected_at')) {
                    $table->timestamp('rejected_at')->nullable()->after('rejected_by');
                }
                if (!Schema::hasColumn('stock_transfers', 'rejection_reason')) {
                    $table->text('rejection_reason')->nullable()->after('rejected_at');
                }
                if (!Schema::hasColumn('stock_transfers', 'updated_by')) {
                    $table->foreignId('updated_by')->nullable()->after('received_at')->constrained('users')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_transfers')) {
            Schema::table('stock_transfers', function (Blueprint $table) {
                foreach (['approved_by', 'rejected_by', 'updated_by'] as $fk) {
                    if (Schema::hasColumn('stock_transfers', $fk)) {
                        $table->dropConstrainedForeignId($fk);
                    }
                }
                foreach (['approved_at', 'rejected_at', 'rejection_reason'] as $col) {
                    if (Schema::hasColumn('stock_transfers', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
