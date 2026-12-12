<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'sku',
        'barcode_sku',
        'brand_name',
        'generic_name',
        'dosage_strength',
        'item_type',
        'category_id',
        'base_uom',
        'units_per_pack',
        'reorder_min',
        'reorder_max',
        'requires_prescription',
        'is_controlled',
        'unit_cost_price',
        'unit_retail_price',
    ];

    protected $casts = [
        'requires_prescription' => 'boolean',
        'is_controlled' => 'boolean',
        'unit_cost_price' => 'decimal:2',
        'unit_retail_price' => 'decimal:2',
        'units_per_pack' => 'integer',
        'reorder_min' => 'integer',
        'reorder_max' => 'integer',
    ];

    protected $appends = ['total_stock'];

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (is_string($product->barcode_sku)) {
                $trimmed = trim($product->barcode_sku);
                $product->barcode_sku = $trimmed === '' ? null : $trimmed;
            }

            if (empty($product->sku)) {
                $product->sku = static::generateUniqueSku($product->tenant_id);
            }
        });

        static::updating(function (Product $product) {
            if (is_string($product->barcode_sku)) {
                $trimmed = trim($product->barcode_sku);
                $product->barcode_sku = $trimmed === '' ? null : $trimmed;
            }

            $originalSku = $product->getOriginal('sku');
            if (!empty($originalSku)) {
                // SKU is strictly immutable once generated
                $product->sku = $originalSku;
            } elseif (empty($product->sku)) {
                $product->sku = static::generateUniqueSku($product->tenant_id);
            }
        });
    }

    /**
     * Generate the next sequential unique SKU code (e.g. SKU-00001) for a tenant.
     */
    public static function generateUniqueSku(?int $tenantId = null): string
    {
        $resolvedTenantId = $tenantId ?? auth()->user()?->tenant_id;

        $query = static::withoutGlobalScopes()->withTrashed();
        if ($resolvedTenantId !== null) {
            $query->where('tenant_id', $resolvedTenantId);
        } else {
            $query->whereNull('tenant_id');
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

        $counter = $maxNum;
        do {
            $counter++;
            $candidate = 'SKU-' . str_pad((string) $counter, 5, '0', STR_PAD_LEFT);
        } while (isset($usedMap[$candidate]));

        return $candidate;
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function batches()
    {
        return $this->hasMany(ProductBatch::class);
    }

    public function activeBatches()
    {
        return $this->hasMany(ProductBatch::class)
            ->where('expiry_date', '>', now()->toDateString())
            ->orderByRaw('CASE WHEN stock_quantity > 0 THEN 0 ELSE 1 END')
            ->orderBy('expiry_date', 'asc');
    }

    public function grnItems()
    {
        return $this->hasMany(GrnItem::class);
    }

    public function saleItems()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function stockAdjustments()
    {
        return $this->hasMany(StockAdjustment::class);
    }

    public function getTotalStockAttribute(): int
    {
        return (int) $this->batches()->sum('stock_quantity');
    }

    public function scopeSearch($query, $term)
    {
        if (empty($term)) {
            return $query;
        }

        // Multi-word partial search: every word must match somewhere (e.g. "Li sha" => "Lifebuoy Shampoo")
        $words = preg_split('/\s+/', trim($term), -1, PREG_SPLIT_NO_EMPTY);

        foreach ($words as $word) {
            $like = '%' . addcslashes($word, '%_\\') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('sku', 'like', $like)
                  ->orWhere('barcode_sku', 'like', $like)
                  ->orWhere('brand_name', 'like', $like)
                  ->orWhere('generic_name', 'like', $like)
                  ->orWhere('dosage_strength', 'like', $like);
            });
        }

        return $query;
    }

    public function scopeLowStock($query)
    {
        return $query->whereHas('batches', function ($q) {
            // has batches
        })->withSum('batches as total_stock_count', 'stock_quantity')
          ->havingRaw('COALESCE(total_stock_count, 0) <= reorder_min');
    }
}
