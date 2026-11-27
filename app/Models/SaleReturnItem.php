<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class SaleReturnItem extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            if (Auth::hasUser()) {
                $tenantId = Auth::user()?->tenant_id;
                if ($tenantId) {
                    $builder->whereHas('saleReturn', fn($q) => $q->where('sale_returns.tenant_id', $tenantId));
                }
            }
        });
    }

    protected $fillable = [
        'sale_return_id',
        'sale_item_id',
        'product_id',
        'batch_id',
        'quantity_returned',
        'unit_price',
        'subtotal',
        'restock_status',
    ];

    protected $casts = [
        'quantity_returned' => 'integer',
        'unit_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
    ];

    public function saleReturn()
    {
        return $this->belongsTo(SaleReturn::class);
    }

    public function saleItem()
    {
        return $this->belongsTo(SaleItem::class);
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
