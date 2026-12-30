<?php

return [
    // log = write messages to storage/logs (development). Real SMS/WhatsApp providers come later.
    'messaging' => env('RUSH_CARE_MESSAGING', 'log'),

    // manual = nothing is charged (development). pesapal = Pesapal API 3.0, sandbox unless RUSH_CARE_PESAPAL_ENV=live.
    'payments' => env('RUSH_CARE_PAYMENTS', 'manual'),
    'pesapal' => [
        'env' => env('RUSH_CARE_PESAPAL_ENV', 'sandbox'),
        'key' => env('RUSH_CARE_PESAPAL_KEY'),
        'secret' => env('RUSH_CARE_PESAPAL_SECRET'),
        'ipn_id' => env('RUSH_CARE_PESAPAL_IPN_ID'),
    ],

    // Prices from docs/PRD.md (UGX 50,000 a month, UGX 300,000 setup). Grace and trial are business choices, not law.
    'billing' => [
        'monthly_ugx' => (int) env('RUSH_CARE_PRICE_MONTHLY', 50000),
        'setup_ugx' => (int) env('RUSH_CARE_PRICE_SETUP', 300000),
        'grace_days' => (int) env('RUSH_CARE_GRACE_DAYS', 14),
        'trial_days' => (int) env('RUSH_CARE_TRIAL_DAYS', 30),
        // Shown to owners when payments are manual: how to pay Rush Care outside the app.
        'manual_instructions' => env('RUSH_CARE_MANUAL_PAY_TEXT'),
    ],

    // Database backups (docs/RUNBOOK.md). The tool commands can be overridden, e.g. to run them in Docker.
    'backup' => [
        'enabled' => (bool) env('RUSH_CARE_BACKUPS', false),
        'dir' => env('RUSH_CARE_BACKUP_DIR', storage_path('app/backups')),
        'keep_days' => (int) env('RUSH_CARE_BACKUP_KEEP_DAYS', 14),
        'mysqldump' => env('RUSH_CARE_MYSQLDUMP', 'mysqldump'),
        'mysql' => env('RUSH_CARE_MYSQL', 'mysql'),
        'scratch_db' => env('RUSH_CARE_RESTORE_DB'),
    ],

    // The shop whose stock the website sells (an rc_shops id). Web orders become sales on its ledger. Empty = off.
    'storefront' => [
        'shop_id' => env('RUSH_CARE_STOREFRONT_SHOP_ID'),
    ],

    // Support chat: a WhatsApp number in international form without +, e.g. 2567XXXXXXXX. The link is hidden while empty.
    'support_whatsapp' => env('RUSH_CARE_SUPPORT_WHATSAPP'),

    // Sign-in security (ported from IRON): email code on a new device, idle sign-out.
    'login' => [
        // Both off by default on a local dev machine (codes would only land in the mail log); on everywhere else.
        'email_code' => (bool) env('RUSH_CARE_LOGIN_EMAIL_CODE', env('APP_ENV', 'production') !== 'local'),
        'idle_minutes' => (int) env('RUSH_CARE_IDLE_MINUTES', env('APP_ENV', 'production') === 'local' ? 0 : 30), // 0 = off
        'trust_days' => (int) env('RUSH_CARE_TRUST_DAYS', 90),
    ],

    // PharmaOS demand bridge: weekly totals per product, no customer data. Off until the owner sets both values
    // (setting them is the shop's consent to share; PharmaOS also refuses a source without a data-sharing agreement).
    'pharmaos' => [
        'url' => env('RUSH_CARE_PHARMAOS_URL'),   // e.g. https://core.pharmaos.example
        'key' => env('RUSH_CARE_PHARMAOS_KEY'),
        // Shared secret PharmaOS signs recall webhooks with. Empty = webhook off (answers 503).
        'webhook_secret' => env('RUSH_CARE_PHARMAOS_WEBHOOK_SECRET'),   // the "ds_…" key PharmaOS issued for this shop's demand source
    ],

    // Clinical text is shown to staff only after a licensed pharmacist signs it off in docs/clinical-content.md.
    'clinical' => [
        'amr_prompt_approved' => (bool) env('RUSH_CARE_AMR_PROMPT_APPROVED', false),
    ],

    // Years of no credit activity before a customer's name and phone are erased. Off (null) until a lawyer
    // confirms the period. Sales, payments and prescriptions are never deleted by this.
    'retention' => [
        'customer_years' => env('RUSH_CARE_RETAIN_CUSTOMER_YEARS'),
    ],

    // Local only: password for the seeded test owner counter.dev@rushcare.test (see RushCareSeeder). Leave unset elsewhere.
    'dev_password' => env('RUSH_CARE_DEV_PASSWORD'),
];
