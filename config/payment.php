<?php

return [
    // Application fees (₹). Editable by the super admin from the panel in step 4.
    'fees' => [
        'first_course' => (int) env('FEE_FIRST_COURSE', 500),
        'additional_course' => (int) env('FEE_ADDITIONAL_COURSE', 200),
        'residence' => (int) env('FEE_RESIDENCE', 1000),
        'course_after_payment' => (int) env('FEE_COURSE_AFTER_PAYMENT', 500),
        'residence_after_payment' => (int) env('FEE_RESIDENCE_AFTER_PAYMENT', 1000),
    ],

    // Applicants can ask us to re-check an unconfirmed payment with SBI after this many minutes.
    'status_check_after_minutes' => (int) env('PAYMENT_STATUS_CHECK_AFTER', 45),

    // Automatic background re-check stops after this many hours.
    'reconcile_max_hours' => (int) env('PAYMENT_RECONCILE_MAX_HOURS', 72),

    // Gateways this server is set up for, in the order applicants see them. The super admin can switch
    // each one off and on from the panel (Fees & Gateways) without a deploy.
    'gateways' => array_values(array_filter(array_map('trim', explode(',', (string) env('PAYMENT_GATEWAYS', 'sbi_epay,billdesk'))))),

    'sbi_epay' => [
        // "sbi" for the real gateway, "fake" for local testing (never in production).
        'driver' => env('SBI_EPAY_DRIVER', 'fake'),

        'merchant_id' => env('SBI_EPAY_MERCHANT_ID', ''),
        'aggregator_id' => env('SBI_EPAY_AGGREGATOR_ID', 'SBIEPAY'),
        'key' => env('SBI_EPAY_KEY', ''),               // encryption key from SBI's merchant kit
        'cipher' => env('SBI_EPAY_CIPHER', 'aes-128-ecb'), // aes-128-ecb or aes-256-gcm, per SBI's kit
        'operating_mode' => env('SBI_EPAY_OPERATING_MODE', 'DOM'),
        'country' => 'IN',
        'currency' => 'INR',

        // Endpoints (test: https://test.sbiepay.sbi/...). Confirm against SBI's integration document.
        'transaction_url' => env('SBI_EPAY_TRANSACTION_URL', 'https://www.sbiepay.sbi/secure/AggregatorHostedListener'),
        'status_url' => env('SBI_EPAY_STATUS_URL', 'https://www.sbiepay.sbi/payagg/statusQuery/getStatusQuery'),
        'timeout' => 20,
    ],

    // BillDesk Payments API v1.2 (JWS HS256). Values from BillDesk's merchant onboarding kit.
    'billdesk' => [
        // "billdesk" for the real gateway, "fake" for local testing (never in production).
        'driver' => env('BILLDESK_DRIVER', 'fake'),

        'merchant_id' => env('BILLDESK_MERCHANT_ID', ''),
        'client_id' => env('BILLDESK_CLIENT_ID', ''),
        'secret' => env('BILLDESK_SECRET', ''),          // HMAC signing key issued by BillDesk
        'currency' => '356',                             // INR
        'item_code' => env('BILLDESK_ITEM_CODE', 'DIRECT'),

        // UAT: https://uat1.billdesk.com/u2 and https://uat1.billdesk.com/u2/web/v1_2/embeddedsdk
        'base_url' => env('BILLDESK_BASE_URL', 'https://api.billdesk.com'),
        'redirect_url' => env('BILLDESK_REDIRECT_URL', 'https://pay.billdesk.com/web/v1_2/embeddedsdk'),
        'create_path' => '/payments/ve1_2/orders/create',
        'status_path' => '/payments/ve1_2/transactions/get',
        'timeout' => 20,
    ],
];
