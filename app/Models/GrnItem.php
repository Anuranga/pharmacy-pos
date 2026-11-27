<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class GrnItem extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            if (Auth::hasUser()) {
                $tenantId = Auth::user()?->tenant_id;
                if ($tenantId) {
                    $builder->whereHas('grn', fn($q) => $q->where('grns.tenant_id', $tenantId));
                }
            }
        });
    }

    protected $fillable = [
        'grn_id',
        'product_id',
        'batch_number',
        'expiry_date',
        'purchase_uom',
        'units_per_pack',
        'packs_received',
        'bonus_packs',
        'pack_cost_price',
        'pack_retail_price',
        'cost_price',
        'retail_price',
        'quantity_received',
        'free_bonus_qty',
        'subtotal',
    ];

    protected $casts = [
        'expiry_date' => 'date',
        'units_per_pack' => 'integer',
        'packs_received' => 'integer',
        'bonus_packs' => 'integer',
        'pack_cost_price' => 'decimal:2',
        'pack_retail_price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'retail_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'quantity_received' => 'integer',
        'free_bonus_qty' => 'integer',
    ];

    public function grn()
    {
        return $this->belongsTo(Grn::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
