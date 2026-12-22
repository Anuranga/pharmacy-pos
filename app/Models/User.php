<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'name',
        'email',
        'phone',
        'role_id',
        'password',
        'status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Non-admin staff (Manager, Cashier, Staff) are strictly locked to their assigned branch.
     */
    public function isLockedToBranch(): bool
    {
        return !$this->isSuperAdmin() && !$this->isAdmin();
    }

    /**
     * Resolve the active branch ID for the current user:
     * - Branch staff (Manager/Cashier/Staff): ALWAYS their assigned branch (strictly locked).
     * - Pharmacy Admin (Owner): Selected branch from session, or null when viewing "All Branches".
     */
    public function activeBranchId(): ?int
    {
        if (!$this->tenant_id || $this->isSuperAdmin()) {
            return null;
        }

        if ($this->isLockedToBranch()) {
            if ($this->branch_id) {
                return (int) $this->branch_id;
            }
            return Branch::ensureMainBranchForTenant((int) $this->tenant_id)->id;
        }

        $sessionBranchId = session('active_branch_id');
        if (!empty($sessionBranchId) && is_numeric($sessionBranchId)) {
            $exists = Branch::withoutGlobalScopes()
                ->where('id', (int) $sessionBranchId)
                ->where('tenant_id', $this->tenant_id)
                ->exists();
            if ($exists) {
                return (int) $sessionBranchId;
            }
        }

        return null;
    }

    /**
     * Resolve the active Branch model (or null when Admin is viewing All Branches).
     */
    public function activeBranch(): ?Branch
    {
        $id = $this->activeBranchId();
        if (!$id) {
            return null;
        }
        return Branch::withoutGlobalScopes()->find($id);
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class, 'cashier_id');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role && strtolower($this->role->name) === 'super_admin';
    }

    public function isAdmin(): bool
    {
        if (!$this->role) {
            return false;
        }
        $roleName = strtolower($this->role->name);
        return in_array($roleName, ['admin', 'super_admin']);
    }

    public function isManager(): bool
    {
        return $this->role && strtolower($this->role->name) === 'manager';
    }

    public function isCashier(): bool
    {
        return $this->role && (strtolower($this->role->name) === 'cashier' || strtolower($this->role->name) === 'sales assistant');
    }

    public function hasRole(string $roleName): bool
    {
        return $this->role && strtolower($this->role->name) === strtolower($roleName);
    }

    /**
     * Check whether the user has a given shop permission based on their role and tenant configuration.
     */
    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin() || $this->isAdmin()) {
            return true;
        }

        if (!$this->tenant_id || !$this->role) {
            return false;
        }

        $roleName = strtolower($this->role->name);
        $rolePerm = TenantRolePermission::where('tenant_id', $this->tenant_id)
            ->where('role_name', $roleName)
            ->first();

        $allowed = $rolePerm
            ? (array) ($rolePerm->permissions ?? [])
            : TenantRolePermission::defaultPermissionsForRole($roleName);

        return in_array($permission, $allowed, true);
    }
}
