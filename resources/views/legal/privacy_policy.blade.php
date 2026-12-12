<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <title>Privacy Policy - PharmaCare POS (JSoftCloud)</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-full font-sans text-slate-800 antialiased py-10 px-4">
    <div class="max-w-3xl mx-auto bg-white rounded-3xl border border-slate-200 shadow-sm p-6 sm:p-10 space-y-6">
        <div class="flex items-center justify-between border-b border-slate-100 pb-5">
            <div class="flex items-center gap-3">
                <img src="{{ asset('icons/icon-192.png') }}" alt="PharmaCare POS" class="w-12 h-12 rounded-2xl shadow-sm">
                <div>
                    <h1 class="text-2xl font-extrabold text-slate-900">Privacy Policy</h1>
                    <p class="text-xs text-slate-500">PharmaCare POS &amp; Inventory · JSoftCloud · Effective Date: {{ date('F Y') }}</p>
                </div>
            </div>
            <a href="{{ route('login') }}" class="px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-slate-800">
                Sign In
            </a>
        </div>

        <section class="space-y-2 text-sm text-slate-600 leading-relaxed">
            <h2 class="text-base font-bold text-slate-900">1. Overview</h2>
            <p>
                <strong>PharmaCare POS</strong> (operated by <strong>JSoftCloud</strong>, available at
                <code>https://pharmacy.jsoftcloud.com</code> and via the <strong>PharmaCare POS</strong> Android application)
                is a multi-tenant point-of-sale, inventory management, and financial ledger platform designed for licensed pharmacies and retail medical shops.
                This Privacy Policy explains how we collect, use, store, and protect information when you use our web and mobile applications.
            </p>
        </section>

        <section class="space-y-2 text-sm text-slate-600 leading-relaxed">
            <h2 class="text-base font-bold text-slate-900">2. Information We Collect</h2>
            <ul class="list-disc list-inside space-y-1">
                <li><strong>Account &amp; Staff Profile Data:</strong> Name, email address, phone number, role permissions, and encrypted password credentials.</li>
                <li><strong>Pharmacy Business Data:</strong> Shop name, address, contact details, product catalog, SKU/barcode records, FEFO batch expiries, GRN supplier records, and sales/return invoices.</li>
                <li><strong>Customer &amp; Prescription Records:</strong> Customer contact details, credit/lending ledger balances, and prescription references entered by authorized pharmacy staff.</li>
                <li><strong>Technical &amp; Session Data:</strong> Standard authentication session cookies and device connectivity state required to maintain secure login sessions.</li>
            </ul>
        </section>

        <section class="space-y-2 text-sm text-slate-600 leading-relaxed">
            <h2 class="text-base font-bold text-slate-900">3. How We Use Information</h2>
            <p>Collected data is used exclusively to provide core pharmacy operations, including:</p>
            <ul class="list-disc list-inside space-y-1">
                <li>Authenticating authorized pharmacy administrators, managers, and cashiers.</li>
                <li>Processing POS bills, inventory deductions, GRN stock intake, supplier payouts, and financial reports.</li>
                <li>Generating thermal receipts, Excel/CSV exports, and PDF audit reports requested by the user.</li>
            </ul>
            <p>We <strong>do not sell, rent, or trade</strong> your personal or business data to third parties or advertisers.</p>
        </section>

        <section class="space-y-2 text-sm text-slate-600 leading-relaxed">
            <h2 class="text-base font-bold text-slate-900">4. Multi-Tenant Data Isolation &amp; Security</h2>
            <p>
                Every registered pharmacy shop operates inside a strictly isolated tenant scope (<code>tenant_id</code>).
                Data is transmitted over encrypted HTTPS/TLS connections, and user passwords are stored using strong one-way cryptographic hashing (bcrypt).
            </p>
        </section>

        <section class="space-y-2 text-sm text-slate-600 leading-relaxed">
            <h2 class="text-base font-bold text-slate-900">5. Data Retention &amp; Account Deletion</h2>
            <p>
                Pharmacy records are retained while your tenant subscription remains active. You may request deletion of your user account or pharmacy tenant data at any time by visiting our
                <a href="{{ route('account.deletion') }}" class="text-emerald-700 font-semibold underline">Account &amp; Data Deletion page</a>.
            </p>
        </section>

        <section class="space-y-2 text-sm text-slate-600 leading-relaxed">
            <h2 class="text-base font-bold text-slate-900">6. Contact Us</h2>
            <p>
                If you have any questions about this Privacy Policy or data protection practices, contact us at:
                <strong class="text-slate-900">jayan.anuranga@gmail.com</strong> (JSoftCloud Support).
            </p>
        </section>
    </div>
</body>
</html>
