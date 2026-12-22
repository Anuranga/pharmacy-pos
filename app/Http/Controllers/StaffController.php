<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantRolePermission;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    /**
     * Display Staff Management (Managers, Cashiers, Staff) and Role-Wise Permissions Matrix.
     */
    public function index()
    {
        $tenantId = Auth::user()->tenant_id;

        if (!$tenantId) {
            return redirect()->route('super-admin.tenants.index');
        }

        TenantRolePermission::seedDefaultsForTenant($tenantId);
        Branch::ensureMainBranchForTenant($tenantId);

        $branches = Branch::withCount(['users', 'batches', 'sales'])
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->get();

        $staffMembers = User::with(['role', 'branch'])
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->get();

        $assignableRoles = Role::whereIn('name', ['manager', 'cashier', 'staff'])->get();

        $permissionGroups = TenantRolePermission::permissionGroups();

        $rolePermissions = [];
        foreach (['manager', 'cashier', 'staff'] as $rName) {
            $row = TenantRolePermission::where('tenant_id', $tenantId)
                ->where('role_name', $rName)
                ->first();
            $rolePermissions[$rName] = $row ? (array) ($row->permissions ?? []) : TenantRolePermission::defaultPermissionsForRole($rName);
        }

        $uiSettingDefinitions = TenantRolePermission::uiSettingDefinitions();
        $uiSettings = TenantRolePermission::getUiSettingsForTenant($tenantId);

        return view('staff.index', compact(
            'branches',
            'staffMembers',
            'assignableRoles',
            'permissionGroups',
            'rolePermissions',
            'uiSettingDefinitions',
            'uiSettings'
        ));
    }

    /**
     * Add a new Pharmacy Branch / Location under the current shop owner (tenant).
     */
    public function storeBranch(Request $request)
    {
        $tenantId = Auth::user()->tenant_id;

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'code' => [
                'nullable',
                'string',
                'max:40',
                Rule::unique('branches', 'code')->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:255',
        ]);

        $nextNum = Branch::withoutGlobalScopes()->where('tenant_id', $tenantId)->count() + 1;
        $code = !empty($validated['code'])
            ? strtoupper(trim($validated['code']))
            : 'BR-' . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);

        while (Branch::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('code', $code)->exists()) {
            $nextNum++;
            $code = 'BR-' . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
        }

        $branch = Branch::create([
            'tenant_id' => $tenantId,
            'name' => trim($validated['name']),
            'code' => $code,
            'phone' => !empty($validated['phone']) ? trim($validated['phone']) : null,
            'address' => !empty($validated['address']) ? trim($validated['address']) : null,
            'is_main' => false,
            'is_active' => true,
        ]);

        return back()->with('success', "Branch '{$branch->name}' ({$branch->code}) created successfully.");
    }

    /**
     * Update an existing Pharmacy Branch's details or active status.
     */
    public function updateBranch(Request $request, Branch $branch)
    {
        $tenantId = Auth::user()->tenant_id;
        if ($branch->tenant_id !== $tenantId) {
            abort(403, 'Unauthorized access to another tenant branch.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'code' => [
                'required',
                'string',
                'max:40',
                Rule::unique('branches', 'code')->ignore($branch->id)->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        $branch->name = trim($validated['name']);
        $branch->code = strtoupper(trim($validated['code']));
        $branch->phone = !empty($validated['phone']) ? trim($validated['phone']) : null;
        $branch->address = !empty($validated['address']) ? trim($validated['address']) : null;
        if (!$branch->is_main) {
            $branch->is_active = $request->boolean('is_active', true);
        }
        $branch->save();

        return back()->with('success', "Branch '{$branch->name}' updated successfully.");
    }

    /**
     * Admin-only active branch switcher (allows shop owner to view All Branches or operate inside a specific branch).
     */
    public function switchActiveBranch(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->isAdmin() || $user->isSuperAdmin()) {
            abort(403, 'Only the Pharmacy Owner (Admin) can switch active branches.');
        }

        $branchId = $request->input('branch_id');
        if (empty($branchId) || $branchId === 'all') {
            session()->forget('active_branch_id');
            return back()->with('success', 'Switched view to All Branches (Consolidated Owner View).');
        }

        $branch = Branch::where('id', (int) $branchId)
            ->where('tenant_id', $user->tenant_id)
            ->firstOrFail();

        session(['active_branch_id' => $branch->id]);

        return back()->with('success', "Active branch switched to '{$branch->name}' ({$branch->code}).");
    }

    /**
     * Add a new Manager, Cashier, or Staff user to the current Pharmacy Tenant.
     */
    public function storeStaff(Request $request)
    {
        $tenantId = Auth::user()->tenant_id;

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150|unique:users,email',
            'phone' => 'nullable|string|max:40',
            'role_name' => 'required|in:manager,cashier,staff',
            'branch_id' => [
                'required',
                Rule::exists('branches', 'id')->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'password' => 'required|string|min:6',
        ]);

        $role = Role::where('name', $validated['role_name'])->firstOrFail();
        $branch = Branch::where('id', $validated['branch_id'])->where('tenant_id', $tenantId)->firstOrFail();

        User::create([
            'tenant_id' => $tenantId,
            'branch_id' => $branch->id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'role_id' => $role->id,
            'password' => Hash::make($validated['password']),
            'status' => 'active',
        ]);

        return back()->with('success', "Staff member '{$validated['name']}' ({$role->label}) assigned to '{$branch->name}' successfully.");
    }

    /**
     * Update a Manager, Cashier, or Staff user's details, role, or status.
     */
    public function updateStaff(Request $request, User $user)
    {
        if ($user->tenant_id !== Auth::user()->tenant_id) {
            abort(403, 'Unauthorized access to another tenant staff account.');
        }

        $tenantId = Auth::user()->tenant_id;
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150|unique:users,email,' . $user->id,
            'phone' => 'nullable|string|max:40',
            'role_name' => 'nullable|in:manager,cashier,staff',
            'branch_id' => [
                'nullable',
                Rule::exists('branches', 'id')->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'status' => 'required|in:active,disabled',
        ]);

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->phone = $validated['phone'] ?? null;

        if (!$user->isAdmin()) {
            if (!empty($validated['role_name'])) {
                $role = Role::where('name', $validated['role_name'])->first();
                if ($role) {
                    $user->role_id = $role->id;
                }
            }
            if (!empty($validated['branch_id'])) {
                $user->branch_id = (int) $validated['branch_id'];
            }
            $user->status = $validated['status'];
        }

        $user->save();

        return back()->with('success', "Staff account '{$user->name}' updated successfully.");
    }

    /**
     * Change password for a Manager, Cashier, or Staff user.
     */
    public function changePassword(Request $request, User $user)
    {
        if ($user->tenant_id !== Auth::user()->tenant_id) {
            abort(403, 'Unauthorized access to another tenant staff account.');
        }

        $validated = $request->validate([
            'new_password' => 'required|string|min:6',
        ]);

        $user->password = Hash::make($validated['new_password']);
        $user->save();

        return back()->with('success', "Password updated successfully for '{$user->name}' ({$user->role->label}).");
    }

    /**
     * Save logical Role-Wise Permission checkboxes for Manager, Cashier, and Staff.
     */
    public function updateRolePermissions(Request $request)
    {
        $tenantId = Auth::user()->tenant_id;
        $submitted = (array) $request->input('permissions', []);

        foreach (['manager', 'cashier', 'staff'] as $roleName) {
            $perms = isset($submitted[$roleName]) && is_array($submitted[$roleName])
                ? array_values(array_unique($submitted[$roleName]))
                : [];

            TenantRolePermission::updateOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'role_name' => $roleName,
                ],
                [
                    'permissions' => $perms,
                ]
            );
        }

        return back()->with('success', 'Role-wise permissions updated and applied immediately for Managers, Cashiers, and Staff.');
    }

    /**
     * Save Admin UI & Dashboard Content Visibility Preferences (Sub-headings & Dashboard Sections).
     */
    public function updateUiSettings(Request $request)
    {
        $tenantId = Auth::user()->tenant_id;
        if (!$tenantId) {
            return back()->with('error', 'No active pharmacy tenant found.');
        }

        $enabledKeys = (array) $request->input('ui_settings', []);
        TenantRolePermission::saveUiSettingsForTenant($tenantId, $enabledKeys);

        return back()->with('success', 'Interface & Dashboard display preferences updated successfully.');
    }

    /**
     * Allow Pharmacy Admin to update their own Pharmacy Shop Name, Phone, and Address.
     */
    public function updateTenantProfile(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->tenant_id || !$user->isAdmin()) {
            abort(403, 'Only the Pharmacy Administrator can update the pharmacy profile.');
        }

        $tenant = Tenant::where('id', $user->tenant_id)->firstOrFail();

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:255',
        ]);

        $oldName = $tenant->name;
        $newName = trim($validated['name']);
        $tenant->update([
            'name' => $newName,
            'phone' => $validated['phone'] ? trim($validated['phone']) : null,
            'address' => $validated['address'] ? trim($validated['address']) : null,
        ]);

        $msg = ($oldName !== $newName)
            ? "Pharmacy name updated from '{$oldName}' to '{$newName}'."
            : "Pharmacy profile for '{$newName}' updated successfully.";

        return back()->with('success', $msg);
    }
}
