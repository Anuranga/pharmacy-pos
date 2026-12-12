<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'sku')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('sku', 60)->nullable()->after('tenant_id');
            });
        }

        // Make barcode_sku nullable so physical manufacturer barcode is optional (SKU is always unique)
        try {
            $driver = DB::getDriverName();
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement('ALTER TABLE `products` MODIFY `barcode_sku` VARCHAR(100) NULL');
            }
        } catch (\Throwable $e) {
            // Safe fallback if driver differs
        }

        // Backfill sequential unique SKU codes (SKU-00001, SKU-00002, ...) per tenant for all existing products
        // without modifying original created_at / updated_at timestamps.
        $tenantIds = DB::table('products')
            ->select('tenant_id')
            ->distinct()
            ->pluck('tenant_id');

        foreach ($tenantIds as $tenantId) {
            $query = DB::table('products');
            if ($tenantId === null) {
                $query->whereNull('tenant_id');
            } else {
                $query->where('tenant_id', $tenantId);
            }

            $existingSkus = (clone $query)
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->pluck('sku')
                ->all();

            $usedMap = array_flip($existingSkus);
            $maxNum = 0;
            foreach ($existingSkus as $code) {
                if (preg_match('/^SKU-(\d+)$/i', (string) $code, $m)) {
                    $num = (int) $m[1];
                    if ($num > $maxNum) {
                        $maxNum = $num;
                    }
                }
            }

            $missingRows = (clone $query)
                ->where(function ($q) {
                    $q->whereNull('sku')->orWhere('sku', '');
                })
                ->orderBy('id', 'asc')
                ->get(['id']);

            $counter = $maxNum;
            foreach ($missingRows as $row) {
                do {
                    $counter++;
                    $candidate = 'SKU-' . str_pad((string) $counter, 5, '0', STR_PAD_LEFT);
                } while (isset($usedMap[$candidate]));

                $usedMap[$candidate] = true;

                DB::table('products')
                    ->where('id', $row->id)
                    ->update(['sku' => $candidate]);
            }
        }

        // Add tenant-scoped unique index on (tenant_id, sku)
        try {
            Schema::table('products', function (Blueprint $table) {
                $table->unique(['tenant_id', 'sku'], 'products_tenant_id_sku_unique');
            });
        } catch (\Throwable $e) {
            // Ignore if index already exists
        }
    }

    public function down(): void
    {
        try {
            Schema::table('products', function (Blueprint $table) {
                $table->dropUnique('products_tenant_id_sku_unique');
            });
        } catch (\Throwable $e) {
            // Ignore
        }

        if (Schema::hasColumn('products', 'sku')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('sku');
            });
        }
    }
};
