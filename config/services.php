<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Tarik soal dari aplikasi CBT lain (menu Bank Soal > Tarik dari CBT Lain).
    'tarik_soal' => [
        // Izinkan alamat sumber di jaringan lokal/IP privat (mis. 192.168.x.x).
        // Bawaannya mati supaya fitur ini tidak bisa dipakai menjangkau
        // layanan internal peladen.
        'izinkan_lokal' => (bool) env('TARIK_SOAL_IZINKAN_LOKAL', false),
        // Jeda antar-permintaan ke sumber (milidetik), agar tidak membebani.
        'jeda_ms' => (int) env('TARIK_SOAL_JEDA_MS', 300),
    ],

];
