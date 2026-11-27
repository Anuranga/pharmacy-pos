<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class PurchaseReturnItem extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            if (Auth::hasUser()) {
                $tenantId = Auth::user()?->tenant_id;
                if ($tenantId) {
                    $builder->whereHas('purchaseReturn', fn($q) => $q->where('purchase_returns.tenant_id', $tenantId));
                }
            }
        });
    }

    protected $fillable = [
        'purchase_return_id',
        'grn_item_id',
        'product_id',
        'batch_id',
        'batch_number',
        'return_uom',
        'units_per_pack',
        'packs_returned',
        'quantity_returned',
        'unit_cost',
        'subtotal',
    ];

    protected $casts = [
        'units_per_pack' => 'integer',
        'packs_returned' => 'integer',
        'quantity_returned' => 'integer',
        'unit_cost' => 'decimal:2',
        'subtotal' => 'decimal:2',
    ];

    public function purchaseReturn()
    {
        return $this->belongsTo(PurchaseReturn::class);
    }

    public function grnItem()
    {
        return $this->belongsTo(GrnItem::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function batch()
    {
        return $this->belongsTo(ProductBatch::class, 'batch_id');
    }
}
