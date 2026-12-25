<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TenantRolePermission extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'role_name',
        'permissions',
    ];

    protected $casts = [
        'permissions' => 'array',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Logical grouped catalog of all configurable shop permissions.
     */
    public static function permissionGroups(): array
    {
        return [
            'POS & Counter Billing' => [
                'pos_access' => 'Access POS Counter & Process Customer Bills',
                'pos_price_discount' => 'Adjust Item Prices & Apply Bill Discounts at POS',
                'pos_quick_create' => 'Quick-Register New Medications from POS Counter',
                'pos_void_sale' => 'Void Completed POS Invoices',
            ],
            'Inventory & Master Catalog' => [
                'manage_master_data' => 'View, Add & Edit Medications and Therapeutic Categories',
                'adjust_stock_price' => 'Adjust Batch Physical Stock Counts & Batch Selling Prices',
            ],
            'Procurement & Suppliers (GRN)' => [
                'manage_grn' => 'Create & View Goods Received Notes (GRN) & Item History',
                'manage_suppliers' => 'Manage Suppliers & Record Accounts Payable Payouts',
            ],
            'Inter-Branch Stock Transfers (Internal GRN)' => [
                'view_stock_transfers' => 'View Inter-Branch Stock Transfers & Audit Monitor',
                'create_stock_transfers' => 'Create / Request Inter-Branch Stock Transfers (Pending Approval)',
                'edit_stock_transfers' => 'Edit Pending Inter-Branch Stock Transfers',
                'approve_stock_transfers' => 'Approve Inter-Branch Stock Transfers (Executes Stock Movement)',
                'reject_stock_transfers' => 'Reject Pending Inter-Branch Stock Transfers',
            ],
            'Customers & Lending Ledger' => [
                'manage_customers' => 'Manage Customers, Credit Limits & Debt Settlements',
            ],
            'Returns Management' => [
                'manage_customer_returns' => 'Process Customer Billed Item Returns (Sales Returns)',
                'manage_supplier_returns' => 'Process Shop GRN Returns to Suppliers (Debit Notes)',
            ],
            'Dashboard & Reports' => [
                'view_dashboard' => 'View Executive & Clinical Operations Dashboard',
                'view_eod_report' => 'View EOD Z-Report (Cashier Register Closure)',
                'view_management_reports' => 'View Full Financial, Valuation, Expiry & Stock Movement Reports (PDF/Excel)',
            ],
        ];
    }

    /**
     * Default permissions per role when a new Pharmacy Tenant is created.
     */
    public static function defaultPermissionsForRole(string $roleName): array
    {
        $role = strtolower($roleName);

        if ($role === 'manager') {
            return [
                'pos_access',
                'pos_price_discount',
                'pos_quick_create',
                'manage_master_data',
                'adjust_stock_price',
                'manage_grn',
                'manage_suppliers',
                'view_stock_transfers',
                'create_stock_transfers',
                'edit_stock_transfers',
                'approve_stock_transfers',
                'reject_stock_transfers',
                'manage_customers',
                'manage_customer_returns',
                'manage_supplier_returns',
                'view_dashboard',
                'view_eod_report',
                'view_management_reports',
            ];
        }

        if ($role === 'cashier') {
            return [
                'pos_access',
                'pos_price_discount',
                'manage_customers',
                'manage_customer_returns',
                'view_stock_transfers',
                'view_dashboard',
                'view_eod_report',
            ];
        }

        // staff
        return [
            'pos_access',
            'manage_master_data',
            'manage_grn',
            'view_stock_transfers',
            'create_stock_transfers',
            'view_dashboard',
        ];
    }

    /**
     * Seed default role permission rows for a given tenant.
     */
    public static function seedDefaultsForTenant(int $tenantId): void
    {
        foreach (['manager', 'cashier', 'staff'] as $roleName) {
            static::firstOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'role_name' => $roleName,
                ],
                [
                    'permissions' => static::defaultPermissionsForRole($roleName),
                ]
            );
        }
    }

    /**
     * Configurable UI & Dashboard Display Settings (Admin Enable/Disable Controls).
     * Note: 'show_subheadings' is disabled (false) by default as requested by client.
     */
    public static function uiSettingDefinitions(): array
    {
        return [
            'show_subheadings' => [
                'label' => 'Sub-Heading Descriptions (Under Page & Section Titles)',
                'description' => 'Show descriptive subtitle text such as "Real-time pharmacy sales, FEFO batch expiry radar...", "Latest POS transactions with instant thermal receipt reprint", "Highest outstanding debtor balances & credit limit usage", etc. (Disabled by default for a cleaner interface)',
                'default' => false,
            ],
            'show_kpi_cards' => [
                'label' => 'Dashboard: Top 6 Financial & Stock KPI Cards',
                'description' => 'Display Today\'s Revenue, Cash in Drawer, Month Revenue, Customer Debt, Supplier Payable, and Stock Valuation summary cards.',
                'default' => true,
            ],
            'show_revenue_chart' => [
                'label' => 'Dashboard: Last 7 Days Revenue & Billing Trend Chart',
                'description' => 'Display daily completed counter sales volume and invoice count bar chart.',
                'default' => true,
            ],
            'show_tender_breakdown' => [
                'label' => 'Dashboard: Today\'s Tender Breakdown & FEFO Radar',
                'description' => 'Display live split across payment channels (Cash, Card, LankaQR, Credit) and batch shelf-life status.',
                'default' => true,
            ],
            'show_action_center' => [
                'label' => 'Dashboard: Pharmacist Operational Action Center',
                'description' => 'Display tabbed alerts for Negative & Low Stock, FEFO Expiry Watch, and Top Selling Drugs.',
                'default' => true,
            ],
            'show_recent_invoices' => [
                'label' => 'Dashboard: Recent Counter Invoices (Thermal Receipt Reprint)',
                'description' => 'Display latest POS transactions table with instant thermal receipt reprint.',
                'default' => true,
            ],
            'show_debtor_watchlist' => [
                'label' => 'Dashboard: Customer Lending Watchlist (Top Debtors)',
                'description' => 'Display highest outstanding debtor balances and credit limit usage.',
                'default' => true,
            ],
        ];
    }

    /**
     * Retrieve boolean map of UI & Dashboard display settings for a tenant.
     */
    public static function getUiSettingsForTenant(?int $tenantId): array
    {
        $definitions = static::uiSettingDefinitions();
        $defaults = [];
        foreach ($definitions as $key => $meta) {
            $defaults[$key] = (bool) ($meta['default'] ?? false);
        }

        if (!$tenantId) {
            return $defaults;
        }

        try {
            $row = static::where('tenant_id', $tenantId)
                ->where('role_name', 'ui_settings')
                ->first();

            if (!$row) {
                return $defaults;
            }

            $enabledKeys = (array) ($row->permissions ?? []);
            $resolved = [];
            foreach ($definitions as $key => $meta) {
                $resolved[$key] = in_array($key, $enabledKeys, true);
            }

            return $resolved;
        } catch (\Throwable $e) {
            return $defaults;
        }
    }

    /**
     * Save UI & Dashboard display settings for a tenant.
     */
    public static function saveUiSettingsForTenant(int $tenantId, array $enabledKeys): void
    {
        $validKeys = array_keys(static::uiSettingDefinitions());
        $cleanKeys = array_values(array_intersect($validKeys, $enabledKeys));

        static::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'role_name' => 'ui_settings',
            ],
            [
                'permissions' => $cleanKeys,
            ]
        );
    }

    /**
     * Default Master Unit of Measurements (UOM) catalog for a Pharmacy Tenant.
     * Includes solid dosage forms, surgical/plaster length units (Meter, Roll, cm, Yard), liquids, injectables, and packaging.
     */
    public static function defaultMasterUoms(): array
    {
        return [
            ['id' => 'uom_tablet', 'name' => 'Tablet', 'code' => 'Tab', 'group' => 'Solid Dosage', 'description' => 'Standard oral tablet / pill'],
            ['id' => 'uom_capsule', 'name' => 'Capsule', 'code' => 'Cap', 'group' => 'Solid Dosage', 'description' => 'Hard or soft gelatin capsule'],
            ['id' => 'uom_meter', 'name' => 'Meter', 'code' => 'm', 'group' => 'Surgical & Length', 'description' => 'Surgical plaster, crepe bandage, or gauze measured in meters'],
            ['id' => 'uom_roll', 'name' => 'Roll', 'code' => 'Roll', 'group' => 'Surgical & Length', 'description' => 'Plaster roll, cotton roll, or bandage roll'],
            ['id' => 'uom_cm', 'name' => 'Centimeter', 'code' => 'cm', 'group' => 'Surgical & Length', 'description' => 'Surgical tape or dressing measured in centimeters'],
            ['id' => 'uom_yard', 'name' => 'Yard', 'code' => 'yd', 'group' => 'Surgical & Length', 'description' => 'Gauze or surgical dressing measured in yards'],
            ['id' => 'uom_piece', 'name' => 'Piece', 'code' => 'Pc', 'group' => 'Surgical & Length', 'description' => 'Single piece (syringe, mask, plaster strip, device)'],
            ['id' => 'uom_pair', 'name' => 'Pair', 'code' => 'Pr', 'group' => 'Surgical & Length', 'description' => 'Surgical gloves, orthopedic supports, stockings'],
            ['id' => 'uom_bottle', 'name' => 'Bottle', 'code' => 'Btl', 'group' => 'Liquid & Topical', 'description' => 'Syrup, suspension, lotion, or antiseptic bottle'],
            ['id' => 'uom_ml', 'name' => 'Milliliter', 'code' => 'ml', 'group' => 'Liquid & Topical', 'description' => 'Liquid volume measured in milliliters (ml)'],
            ['id' => 'uom_tube', 'name' => 'Tube', 'code' => 'Tube', 'group' => 'Liquid & Topical', 'description' => 'Cream, ointment, or topical gel tube'],
            ['id' => 'uom_drop', 'name' => 'Drop', 'code' => 'Drp', 'group' => 'Liquid & Topical', 'description' => 'Eye, ear, or nasal drop bottle'],
            ['id' => 'uom_gram', 'name' => 'Gram', 'code' => 'g', 'group' => 'Liquid & Topical', 'description' => 'Powder, compounded cream, or cotton weight in grams'],
            ['id' => 'uom_vial', 'name' => 'Vial', 'code' => 'Vial', 'group' => 'Injectable & Respiratory', 'description' => 'Injectable glass or plastic vial'],
            ['id' => 'uom_ampoule', 'name' => 'Ampoule', 'code' => 'Amp', 'group' => 'Injectable & Respiratory', 'description' => 'Sealed glass injectable ampoule'],
            ['id' => 'uom_inhaler', 'name' => 'Inhaler', 'code' => 'Inh', 'group' => 'Injectable & Respiratory', 'description' => 'Metered dose inhaler or respiratory device'],
            ['id' => 'uom_sachet', 'name' => 'Sachet', 'code' => 'Sch', 'group' => 'Solid Dosage', 'description' => 'Powder packet or oral rehydration sachet'],
            ['id' => 'uom_strip', 'name' => 'Strip', 'code' => 'Stp', 'group' => 'Packaging & General', 'description' => 'Blister strip / card'],
            ['id' => 'uom_pack', 'name' => 'Pack', 'code' => 'Pk', 'group' => 'Packaging & General', 'description' => 'Multi-unit retail pack'],
            ['id' => 'uom_box', 'name' => 'Box', 'code' => 'Box', 'group' => 'Packaging & General', 'description' => 'Outer box or carton'],
            ['id' => 'uom_can', 'name' => 'Can', 'code' => 'Can', 'group' => 'Packaging & General', 'description' => 'Nutrition powder tin or aerosol spray can'],
            ['id' => 'uom_unit', 'name' => 'Unit', 'code' => 'Unit', 'group' => 'Packaging & General', 'description' => 'General single unit'],
        ];
    }

    /**
     * Retrieve the tenant's Master UOM list (auto-seeded with default UOMs + any existing product base_uom values).
     */
    public static function getMasterUomsForTenant(?int $tenantId): array
    {
        $defaults = static::defaultMasterUoms();

        if (!$tenantId) {
            return $defaults;
        }

        try {
            $row = static::where('tenant_id', $tenantId)
                ->where('role_name', 'master_uoms')
                ->first();

            if (!$row || empty($row->permissions) || !is_array($row->permissions)) {
                $uoms = $defaults;
                static::saveMasterUomsForTenant($tenantId, $uoms);
            } else {
                $uoms = array_values(array_filter($row->permissions, fn($u) => is_array($u) && !empty($u['name'])));
            }

            // Ensure any distinct base_uom already used by this tenant's products is also present
            $existingNames = array_map(fn($u) => strtolower(trim($u['name'])), $uoms);
            $productUoms = Product::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereNotNull('base_uom')
                ->distinct()
                ->pluck('base_uom');

            $addedAny = false;
            foreach ($productUoms as $pUom) {
                $clean = trim((string) $pUom);
                if ($clean !== '' && !in_array(strtolower($clean), $existingNames, true)) {
                    $uoms[] = [
                        'id' => 'uom_' . substr(md5(strtolower($clean)), 0, 10),
                        'name' => $clean,
                        'code' => substr($clean, 0, 6),
                        'group' => 'Custom / Existing',
                        'description' => 'Used in existing product catalog',
                    ];
                    $existingNames[] = strtolower($clean);
                    $addedAny = true;
                }
            }

            if ($addedAny) {
                static::saveMasterUomsForTenant($tenantId, $uoms);
            }

            return $uoms;
        } catch (\Throwable $e) {
            return $defaults;
        }
    }

    /**
     * Persist the tenant's Master UOM catalog.
     */
    public static function saveMasterUomsForTenant(int $tenantId, array $uoms): void
    {
        static::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'role_name' => 'master_uoms',
            ],
            [
                'permissions' => array_values($uoms),
            ]
        );
    }

    /**
     * Ensure a given UOM name exists in the tenant's Master UOM catalog.
     */
    public static function ensureUomExistsForTenant(?int $tenantId, ?string $uomName, ?string $code = null, ?string $group = null, ?string $description = null): void
    {
        if (!$tenantId) {
            return;
        }
        $cleanName = trim((string) $uomName);
        if ($cleanName === '') {
            return;
        }

        $uoms = static::getMasterUomsForTenant($tenantId);
        foreach ($uoms as $u) {
            if (strcasecmp(trim($u['name']), $cleanName) === 0) {
                return;
            }
        }

        $uoms[] = [
            'id' => 'uom_' . substr(md5(strtolower($cleanName) . uniqid()), 0, 10),
            'name' => $cleanName,
            'code' => $code ? trim($code) : substr($cleanName, 0, 6),
            'group' => $group ?: 'Custom / General',
            'description' => $description ?: 'Custom unit of measurement',
        ];

        static::saveMasterUomsForTenant($tenantId, $uoms);
    }

    /**
     * Default Master Item / Dosage Forms catalog for a Pharmacy Tenant.
     * Preserves all existing item_type values so existing items continue working seamlessly.
     */
    public static function defaultMasterItemTypes(): array
    {
        return [
            ['id' => 'type_tablet', 'key' => 'tablet', 'name' => 'Tablet', 'default_uom' => 'Tablet', 'description' => 'Oral tablets, caplets, and pills'],
            ['id' => 'type_capsule', 'key' => 'capsule', 'name' => 'Capsule', 'default_uom' => 'Capsule', 'description' => 'Hard or soft gelatin capsules'],
            ['id' => 'type_syrup', 'key' => 'syrup', 'name' => 'Syrup / Suspension', 'default_uom' => 'Bottle', 'description' => 'Liquid oral syrups, elixirs, and suspensions'],
            ['id' => 'type_injection', 'key' => 'injection', 'name' => 'Injection / Infusion', 'default_uom' => 'Vial', 'description' => 'Vials, ampoules, and IV infusions'],
            ['id' => 'type_inhaler', 'key' => 'inhaler', 'name' => 'Inhaler / Respule', 'default_uom' => 'Inhaler', 'description' => 'Metered-dose inhalers, rotacaps, and respules'],
            ['id' => 'type_cream', 'key' => 'cream', 'name' => 'Cream / Ointment / Gel', 'default_uom' => 'Tube', 'description' => 'Topical creams, ointments, lotions, and gels'],
            ['id' => 'type_drops', 'key' => 'drops', 'name' => 'Eye / Ear / Nasal Drops', 'default_uom' => 'Drop', 'description' => 'Ophthalmic, otic, and nasal drop formulations'],
            ['id' => 'type_plaster_surgical', 'key' => 'plaster_surgical', 'name' => 'Plaster / Surgical / Bandage (Meters / Rolls)', 'default_uom' => 'Meter', 'description' => 'Surgical plasters, bandages, gauze, and dressings'],
            ['id' => 'type_powder_sachet', 'key' => 'powder_sachet', 'name' => 'Powder / Sachet / Granules', 'default_uom' => 'Sachet', 'description' => 'Oral rehydration sachets, powders, and granules'],
            ['id' => 'type_device', 'key' => 'device', 'name' => 'Medical Device / Surgical Item', 'default_uom' => 'Piece', 'description' => 'Syringes, thermometers, nebulizers, gloves, masks'],
            ['id' => 'type_general', 'key' => 'general', 'name' => 'General / OTC / Other', 'default_uom' => 'Unit', 'description' => 'General over-the-counter, wellness, and miscellaneous items'],
        ];
    }

    /**
     * Retrieve the tenant's Master Item / Dosage Forms list (auto-seeded + preserves any existing product item_type values).
     */
    public static function getMasterItemTypesForTenant(?int $tenantId): array
    {
        $defaults = static::defaultMasterItemTypes();

        if (!$tenantId) {
            return $defaults;
        }

        try {
            $row = static::where('tenant_id', $tenantId)
                ->where('role_name', 'master_item_types')
                ->first();

            if (!$row || empty($row->permissions) || !is_array($row->permissions)) {
                $types = $defaults;
                static::saveMasterItemTypesForTenant($tenantId, $types);
            } else {
                $types = array_values(array_filter($row->permissions, fn($t) => is_array($t) && !empty($t['key']) && !empty($t['name'])));
            }

            // Ensure any distinct item_type already used by this tenant's products is also preserved
            $existingKeys = array_map(fn($t) => strtolower(trim((string) $t['key'])), $types);
            $productTypes = Product::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereNotNull('item_type')
                ->distinct()
                ->pluck('item_type');

            $addedAny = false;
            foreach ($productTypes as $pType) {
                $cleanKey = trim((string) $pType);
                if ($cleanKey !== '' && !in_array(strtolower($cleanKey), $existingKeys, true)) {
                    $types[] = [
                        'id' => 'type_' . substr(md5(strtolower($cleanKey)), 0, 10),
                        'key' => $cleanKey,
                        'name' => ucwords(str_replace(['_', '-'], ' ', $cleanKey)),
                        'default_uom' => 'Unit',
                        'description' => 'Preserved from existing product catalog',
                    ];
                    $existingKeys[] = strtolower($cleanKey);
                    $addedAny = true;
                }
            }

            if ($addedAny) {
                static::saveMasterItemTypesForTenant($tenantId, $types);
            }

            return $types;
        } catch (\Throwable $e) {
            return $defaults;
        }
    }

    /**
     * Persist the tenant's Master Item / Dosage Forms catalog.
     */
    public static function saveMasterItemTypesForTenant(int $tenantId, array $itemTypes): void
    {
        static::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'role_name' => 'master_item_types',
            ],
            [
                'permissions' => array_values($itemTypes),
            ]
        );
    }

    /**
     * Ensure a given Item / Dosage Form exists in the tenant's Master Item Forms catalog.
     */
    public static function ensureItemTypeExistsForTenant(?int $tenantId, ?string $typeValue, ?string $defaultUom = null): string
    {
        $cleanValue = trim((string) $typeValue);
        if ($cleanValue === '') {
            return 'general';
        }
        if (!$tenantId) {
            return $cleanValue;
        }

        $types = static::getMasterItemTypesForTenant($tenantId);
        foreach ($types as $t) {
            if (strcasecmp(trim((string) $t['key']), $cleanValue) === 0 || strcasecmp(trim((string) $t['name']), $cleanValue) === 0) {
                return (string) $t['key'];
            }
        }

        $slugKey = \Illuminate\Support\Str::slug($cleanValue, '_');
        if ($slugKey === '') {
            $slugKey = strtolower(preg_replace('/[^a-zA-Z0-9_]+/', '_', $cleanValue)) ?: 'custom_form';
        }
        $slugKey = substr($slugKey, 0, 48);

        $types[] = [
            'id' => 'type_' . substr(md5(strtolower($slugKey) . uniqid()), 0, 10),
            'key' => $slugKey,
            'name' => $cleanValue,
            'default_uom' => $defaultUom ? trim($defaultUom) : 'Unit',
            'description' => 'Custom item / dosage form',
        ];

        static::saveMasterItemTypesForTenant($tenantId, $types);

        return $slugKey;
    }
}
