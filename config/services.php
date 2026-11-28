<?php

$qrLogoPath = (string) env('QR_LOGO_PATH', 'images/branding/university-logo.png');

// The old default path is kept working for local .env files that still use it.
if ($qrLogoPath === 'branding/university-logo.png') {
    $qrLogoPath = 'images/branding/university-logo.png';
}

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

    'qr' => [
        'logo_path' => $qrLogoPath,
    ],

    'media' => [
        'disk' => env('MEDIA_DISK', 'public'),
        'image_max_kb' => 102400,
        'video_max_kb' => 614400,
        'video_mode' => env('MEDIA_VIDEO_MODE', 'original'),
        'processing_timeout_minutes' => env('MEDIA_PROCESSING_TIMEOUT_MINUTES', 30),
        'ffmpeg_path' => env('FFMPEG_PATH', 'ffmpeg'),
    ],

    'backup' => [
        'disk' => env('BACKUP_DISK', 'backups'),
    ],

];
