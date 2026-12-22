<?php

namespace App\Models\Concerns;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('branch', function (Builder $builder) {
            if (Auth::hasUser()) {
                $user = Auth::user();
                if ($user && $user->tenant_id && !$user->isSuperAdmin()) {
                    $branchId = $user->activeBranchId();
                    if ($branchId !== null) {
                        $builder->where($builder->getQuery()->from . '.branch_id', $branchId);
                    }
                }
            }
        });

        static::creating(function ($model) {
            if (empty($model->branch_id) && Auth::hasUser()) {
                $user = Auth::user();
                if ($user && $user->tenant_id && !$user->isSuperAdmin()) {
                    $model->branch_id = $user->activeBranchId()
                        ?? Branch::ensureMainBranchForTenant((int) $user->tenant_id)->id;
                }
            }
        });
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}
