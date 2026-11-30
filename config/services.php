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

    'yelo' => [
        'gbfs_url' => env('YELO_GBFS_URL', 'https://opendata.agglo-larochelle.fr/sites/default/files/dataset/2dc/df9ac-ca89-4e3f-af7e-5d75f255ee5e/gbfs.json'),
        'agglo_api_url' => env('YELO_AGGLO_API_URL', 'https://api.agglo-larochelle.fr/production/yelo-api'),
        'agglo_api_key' => env('YELO_AGGLO_API_KEY'),
    ],

    'bus' => [
        'gtfs_zip_url' => env('BUS_GTFS_ZIP_URL', 'https://www.data.gouv.fr/api/1/datasets/r/030b9c31-4237-4355-a4d5-842861d225be'),
    ],

    'ors' => [
        'api_url' => env('ORS_API_URL') ?: 'https://api.heigit.org/openrouteservice',
        'api_key' => env('ORS_API_KEY'),
    ],

];
