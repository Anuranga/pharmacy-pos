<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#059669">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="PharmaCare POS">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}">
    <title>@yield('title', 'Pharmacy POS & Ledger') - PharmaCare</title>

    <!-- Google Fonts: Inter & Outfit -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">

    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        display: ['Outfit', 'sans-serif'],
                        mono: ['JetBrains Mono', 'monospace'],
                    },
                    colors: {
                        primary: {
                            50: '#ecfdf5',
                            100: '#d1fae5',
                            500: '#10b981',
                            600: '#059669',
                            700: '#047857',
                            800: '#065f46',
                            900: '#064e3b',
                        },
                        medical: {
                            blue: '#0284c7',
                            dark: '#0f172a',
                            accent: '#06b6d4',
                        }
                    }
                }
            }
        }
    </script>

    <!-- Alpine.js -->
    <script defer src="https://unpkg.com/alpinejs@3.13.5/dist/cdn.min.js"></script>

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- FontAwesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <!-- Thermal Print & UI Subheading Visibility Styles -->
    @php
        $globalUiSettings = auth()->check()
            ? \App\Models\TenantRolePermission::getUiSettingsForTenant(auth()->user()->tenant_id)
            : ['show_subheadings' => false];
    @endphp
    <style>
        [x-cloak] { display: none !important; }
        @if(empty($globalUiSettings['show_subheadings']))
        .ui-subheading { display: none !important; }
        @endif
        @media print {
            .no-print { display: none !important; }
            .print-only { display: block !important; }
            body { background: white !important; padding: 0 !important; margin: 0 !important; }
        }
        .print-only { display: none; }
    </style>

    @stack('styles')
</head>
<body class="h-full flex flex-col font-sans text-slate-800 antialiased selection:bg-emerald-500 selection:text-white" x-data="{ mobileDrawerOpen: false }">

    <!-- Top Navigation Bar -->
    <header class="no-print bg-slate-900 text-white shadow-lg sticky top-0 z-40 border-b border-slate-800">
        <div class="w-full max-w-[1600px] mx-auto px-2.5 sm:px-4">
            <div class="flex items-center justify-between h-14 gap-1.5">
                
                <!-- Logo & Brand (with Admin Edit Pharmacy Name Modal Trigger) -->
                <div class="flex items-center shrink-0 gap-1" x-data="{ editPharmacyNameModal: false }">
                    <a href="{{ auth()->user()->isSuperAdmin() ? route('super-admin.tenants.index') : route('dashboard') }}" class="flex items-center space-x-2 group">
                        <div class="w-8 h-8 rounded-xl bg-gradient-to-tr from-emerald-600 to-teal-400 flex items-center justify-center text-white shadow-md shadow-emerald-500/20 group-hover:scale-105 transition-transform shrink-0">
                            <i class="fa-solid fa-mortar-pestle text-sm"></i>
                        </div>
                        <div class="min-w-0">
                            <span class="font-display font-bold text-sm xl:text-base tracking-tight text-white flex items-center gap-1 leading-none">
                                <span class="truncate max-w-[145px] xl:max-w-[200px]" title="{{ auth()->user()->tenant->name ?? 'PharmaCare' }}">{{ auth()->user()->tenant->name ?? 'PharmaCare' }}</span>
                                @if(auth()->user()->isSuperAdmin())
                                <span class="text-[9px] bg-amber-500/20 text-amber-300 px-1.5 py-0.5 rounded font-mono font-medium border border-amber-500/30 shrink-0">SUPER ADMIN</span>
                                @endif
                            </span>
                            <span class="text-[9px] text-slate-400 hidden 2xl:block tracking-wider uppercase font-medium mt-0.5">
                                {{ auth()->user()->tenant ? ('Code: ' . auth()->user()->tenant->code) : 'Multi-Tenant Platform Control' }}
                            </span>
                        </div>
                    </a>

                    @if(auth()->user()->isAdmin() && !auth()->user()->isSuperAdmin() && auth()->user()->tenant)
                    <button type="button"
                            @click="editPharmacyNameModal = true"
                            title="Edit Pharmacy Name, Phone & Address"
                            class="p-1 rounded-lg bg-slate-800 hover:bg-emerald-600 text-slate-400 hover:text-white border border-slate-700 transition-colors text-xs cursor-pointer shrink-0">
                        <i class="fa-solid fa-pen-to-square text-[10px]"></i>
                    </button>

                    <!-- Global Admin Modal: Change Pharmacy Name, Phone & Address -->
                    <div x-show="editPharmacyNameModal" x-cloak
                         class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/70 backdrop-blur-xs flex items-center justify-center p-4 text-slate-800">
                        <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200"
                             @click.outside="editPharmacyNameModal = false">
                            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                                <h3 class="font-display font-bold text-base text-slate-900 flex items-center gap-2">
                                    <i class="fa-solid fa-store text-emerald-600"></i>
                                    <span>Edit Pharmacy Name & Profile</span>
                                </h3>
                                <button type="button" @click="editPharmacyNameModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">&times;</button>
                            </div>

                            <form method="POST" action="{{ route('staff.tenant.update') }}" class="space-y-3.5 mt-4 text-xs">
                                @csrf
                                @method('PUT')

                                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between">
                                    <span class="text-slate-500">Shop Tenant Code:</span>
                                    <strong class="font-mono text-emerald-700">{{ auth()->user()->tenant->code }}</strong>
                                </div>

                                <div>
                                    <label class="block font-semibold text-slate-700 mb-1">Pharmacy Shop Name *</label>
                                    <input type="text" name="name" required
                                           value="{{ auth()->user()->tenant->name }}"
                                           placeholder="e.g. City Care Pharmacy"
                                           class="w-full px-3 py-2 border border-slate-300 rounded-xl font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                </div>

                                <div>
                                    <label class="block font-semibold text-slate-700 mb-1">Pharmacy Contact Phone</label>
                                    <input type="text" name="phone"
                                           value="{{ auth()->user()->tenant->phone }}"
                                           placeholder="e.g. +94 11 234 5678"
                                           class="w-full px-3 py-2 border border-slate-300 rounded-xl font-mono focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                </div>

                                <div>
                                    <label class="block font-semibold text-slate-700 mb-1">Pharmacy Address (Printed on Receipts)</label>
                                    <input type="text" name="address"
                                           value="{{ auth()->user()->tenant->address }}"
                                           placeholder="e.g. No. 45, Main Street, Colombo"
                                           class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                </div>

                                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                                    <button type="button" @click="editPharmacyNameModal = false"
                                            class="px-4 py-2 border border-slate-300 rounded-xl text-slate-600 hover:bg-slate-50 font-semibold cursor-pointer">
                                        Cancel
                                    </button>
                                    <button type="submit"
                                            class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-sm cursor-pointer">
                                        Save Pharmacy Name
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                    @endif
                </div>

                <!-- Main Nav Links -->
                <nav class="hidden md:flex items-center space-x-0.5 xl:space-x-1">
                    @if(auth()->user()->isSuperAdmin())
                    <a href="{{ route('super-admin.tenants.index') }}"
                       class="px-2 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all flex items-center gap-1.5 {{ request()->routeIs('super-admin.*') ? 'bg-amber-600 text-white shadow-sm' : 'text-amber-300 hover:text-white hover:bg-slate-800' }}">
                        <i class="fa-solid fa-crown"></i>
                        <span>Tenants Control</span>
                    </a>
                    @endif

                    @if(!auth()->user()->isSuperAdmin())
                    <!-- Executive Dashboard -->
                    @if(auth()->user()->hasPermission('view_dashboard'))
                    <a href="{{ route('dashboard') }}" 
                       class="px-2 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all flex items-center gap-1.5 {{ request()->routeIs('dashboard') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                        <i class="fa-solid fa-gauge-high {{ request()->routeIs('dashboard') ? 'text-white' : 'text-emerald-400' }}"></i>
                        <span>Dashboard</span>
                    </a>
                    @endif

                    <!-- POS Terminal -->
                    @if(auth()->user()->hasPermission('pos_access'))
                    <a href="{{ route('pos.index') }}" 
                       class="px-2 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all flex items-center gap-1.5 {{ request()->routeIs('pos.*') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                        <i class="fa-solid fa-cash-register {{ request()->routeIs('pos.*') ? 'text-white' : 'text-emerald-400' }}"></i>
                        <span>POS Counter</span>
                    </a>
                    @endif

                    <!-- Master Data -->
                    @if(auth()->user()->hasPermission('manage_master_data'))
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button @click="open = !open" 
                                class="px-2 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all flex items-center gap-1 cursor-pointer {{ request()->routeIs('master.*') ? 'bg-slate-800 text-emerald-400' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                            <i class="fa-solid fa-boxes-stacked"></i>
                            <span>Master Data</span>
                            <i class="fa-solid fa-chevron-down text-[9px] transition-transform" :class="{ 'rotate-180': open }"></i>
                        </button>
                        <div x-show="open" x-cloak
                             class="absolute left-0 mt-2 w-56 rounded-xl bg-slate-900 border border-slate-800 shadow-2xl py-2 z-50 text-sm">
                            <a href="{{ route('master.index') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-medium">
                                <i class="fa-solid fa-pills mr-2 text-emerald-400"></i> Drug Catalog (Products)
                            </a>
                            <a href="{{ route('master.products.create') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-medium">
                                <i class="fa-solid fa-plus-circle mr-2 text-emerald-400"></i> Add New Medication
                            </a>
                            <a href="{{ route('master.categories') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-medium">
                                <i class="fa-solid fa-tags mr-2 text-emerald-400"></i> Therapeutic Categories
                            </a>
                            <a href="{{ route('master.uoms') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-medium">
                                <i class="fa-solid fa-ruler-combined mr-2 text-emerald-400"></i> Unit of Measurements (UOM)
                            </a>
                            <a href="{{ route('master.item-types') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-medium">
                                <i class="fa-solid fa-capsules mr-2 text-emerald-400"></i> Item / Dosage Forms
                            </a>
                            <div class="border-t border-slate-800 my-1"></div>
                            <a href="{{ route('customers.index') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-medium">
                                <i class="fa-solid fa-users mr-2 text-emerald-400"></i> Customer & Debtor Master
                            </a>
                        </div>
                    </div>
                    @endif

                    <!-- GRN Procurement & Branch Transfers -->
                    @if(auth()->user()->hasPermission('manage_grn') || auth()->user()->hasPermission('view_stock_transfers') || auth()->user()->hasPermission('create_stock_transfers'))
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button @click="open = !open" 
                                class="px-2 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all flex items-center gap-1 cursor-pointer {{ request()->routeIs('grn.*') || request()->routeIs('transfers.*') ? 'bg-slate-800 text-emerald-400' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                            <i class="fa-solid fa-truck-ramp-box"></i>
                            <span>GRN</span>
                            <i class="fa-solid fa-chevron-down text-[9px] transition-transform" :class="{ 'rotate-180': open }"></i>
                        </button>
                        <div x-show="open" x-cloak
                             class="absolute left-0 mt-2 w-60 rounded-xl bg-slate-900 border border-slate-800 shadow-2xl py-2 z-50 text-sm">
                            @if(auth()->user()->hasPermission('manage_grn'))
                            <a href="{{ route('grn.create') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-medium">
                                <i class="fa-solid fa-file-invoice mr-2 text-emerald-400"></i> New GRN Entry
                            </a>
                            <a href="{{ route('grn.index') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-medium">
                                <i class="fa-solid fa-list-check mr-2 text-emerald-400"></i> GRN Audit Register
                            </a>
                            <a href="{{ route('grn.item-history') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-medium">
                                <i class="fa-solid fa-clock-rotate-left mr-2 text-teal-400"></i> Item-Wise GRN History
                            </a>
                            @endif
                            @if(auth()->user()->hasPermission('view_stock_transfers') || auth()->user()->hasPermission('create_stock_transfers'))
                            <div class="border-t border-slate-800 my-1"></div>
                            @if(auth()->user()->hasPermission('create_stock_transfers'))
                            <a href="{{ route('transfers.create') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-sky-400 font-medium">
                                <i class="fa-solid fa-right-left mr-2 text-sky-400"></i> Branch Transfer (Internal GRN)
                            </a>
                            @endif
                            <a href="{{ route('transfers.index') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-sky-400 font-medium">
                                <i class="fa-solid fa-truck-arrow-right mr-2 text-sky-400"></i> Transfer Audit Monitor
                            </a>
                            @endif
                        </div>
                    </div>
                    @endif

                    <!-- Customers & Lending -->
                    @if(auth()->user()->hasPermission('manage_customers'))
                    <a href="{{ route('customers.index') }}" 
                       class="px-2 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all flex items-center gap-1.5 {{ request()->routeIs('customers.*') ? 'bg-slate-800 text-emerald-400' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                        <i class="fa-solid fa-users"></i>
                        <span>Customers</span>
                    </a>
                    @endif

                    <!-- Suppliers & AP -->
                    @if(auth()->user()->hasPermission('manage_suppliers'))
                    <a href="{{ route('suppliers.index') }}" 
                       class="px-2 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all flex items-center gap-1.5 {{ request()->routeIs('suppliers.*') ? 'bg-slate-800 text-emerald-400' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                        <i class="fa-solid fa-building-wheat"></i>
                        <span>Suppliers</span>
                    </a>
                    @endif

                    <!-- Returns Hub -->
                    @if(auth()->user()->hasPermission('manage_customer_returns') || auth()->user()->hasPermission('manage_supplier_returns'))
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button @click="open = !open" 
                                class="px-2 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all flex items-center gap-1 cursor-pointer {{ request()->routeIs('returns.*') ? 'bg-slate-800 text-emerald-400' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                            <i class="fa-solid fa-rotate-left text-amber-400"></i>
                            <span>Returns</span>
                            <i class="fa-solid fa-chevron-down text-[9px] transition-transform" :class="{ 'rotate-180': open }"></i>
                        </button>
                        <div x-show="open" x-cloak
                             class="absolute left-0 mt-2 w-64 rounded-xl bg-slate-900 border border-slate-800 shadow-2xl py-2 z-50 text-sm">
                            @if(auth()->user()->hasPermission('manage_customer_returns'))
                            <a href="{{ route('returns.customer.create') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-medium">
                                <i class="fa-solid fa-receipt mr-2 text-emerald-400"></i> Customer Bill Return
                            </a>
                            @endif
                            @if(auth()->user()->hasPermission('manage_supplier_returns'))
                            <a href="{{ route('returns.supplier.create') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-medium">
                                <i class="fa-solid fa-truck-ramp-box mr-2 text-indigo-400"></i> Shop GRN Return (Supplier)
                            </a>
                            @endif
                            <div class="border-t border-slate-800 my-1"></div>
                            <a href="{{ route('returns.index') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-medium">
                                <i class="fa-solid fa-list-check mr-2 text-amber-400"></i> Returns Audit Register
                            </a>
                        </div>
                    </div>
                    @endif

                    <!-- Reports Hub -->
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button @click="open = !open" 
                                class="px-2 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all flex items-center gap-1 cursor-pointer {{ request()->routeIs('reports.*') ? 'bg-slate-800 text-emerald-400' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                            <i class="fa-solid fa-chart-line text-emerald-400"></i>
                            <span>Reports</span>
                            <i class="fa-solid fa-chevron-down text-[9px] transition-transform" :class="{ 'rotate-180': open }"></i>
                        </button>
                        <div x-show="open" x-cloak
                             class="absolute right-0 mt-2 w-72 rounded-xl bg-slate-900 border border-slate-800 shadow-2xl py-2 z-50 text-sm max-h-[85vh] overflow-y-auto divide-y divide-slate-800">
                            
                            <!-- Clinical & POS Reports -->
                            <div class="py-1">
                                <div class="px-4 py-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">Sales & Cashier</div>
                                @if(auth()->user()->hasPermission('view_eod_report'))
                                <a href="{{ route('reports.eod-z-report') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400">
                                    <i class="fa-solid fa-calculator w-5 text-emerald-400"></i> 11. EOD Z-Report (Register Close)
                                </a>
                                @endif
                                @if(auth()->user()->hasPermission('view_management_reports'))
                                <a href="{{ route('reports.sales-by-customer') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400">
                                    <i class="fa-solid fa-trophy w-5 text-amber-400"></i> 5. Sales by Customer
                                </a>
                                <a href="{{ route('reports.patient-rx-history') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400">
                                    <i class="fa-solid fa-file-prescription w-5 text-cyan-400"></i> 7. Patient Rx & Controlled History
                                </a>
                                @endif
                            </div>

                            <!-- Customers & Lending -->
                            @if(auth()->user()->hasPermission('view_management_reports'))
                            <div class="py-1">
                                <div class="px-4 py-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">Receivables & Lending</div>
                                <a href="{{ route('reports.customer-vs-transaction') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400">
                                    <i class="fa-solid fa-receipt w-5 text-teal-400"></i> 1. Customer vs Transaction
                                </a>
                                <a href="{{ route('reports.customer-aging') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400">
                                    <i class="fa-solid fa-business-time w-5 text-rose-400"></i> 3. Customer A/R Aging (0-90+d)
                                </a>
                                <a href="{{ route('reports.customer-balance-summary') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400">
                                    <i class="fa-solid fa-scale-balanced w-5 text-blue-400"></i> 4. Customer Balance Summary
                                </a>
                                <a href="{{ route('reports.customer-extra-payments') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400">
                                    <i class="fa-solid fa-wallet w-5 text-emerald-400"></i> 6. Customer Extra Payments
                                </a>
                            </div>

                            <!-- Inventory & Suppliers -->
                            <div class="py-1">
                                <div class="px-4 py-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">Inventory & Financials</div>
                                <a href="{{ route('reports.item-vs-transaction') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-semibold">
                                    <i class="fa-solid fa-capsules w-5 text-emerald-400"></i> 13. Item vs Transaction (Sold & GRN)
                                </a>
                                <a href="{{ route('reports.item-stock-movement') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400 font-semibold">
                                    <i class="fa-solid fa-arrows-left-right-to-line w-5 text-teal-400"></i> 12. Item Stock Movement (PDF/Excel)
                                </a>
                                <a href="{{ route('reports.expiry-alerts') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400">
                                    <i class="fa-solid fa-triangle-exclamation w-5 text-amber-500"></i> 9. FEFO Expiry Alerts
                                </a>
                                <a href="{{ route('reports.inventory-valuation') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400">
                                    <i class="fa-solid fa-boxes-packing w-5 text-indigo-400"></i> 8. Inventory Valuation
                                </a>
                                <a href="{{ route('reports.supplier-vs-transaction') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400">
                                    <i class="fa-solid fa-truck-moving w-5 text-sky-400"></i> 2. Supplier vs Transaction
                                </a>
                                <a href="{{ route('reports.profit-loss') }}" class="block px-4 py-2 text-slate-200 hover:bg-slate-800 hover:text-emerald-400">
                                    <i class="fa-solid fa-chart-pie w-5 text-emerald-400"></i> 10. Profit & Loss Statement
                                </a>
                            </div>
                            @endif
                        </div>
                    </div>

                    <!-- Pharmacy Admin: Staff & Role Permissions -->
                    @if(auth()->user()->isAdmin())
                    <a href="{{ route('staff.index') }}"
                       class="px-2 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all flex items-center gap-1.5 {{ request()->routeIs('staff.*') ? 'bg-purple-600 text-white shadow-sm' : 'text-purple-300 hover:text-white hover:bg-slate-800' }}">
                        <i class="fa-solid fa-user-gear"></i>
                        <span>Staff & Roles</span>
                    </a>
                    @endif
                    @endif
                </nav>

                <!-- User Profile, Active Branch Badge/Switcher, Mobile Menu Toggle & Prominent Logout -->
                <div class="flex items-center space-x-2 shrink-0">
                    @if(!auth()->user()->isSuperAdmin() && auth()->user()->tenant_id)
                        @php
                            $navBranches = \App\Models\Branch::withoutGlobalScopes()
                                ->where('tenant_id', auth()->user()->tenant_id)
                                ->where('is_active', true)
                                ->orderByDesc('is_main')
                                ->orderBy('name')
                                ->get();
                            $navActiveBranchId = auth()->user()->activeBranchId();
                            $navActiveBranch = $navActiveBranchId ? $navBranches->firstWhere('id', $navActiveBranchId) : null;
                        @endphp
                        @if(auth()->user()->isAdmin() && $navBranches->count() > 1)
                        <form method="POST" action="{{ route('staff.branches.switch') }}" class="hidden sm:inline-flex items-center">
                            @csrf
                            <div class="relative flex items-center bg-slate-800 border border-sky-500/40 rounded-xl px-2 py-1">
                                <i class="fa-solid fa-code-branch text-sky-400 text-[10px] mr-1.5"></i>
                                <select name="branch_id" onchange="this.form.submit()"
                                        title="Switch Active Branch (Owner)"
                                        class="bg-transparent text-[11px] font-bold text-sky-200 focus:outline-none cursor-pointer pr-1">
                                    <option value="all" class="bg-slate-900 text-white" {{ !$navActiveBranchId ? 'selected' : '' }}>All Branches</option>
                                    @foreach($navBranches as $nb)
                                    <option value="{{ $nb->id }}" class="bg-slate-900 text-white" {{ (int) $navActiveBranchId === (int) $nb->id ? 'selected' : '' }}>
                                        {{ $nb->name }}
                                    </option>
                                    @endforeach
                                </select>
                            </div>
                        </form>
                        @elseif($navActiveBranch && $navBranches->count() > 1)
                        <span class="hidden sm:inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-sky-500/15 border border-sky-500/30 text-sky-300 text-[11px] font-bold"
                              title="Assigned Branch (Locked)">
                            <i class="fa-solid fa-location-dot text-[10px]"></i>
                            <span>{{ $navActiveBranch->name }}</span>
                        </span>
                        @endif
                    @endif

                    <!-- Mobile Hamburger Button -->
                    <button type="button"
                            @click="mobileDrawerOpen = !mobileDrawerOpen"
                            aria-label="Open Mobile Menu"
                            class="md:hidden w-9 h-9 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 flex items-center justify-center cursor-pointer">
                        <i class="fa-solid" :class="mobileDrawerOpen ? 'fa-xmark text-base' : 'fa-bars text-sm'"></i>
                    </button>

                    <!-- User Profile & Shift -->
                    <div class="flex items-center space-x-2 bg-slate-800/80 px-2.5 py-1 rounded-xl border border-slate-700/80">
                        <div class="w-7 h-7 rounded-lg flex items-center justify-center font-bold text-[11px] {{ auth()->user()->isAdmin() ? 'bg-purple-600 text-white' : 'bg-emerald-600 text-white' }}">
                            {{ auth()->user()->isAdmin() ? 'ADM' : 'CSH' }}
                        </div>
                        <div class="text-left hidden xl:block">
                            <div class="text-xs font-semibold text-white leading-tight truncate max-w-[110px]">{{ auth()->user()->name }}</div>
                            <div class="text-[9px] text-emerald-400 uppercase tracking-wider font-mono font-medium">{{ auth()->user()->role->label }}</div>
                        </div>

                        <!-- Prominent Logout Button -->
                        <form method="POST" action="{{ route('logout') }}" class="inline">
                            @csrf
                            <button type="submit" title="Logout" class="px-2 py-1 rounded-lg bg-rose-500/15 hover:bg-rose-600 text-rose-400 hover:text-white border border-rose-500/30 transition-all text-xs font-semibold flex items-center gap-1">
                                <i class="fa-solid fa-power-off text-[11px]"></i>
                                <span>Logout</span>
                            </button>
                        </form>
                    </div>
                </div>

            </div>
        </div>
    </header>

    <!-- Global Alert Messages -->
    @if(session('success') || session('error') || (isset($errors) && $errors->any()))
    <div class="no-print max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-3">
        @if(session('success'))
        <div class="rounded-2xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs sm:text-sm text-emerald-800 flex items-center justify-between gap-3 shadow-xs"
             x-data="{ show: true }"
             x-init="setTimeout(() => show = false, 4500)"
             x-show="show"
             x-transition>
            <div class="flex items-center gap-2.5">
                <i class="fa-solid fa-circle-check text-emerald-600 text-base"></i>
                <span class="font-semibold">{{ session('success') }}</span>
            </div>
            <button type="button" @click="show = false" class="w-6 h-6 rounded-lg hover:bg-emerald-100 text-emerald-600 hover:text-emerald-900 flex items-center justify-center font-bold cursor-pointer shrink-0">&times;</button>
        </div>
        @endif

        @if(session('error'))
        <div class="rounded-xl bg-rose-50 border border-rose-200 p-3.5 text-sm text-rose-800 flex items-center justify-between shadow-sm" x-data="{ show: true }" x-show="show">
            <div class="flex items-center gap-2.5">
                <i class="fa-solid fa-triangle-exclamation text-rose-600 text-base"></i>
                <span class="font-medium">{{ session('error') }}</span>
            </div>
            <button @click="show = false" class="text-rose-600 hover:text-rose-900">&times;</button>
        </div>
        @endif

        @if($errors->any())
        <div class="rounded-xl bg-amber-50 border border-amber-200 p-3.5 text-sm text-amber-800 shadow-sm" x-data="{ show: true }" x-show="show">
            <div class="font-semibold flex items-center gap-2 mb-1">
                <i class="fa-solid fa-circle-exclamation text-amber-600"></i> Please resolve the following errors:
            </div>
            <ul class="list-disc list-inside text-xs space-y-0.5 text-amber-700">
                @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
        @endif
    </div>
    @endif

    <!-- Mobile Slide-Over Navigation Drawer (Phones & Small Tablets) -->
    <div x-show="mobileDrawerOpen" x-cloak class="no-print md:hidden fixed inset-0 z-50 flex">
        <div class="fixed inset-0 bg-slate-950/70 backdrop-blur-xs" @click="mobileDrawerOpen = false"></div>
        <div class="relative ml-auto w-72 max-w-[85vw] bg-slate-900 text-white h-full shadow-2xl border-l border-slate-800 flex flex-col overflow-y-auto">
            <div class="p-4 border-b border-slate-800 flex items-center justify-between">
                <div>
                    <div class="font-display font-bold text-sm text-white">{{ auth()->user()->tenant->name ?? 'PharmaCare POS' }}</div>
                    <div class="text-[10px] font-mono text-emerald-400">{{ auth()->user()->name }} · {{ auth()->user()->role->label }}</div>
                </div>
                <button type="button" @click="mobileDrawerOpen = false" class="w-8 h-8 rounded-lg bg-slate-800 text-slate-300 flex items-center justify-center">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="p-3 space-y-1 text-xs flex-1">
                <!-- 1-Tap PWA Install Button (Shown when supported on Android Chrome) -->
                <button type="button" id="pwaInstallBtn" style="display:none;"
                        onclick="triggerPwaInstall()"
                        class="w-full mb-2 px-3 py-2.5 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-500 text-white font-bold flex items-center justify-center gap-2 shadow-md">
                    <i class="fa-solid fa-mobile-screen-button"></i>
                    <span>Install Mobile App</span>
                </button>

                @if(auth()->user()->isSuperAdmin())
                <a href="{{ route('super-admin.tenants.index') }}" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl font-semibold {{ request()->routeIs('super-admin.*') ? 'bg-amber-600 text-white' : 'text-amber-300 hover:bg-slate-800' }}">
                    <i class="fa-solid fa-crown w-4"></i> Tenants Control
                </a>
                @else
                    @if(auth()->user()->hasPermission('view_dashboard'))
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl font-semibold {{ request()->routeIs('dashboard') ? 'bg-emerald-600 text-white' : 'text-slate-200 hover:bg-slate-800' }}">
                        <i class="fa-solid fa-gauge-high w-4 text-emerald-400"></i> Dashboard
                    </a>
                    @endif
                    @if(auth()->user()->hasPermission('pos_access'))
                    <a href="{{ route('pos.index') }}" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl font-semibold {{ request()->routeIs('pos.*') ? 'bg-emerald-600 text-white' : 'text-slate-200 hover:bg-slate-800' }}">
                        <i class="fa-solid fa-cash-register w-4 text-emerald-400"></i> POS Counter
                    </a>
                    @endif
                    @if(auth()->user()->hasPermission('manage_master_data'))
                    <div class="pt-2 pb-1 px-3 text-[10px] font-bold uppercase tracking-wider text-slate-500">Master Data & Inventory</div>
                    <a href="{{ route('master.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-pills w-4 text-emerald-400"></i> Drug Catalog
                    </a>
                    <a href="{{ route('master.products.create') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-plus-circle w-4 text-emerald-400"></i> Add Medication
                    </a>
                    <a href="{{ route('master.categories') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-tags w-4 text-emerald-400"></i> Categories
                    </a>
                    <a href="{{ route('master.uoms') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-ruler-combined w-4 text-emerald-400"></i> Unit of Measurements
                    </a>
                    <a href="{{ route('master.item-types') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-capsules w-4 text-emerald-400"></i> Item / Dosage Forms
                    </a>
                    @endif
                    @if(auth()->user()->hasPermission('manage_grn'))
                    <div class="pt-2 pb-1 px-3 text-[10px] font-bold uppercase tracking-wider text-slate-500">Procurement & Ledgers</div>
                    <a href="{{ route('grn.create') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-truck-ramp-box w-4 text-emerald-400"></i> New GRN Entry
                    </a>
                    <a href="{{ route('grn.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-list-check w-4 text-teal-400"></i> GRN Audit Register
                    </a>
                    <a href="{{ route('transfers.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-sky-300 hover:bg-slate-800">
                        <i class="fa-solid fa-right-left w-4 text-sky-400"></i> Branch Transfers (Internal GRN)
                    </a>
                    @endif
                    @if(auth()->user()->hasPermission('manage_customers'))
                    <a href="{{ route('customers.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-users w-4 text-sky-400"></i> Customers & Lending
                    </a>
                    @endif
                    @if(auth()->user()->hasPermission('manage_suppliers'))
                    <a href="{{ route('suppliers.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-building-wheat w-4 text-amber-400"></i> Suppliers & AP
                    </a>
                    @endif
                    @if(auth()->user()->hasPermission('manage_customer_returns') || auth()->user()->hasPermission('manage_supplier_returns'))
                    <a href="{{ route('returns.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-rotate-left w-4 text-amber-400"></i> Returns Hub
                    </a>
                    @endif
                    <div class="pt-2 pb-1 px-3 text-[10px] font-bold uppercase tracking-wider text-slate-500">Reports & Admin</div>
                    @if(auth()->user()->hasPermission('view_management_reports'))
                    <a href="{{ route('reports.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-chart-line w-4 text-emerald-400"></i> All Reports Hub (13)
                    </a>
                    <a href="{{ route('reports.item-stock-movement') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-arrows-left-right-to-line w-4 text-teal-400"></i> Item Stock Movement
                    </a>
                    <a href="{{ route('reports.item-vs-transaction') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-capsules w-4 text-emerald-400"></i> Item vs Transaction
                    </a>
                    @elseif(auth()->user()->hasPermission('view_eod_report'))
                    <a href="{{ route('reports.eod-z-report') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-200 hover:bg-slate-800">
                        <i class="fa-solid fa-calculator w-4 text-emerald-400"></i> EOD Z-Report
                    </a>
                    @endif
                    @if(auth()->user()->isAdmin())
                    <a href="{{ route('staff.index') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-purple-300 hover:bg-slate-800">
                        <i class="fa-solid fa-user-gear w-4 text-purple-400"></i> Staff & Roles
                    </a>
                    @endif
                @endif
            </div>
        </div>
    </div>

    <!-- Main Content Area -->
    <main class="flex-1 overflow-x-hidden pb-16 md:pb-0">
        @yield('content')
    </main>

    <!-- Native-Style Mobile Bottom Navigation Bar -->
    @if(!auth()->user()->isSuperAdmin())
    <nav class="no-print md:hidden fixed bottom-0 inset-x-0 z-40 bg-slate-900/95 backdrop-blur-md border-t border-slate-800 text-slate-400 grid grid-cols-5 h-15"
         style="padding-bottom: env(safe-area-inset-bottom);">
        <a href="{{ route('dashboard') }}" class="flex flex-col items-center justify-center py-2 text-[10px] font-semibold {{ request()->routeIs('dashboard') ? 'text-emerald-400' : 'text-slate-400' }}">
            <i class="fa-solid fa-gauge-high text-base mb-0.5"></i>
            <span>Home</span>
        </a>
        <a href="{{ route('pos.index') }}" class="flex flex-col items-center justify-center py-2 text-[10px] font-semibold {{ request()->routeIs('pos.*') ? 'text-emerald-400' : 'text-slate-400' }}">
            <i class="fa-solid fa-cash-register text-base mb-0.5"></i>
            <span>POS</span>
        </a>
        @if(auth()->user()->hasPermission('manage_master_data'))
        <a href="{{ route('master.index') }}" class="flex flex-col items-center justify-center py-2 text-[10px] font-semibold {{ request()->routeIs('master.*') ? 'text-emerald-400' : 'text-slate-400' }}">
            <i class="fa-solid fa-boxes-stacked text-base mb-0.5"></i>
            <span>Catalog</span>
        </a>
        @else
        <a href="{{ route('customers.index') }}" class="flex flex-col items-center justify-center py-2 text-[10px] font-semibold {{ request()->routeIs('customers.*') ? 'text-emerald-400' : 'text-slate-400' }}">
            <i class="fa-solid fa-users text-base mb-0.5"></i>
            <span>Customers</span>
        </a>
        @endif
        @if(auth()->user()->hasPermission('view_management_reports'))
        <a href="{{ route('reports.index') }}" class="flex flex-col items-center justify-center py-2 text-[10px] font-semibold {{ request()->routeIs('reports.*') ? 'text-emerald-400' : 'text-slate-400' }}">
            <i class="fa-solid fa-chart-line text-base mb-0.5"></i>
            <span>Reports</span>
        </a>
        @else
        <a href="{{ route('reports.eod-z-report') }}" class="flex flex-col items-center justify-center py-2 text-[10px] font-semibold {{ request()->routeIs('reports.*') ? 'text-emerald-400' : 'text-slate-400' }}">
            <i class="fa-solid fa-calculator text-base mb-0.5"></i>
            <span>Z-Report</span>
        </a>
        @endif
        <button type="button" @click="mobileDrawerOpen = true" class="flex flex-col items-center justify-center py-2 text-[10px] font-semibold text-slate-400 hover:text-white cursor-pointer">
            <i class="fa-solid fa-bars text-base mb-0.5"></i>
            <span>Menu</span>
        </button>
    </nav>
    @endif

    <!-- Global Page & Report Loading Spinner Overlay -->
    <div id="globalPageLoader"
         style="display: none;"
         class="no-print fixed inset-0 z-[100] bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 transition-opacity">
        <div class="bg-white rounded-3xl px-7 py-6 shadow-2xl border border-slate-200 flex flex-col items-center text-center max-w-xs w-full space-y-3">
            <div class="relative w-14 h-14 flex items-center justify-center">
                <div class="absolute inset-0 rounded-full border-4 border-emerald-100"></div>
                <div class="absolute inset-0 rounded-full border-4 border-emerald-600 border-t-transparent animate-spin"></div>
                <i class="fa-solid fa-mortar-pestle text-emerald-600 text-lg"></i>
            </div>
            <div>
                <h4 id="globalPageLoaderTitle" class="font-display font-extrabold text-sm text-slate-900">
                    Loading Report & Data...
                </h4>
                <p id="globalPageLoaderSubtitle" class="text-[11px] text-slate-500 mt-0.5">
                    Please wait while records are being processed
                </p>
            </div>
        </div>
    </div>

    <!-- Global Confirmation & Notification Helpers -->
    <script>
        function confirmDeleteForm(event, itemName, itemType = 'Record') {
            event.preventDefault();
            const form = event.target;
            Swal.fire({
                title: `Delete ${itemType}?`,
                html: `Are you sure you want to delete <strong>${itemName}</strong>?<br><span class="text-xs text-slate-500 mt-1 block">This action will remove the ${itemType.toLowerCase()} from your active records.</span>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#e11d48',
                cancelButtonColor: '#64748b',
                confirmButtonText: '<i class="fa-solid fa-trash-can mr-1"></i> Yes, Delete',
                cancelButtonText: 'Cancel',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        }

        function confirmBalanceAdjustment(event, entityName, entityType = 'Account') {
            event.preventDefault();
            const form = event.target;
            const modeSelect = form.querySelector('[name="adjustment_mode"]');
            const amountInput = form.querySelector('[name="amount"]');
            const modeText = modeSelect ? modeSelect.options[modeSelect.selectedIndex].text : 'Adjust Balance';
            const amountVal = amountInput ? parseFloat(amountInput.value || 0).toFixed(2) : '0.00';

            Swal.fire({
                title: `Confirm ${entityType} Balance Adjustment?`,
                html: `<div class="text-left text-xs bg-slate-50 p-3 rounded-xl border border-slate-200 space-y-1 mt-2">
                        <div><span class="text-slate-500">${entityType}:</span> <strong class="text-slate-900">${entityName}</strong></div>
                        <div><span class="text-slate-500">Adjustment Mode:</span> <strong class="text-indigo-700">${modeText}</strong></div>
                        <div><span class="text-slate-500">Adjustment Amount:</span> <strong class="font-mono text-emerald-700">Rs. ${amountVal}</strong></div>
                       </div>
                       <p class="text-xs text-slate-500 mt-2">Click <strong>Confirm & Proceed</strong> to save this balance change to the ledger.</p>`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#059669',
                cancelButtonColor: '#64748b',
                confirmButtonText: '<i class="fa-solid fa-check-circle mr-1"></i> Confirm & Proceed',
                cancelButtonText: 'Cancel',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        }

        function showPageLoader(title = 'Loading Report & Data...', subtitle = 'Please wait while records are being processed') {
            const loader = document.getElementById('globalPageLoader');
            const titleEl = document.getElementById('globalPageLoaderTitle');
            const subEl = document.getElementById('globalPageLoaderSubtitle');
            if (titleEl && title) titleEl.textContent = title;
            if (subEl && subtitle) subEl.textContent = subtitle;
            if (loader) loader.style.display = 'flex';
        }

        function hidePageLoader() {
            const loader = document.getElementById('globalPageLoader');
            if (loader) loader.style.display = 'none';
        }

        window.addEventListener('pageshow', () => {
            hidePageLoader();
        });

        document.addEventListener('DOMContentLoaded', () => {
            hidePageLoader();

            // Automatically show loading spinner on report filter form submissions & report/pagination navigation
            document.querySelectorAll('form[method="GET"], form[method="get"]').forEach(form => {
                form.addEventListener('submit', () => {
                    showPageLoader('Applying Filters & Loading Data...', 'Calculating totals and preparing your view');
                });
            });

            document.addEventListener('click', (e) => {
                const link = e.target.closest('a[href]');
                if (!link) return;
                const href = link.getAttribute('href') || '';
                if (
                    link.target === '_blank' ||
                    link.hasAttribute('download') ||
                    href.startsWith('#') ||
                    href.startsWith('javascript:') ||
                    href.includes('export=csv') ||
                    e.ctrlKey || e.metaKey || e.shiftKey
                ) {
                    return;
                }
                if (href.includes('/reports') || href.includes('page=') || link.closest('nav[role="navigation"]')) {
                    showPageLoader('Loading Page...', 'Fetching records from database');
                }
            });
            @if(session('success'))
            Swal.fire({
                icon: 'success',
                title: 'Success',
                text: @json(session('success')),
                timer: 3200,
                showConfirmButton: false,
                toast: true,
                position: 'top-end',
                timerProgressBar: true
            });
            @endif

            @if(session('error'))
            Swal.fire({
                icon: 'error',
                title: 'Action Blocked / Error',
                text: @json(session('error')),
                confirmButtonColor: '#e11d48'
            });
            @endif
        });

        // Register PWA Service Worker & Capture 1-Tap Android Install Prompt
        let deferredPwaPrompt = null;
        window.addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            deferredPwaPrompt = e;
            const btn = document.getElementById('pwaInstallBtn');
            if (btn) btn.style.display = 'flex';
        });

        function triggerPwaInstall() {
            if (!deferredPwaPrompt) return;
            deferredPwaPrompt.prompt();
            deferredPwaPrompt.userChoice.finally(() => {
                deferredPwaPrompt = null;
                const btn = document.getElementById('pwaInstallBtn');
                if (btn) btn.style.display = 'none';
            });
        }

        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw.js').catch(() => {});
            });
        }
    </script>

    @stack('scripts')
</body>
</html>
