<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'name',
        'code',
        'phone',
        'address',
        'is_main',
        'is_active',
    ];

    protected $casts = [
        'is_main' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function batches()
    {
        return $this->hasMany(ProductBatch::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function grns()
    {
        return $this->hasMany(Grn::class);
    }

    public function outgoingTransfers()
    {
        return $this->hasMany(StockTransfer::class, 'from_branch_id');
    }

    public function incomingTransfers()
    {
        return $this->hasMany(StockTransfer::class, 'to_branch_id');
    }

    /**
     * Ensure every pharmacy tenant always has at least one Main Branch.
     */
    public static function ensureMainBranchForTenant(?int $tenantId): ?self
    {
        if (!$tenantId || $tenantId <= 0) {
            return null;
        }

        $branch = static::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->first();

        if ($branch) {
            return $branch;
        }

        $tenant = Tenant::find($tenantId);
        if (!$tenant) {
            return null;
        }

        return static::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Main Branch',
            'code' => 'BR-001',
            'phone' => $tenant->phone,
            'address' => $tenant->address,
            'is_main' => true,
            'is_active' => true,
        ]);
    }
}
