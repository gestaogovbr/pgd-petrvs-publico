<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Queue Connection Name
    |--------------------------------------------------------------------------
    |
    | Laravel's queue API supports an assortment of back-ends via a single
    | API, giving you convenient access to each back-end using the same
    | syntax for every one. Here you may define a default connection.
    |
    */

    'default' => 'redis',

    /*
    |--------------------------------------------------------------------------
    | Queue Connections
    |--------------------------------------------------------------------------
    |
    | Here you may configure the connection information for each server that
    | is used by your application. A default configuration has been added
    | for each back-end shipped with Laravel. You are free to add more.
    |
    | Drivers: "sync", "database", "beanstalkd", "sqs", "redis", "null"
    |
    */

    'connections' => [

        'sync' => [
            'driver' => 'sync',
        ],

        'database' => [
            'connection' => 'mysql',
            'driver' => 'database',
            'table' => 'jobs',
            'queue' => 'default',
            'retry_after' => 90,
            'after_commit' => false,
        ],

        'beanstalkd' => [
            'driver' => 'beanstalkd',
            'host' => 'localhost',
            'queue' => 'default',
            'retry_after' => 90,
            'block_for' => 0,
            'after_commit' => false,
        ],

        'sqs' => [
            'driver' => 'sqs',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'prefix' => env('SQS_PREFIX', 'https://sqs.us-east-1.amazonaws.com/your-account-id'),
            'queue' => env('SQS_QUEUE', 'default'),
            'suffix' => env('SQS_SUFFIX'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            'after_commit' => false,
        ],

        'redis' => [
            'driver' => 'redis',
            'connection' => 'default',
            'queue' => env('REDIS_QUEUE', 'default'),
            'retry_after' => 3600,
            'block_for' => null,
            'after_commit' => false,
            'timeout' => 3600,
        ],

        'rabbitmq' => [
            'driver' => 'rabbitmq',
            'worker' => env('RABBITMQ_WORKER', 'horizon'),
            'after_commit' => true,
            'hosts' => [
                [
                    'host' => env('RABBITMQ_HOST', '127.0.0.1'),
                    'port' => env('RABBITMQ_PORT', 5672),
                    'user' => env('RABBITMQ_USER', env('RABBITMQ_LOGIN', 'petrvs')),
                    'password' => env('RABBITMQ_PASSWORD', 'petrvs'),
                    'vhost' => env('RABBITMQ_VHOST', '/'),
                ],
            ],
            'options' => [
                'ssl_options' => [],
                'queue' => [
                    'durable' => true,   // fila duravel
                ],
                'exchange' => [
                    'durable' => true,
                ],
            ],
        ],

        'siape_queue' => [
            'driver' => 'redis',
            'connection' => 'default',
            'queue' => 'siape_queue',
            'retry_after' => 180000,
            'block_for' => null,
            'after_commit' => false,
            'timeout' => 172800
        ],

        'relatorio_exportacao' => [
            'driver' => 'redis',
            'connection' => 'default',
            'queue' => 'relatorio_exportacao',
            'retry_after' => 2100,
            'block_for' => null,
            'after_commit' => false,
            'timeout' => 1800,
        ],

        'pgd_queue' => [
            'driver' => 'rabbitmq',
            'connection' => 'rabbitmq',
            'queue' => 'pgd_queue',
            'block_for' => null,
            'after_commit' => false,
            'retry_after' => 180000,
            'timeout' => 172800
        ],

        'pgd_queue_retry' => [
            'driver' => 'rabbitmq',
            'connection' => 'rabbitmq',
            'queue' => 'pgd_queue_retry',
            'block_for' => null,
            'after_commit' => false,
            'retry_after' => 180000,
            'timeout' => 172800
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Failed Queue Jobs
    |--------------------------------------------------------------------------
    |
    | These options configure the behavior of failed queue job logging so you
    | can control which database and table are used to store the jobs that
    | have failed. You may change them to any database / table you wish.
    |
    */

    'failed' => [
        'driver' => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
        'database' => env('DB_CONNECTION', 'mysql'),
        'table' => 'failed_jobs',
    ],

    'batching' => [
        'database' => env('DB_CONNECTION', 'mysql'),
        'table' => 'job_batches',
    ],

];
