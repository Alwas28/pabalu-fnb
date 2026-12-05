<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
     * SSO Akun Pabalu (Laravel Passport di pabalu.id). Kosongkan client_id untuk menyembunyikan tombolnya.
     * user_path: endpoint (auth:api) yang mengembalikan id, name, email, email_verified_at.
     * logout_url (opsional): logout terpusat, dipanggil dengan ?redirect=<url aplikasi ini>.
     */
    'pabalu_sso' => [
        'url' => env('PABALU_SSO_URL', 'https://pabalu.id'),
        'client_id' => env('PABALU_SSO_CLIENT_ID'),
        'client_secret' => env('PABALU_SSO_CLIENT_SECRET'),
        'redirect' => env('PABALU_SSO_REDIRECT_URI', '/auth/sso/callback'),
        'user_path' => env('PABALU_SSO_USER_PATH', '/api/user'),
        'logout_url' => env('PABALU_SSO_LOGOUT_URL'),
        // true: semua akun (termasuk karyawan) wajib masuk lewat Akun Pabalu; login password hanya untuk super admin.
        'enforce' => (bool) env('PABALU_SSO_ENFORCE', true),
        // Kunci bersama untuk panggilan server pabalu.id → aplikasi ini (cek kuota outlet). Sama dengan PABALU_FNB_SYNC_SECRET di pabalu.id.
        'sync_secret' => env('PABALU_SSO_SYNC_SECRET'),
        // true: sesi di sini mengikuti akun yang masuk di pabalu.id (cookie pabalu_sso di domain bersama,
        // PABALU_SSO_COOKIE_DOMAIN di pabalu.id). Hanya bisa bila aplikasi ini subdomain pabalu.id.
        'session_check' => (bool) env('PABALU_SSO_SESSION_CHECK', false),
    ],

    /* Daftar & masuk dengan Google (Laravel Socialite). Kosongkan client_id untuk menyembunyikan tombol Google. */
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    /*
     * Pengiriman event ke Analytics Platform / Central Dashboard (outbox).
     * Kosongkan endpoint untuk mematikan: event tidak dicatat & tidak dikirim.
     */
    'analytics' => [
        'endpoint' => env('ANALYTICS_ENDPOINT'),
        'token' => env('ANALYTICS_TOKEN'),
        'signing_secret' => env('ANALYTICS_SIGNING_SECRET'),
        'batch_size' => (int) env('ANALYTICS_BATCH_SIZE', 100),
        'timeout' => (int) env('ANALYTICS_TIMEOUT', 15),
    ],

];
