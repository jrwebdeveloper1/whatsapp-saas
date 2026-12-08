<?php

use Illuminate\Support\Str;

return [

    'domain' => env('HORIZON_DOMAIN'),

    'path' => env('HORIZON_PATH', 'horizon'),

    'use' => 'default',

    'prefix' => env(
        'HORIZON_PREFIX',
        Str::slug(env('APP_NAME', 'laravel'), '_').'_horizon:'
    ),

    'middleware' => ['web', 'auth', 'super_admin'],

    'waits' => [
        'redis:webhooks-realtime' => 15,
        'redis:media-sync' => 60,
        'redis:campaigns' => 60,
        'redis:billing' => 30,
        'redis:webhooks-history-sync' => 180,
    ],

    'trim' => [
        'recent' => 60,
        'pending' => 60,
        'completed' => 60,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    'silenced' => [],

    'metrics' => [
        'trim_snapshots' => [
            'job' => 24,
            'queue' => 24,
        ],
    ],

    'fast_termination' => false,

    'memory_limit' => 128,

    'defaults' => [
        'supervisor-realtime' => [
            'connection' => 'redis',
            'queue' => ['webhooks-realtime', 'billing', 'media-sync', 'campaigns', 'webhooks-history-sync'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 10,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 128,
            'tries' => 3,
            'timeout' => 60,
            'nice' => 0,
        ],
    ],

    'environments' => [
        'production' => [
            'supervisor-webhooks-realtime' => [
                'connection' => 'redis',
                'queue' => ['webhooks-realtime'],
                'balance' => 'auto',
                'minProcesses' => 2,
                'maxProcesses' => 16,
                'tries' => 3,
                'timeout' => 30,
                'nice' => 0,
            ],
            'supervisor-media-sync' => [
                'connection' => 'redis',
                'queue' => ['media-sync'],
                'balance' => 'auto',
                'minProcesses' => 1,
                'maxProcesses' => 8,
                'tries' => 3,
                'timeout' => 120,
                'nice' => 5,
            ],
            'supervisor-campaigns-billing' => [
                'connection' => 'redis',
                'queue' => ['billing', 'campaigns'],
                'balance' => 'simple',
                'minProcesses' => 1,
                'maxProcesses' => 8,
                'tries' => 3,
                'timeout' => 90,
                'nice' => 5,
            ],
            'supervisor-history-sync' => [
                'connection' => 'redis',
                'queue' => ['webhooks-history-sync'],
                'balance' => 'auto',
                'minProcesses' => 1,
                'maxProcesses' => 4,
                'tries' => 3,
                'timeout' => 300,
                'nice' => 15,
            ],
        ],

        'local' => [
            'supervisor-local' => [
                'connection' => 'redis',
                'queue' => ['webhooks-realtime', 'billing', 'media-sync', 'campaigns', 'webhooks-history-sync', 'default'],
                'balance' => 'simple',
                'maxProcesses' => 5,
                'tries' => 3,
                'timeout' => 120,
            ],
        ],
    ],
];
