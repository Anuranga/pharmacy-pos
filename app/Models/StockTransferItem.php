<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockTransferItem extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'stock_transfer_id',
        'product_id',
        'source_batch_id',
        'dest_batch_id',
        'batch_number',
        'expiry_date',
        'quantity',
        'unit_cost_snapshot',
        'unit_retail_snapshot',
    ];

    protected $casts = [
        'expiry_date' => 'date',
        'quantity' => 'integer',
        'unit_cost_snapshot' => 'decimal:2',
        'unit_retail_snapshot' => 'decimal:2',
    ];

    public function transfer()
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function sourceBatch()
    {
        return $this->belongsTo(ProductBatch::class, 'source_batch_id');
    }

    public function destBatch()
    {
        return $this->belongsTo(ProductBatch::class, 'dest_batch_id');
    }
}
