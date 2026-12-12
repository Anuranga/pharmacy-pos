<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <title>Account &amp; Data Deletion - PharmaCare POS (JSoftCloud)</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-full font-sans text-slate-800 antialiased py-10 px-4">
    <div class="max-w-2xl mx-auto bg-white rounded-3xl border border-slate-200 shadow-sm p-6 sm:p-10 space-y-6">
        <div class="flex items-center justify-between border-b border-slate-100 pb-5">
            <div class="flex items-center gap-3">
                <img src="{{ asset('icons/icon-192.png') }}" alt="PharmaCare POS" class="w-12 h-12 rounded-2xl shadow-sm">
                <div>
                    <h1 class="text-2xl font-extrabold text-slate-900">Account &amp; Data Deletion</h1>
                    <p class="text-xs text-slate-500">PharmaCare POS · JSoftCloud</p>
                </div>
            </div>
            <a href="{{ route('privacy.policy') }}" class="px-3.5 py-2 rounded-xl border border-slate-300 text-slate-700 text-xs font-bold hover:bg-slate-50">
                Privacy Policy
            </a>
        </div>

        <div class="space-y-3 text-sm text-slate-600 leading-relaxed">
            <p>
                You may request permanent deletion of your <strong>PharmaCare POS</strong> staff account or your entire Pharmacy Shop tenant workspace and associated records at any time.
            </p>

            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-2">
                <h2 class="text-sm font-bold text-slate-900">How to Request Deletion</h2>
                <ol class="list-decimal list-inside space-y-1 text-xs sm:text-sm">
                    <li>Send an email to <strong class="text-slate-900">jayan.anuranga@gmail.com</strong> with the subject <code>PharmaCare Account Deletion Request</code>.</li>
                    <li>Include your registered <strong>Login Email Address</strong> and <strong>Pharmacy Shop Name / Tenant Code</strong>.</li>
                    <li>Our support team will verify ownership and permanently delete your account and tenant data within <strong>7 business days</strong>.</li>
                </ol>
            </div>

            <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-900">
                <strong>What gets deleted:</strong> Your user profile, login credentials, product catalog, stock batches, customer/supplier ledgers, and transaction history belonging to your tenant. Statutory financial logs required by local law, if any, are anonymized upon request.
            </div>
        </div>
    </div>
</body>
</html>
