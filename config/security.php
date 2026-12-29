<?php

return [
    // Requests that look like an attack are refused (403) and saved in security_events.
    'detect_attacks' => env('SECURITY_DETECT_ATTACKS', true),

    // An IP with this many attack attempts in the window is blocked from the whole site.
    'auto_block' => [
        'max_events' => (int) env('SECURITY_BLOCK_AFTER', 5),
        'window_minutes' => (int) env('SECURITY_BLOCK_WINDOW', 60),
        'block_minutes' => (int) env('SECURITY_BLOCK_MINUTES', 1440),
    ],

    // Requests for .env, .git, wp-admin, phpMyAdmin and similar, and known attack tools, block the IP at the
    // first attempt instead of waiting for max_events.
    'instant_block' => env('SECURITY_INSTANT_BLOCK', true),

    // An IP that gets this many "page not found" answers in the window is treated as a scanner and blocked.
    'not_found' => [
        'max' => (int) env('SECURITY_404_LIMIT', 30),
        'window_minutes' => (int) env('SECURITY_404_WINDOW', 5),
    ],

    // IPs or CIDR ranges never blocked automatically (attempts are still refused, saved and emailed), e.g. the
    // college's own outgoing address, so one infected machine on campus cannot lock everyone out. Comma separated.
    'trusted_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('SECURITY_TRUSTED_IPS', ''))))),

    // Refuse new passwords that appear in public data breaches (Have I Been Pwned, k-anonymity: only a hash prefix is sent).
    'check_breached_passwords' => env('SECURITY_CHECK_BREACHED', true),

    // One account (by email) is locked for login from every network after this many wrong passwords in the
    // window, so an attacker spreading guesses over many IPs is stopped too. Password reset still works.
    'account_lockout' => [
        'max_attempts' => (int) env('ACCOUNT_LOCK_AFTER', 10),
        'window_minutes' => (int) env('ACCOUNT_LOCK_MINUTES', 15),
    ],

    // Security alert emails. Comma separated; when empty, every active super admin gets them.
    'alert_emails' => array_filter(array_map('trim', explode(',', (string) env('SECURITY_ALERT_EMAILS', '')))),

    // The same kind of alert (for the same IP or payment) is emailed at most once in this many minutes.
    'alert_throttle_minutes' => (int) env('SECURITY_ALERT_THROTTLE', 30),

    // Form fields never inspected or stored (secrets).
    'skip_fields' => ['password', 'password_confirmation', 'current_password', 'new_password', 'otp', 'code', 'captcha', '_token', 'encData', 'encdata', 'merchIdVal'],

    // Paths that receive encrypted gateway payloads.
    'skip_paths' => ['payment/sbi/response', 'payment/sbi/push', 'payment/fake'],
];
