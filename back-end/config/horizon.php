<?php

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Horizon Domain
    |--------------------------------------------------------------------------
    |
    | This is the subdomain where Horizon will be accessible from. If this
    | setting is null, Horizon will reside under the same domain as the
    | application. Otherwise, this value will serve as the subdomain.
    |
    */

    'domain' => env('HORIZON_DOMAIN'),

    /*
    |--------------------------------------------------------------------------
    | Horizon Path
    |--------------------------------------------------------------------------
    |
    | This is the URI path where Horizon will be accessible from. Feel free
    | to change this path to anything you like. Note that the URI will not
    | affect the paths of its internal API that aren't exposed to users.
    |
    */

    'path' => env('HORIZON_PATH', 'horizon'),

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Connection
    |--------------------------------------------------------------------------
    |
    | This is the name of the Redis connection where Horizon will store the
    | meta information required for it to function. It includes the list
    | of supervisors, failed jobs, job metrics, and other information.
    |
    */

    'use' => 'default',

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Prefix
    |--------------------------------------------------------------------------
    |
    | This prefix will be used when storing all Horizon data in Redis. You
    | may modify the prefix when you are running multiple installations
    | of Horizon on the same server so that they don't have problems.
    |
    */

    'prefix' => env(
        'HORIZON_PREFIX',
        Str::slug(env('APP_NAME', 'laravel'), '_').'_horizon:'
    ),

    /*
    |--------------------------------------------------------------------------
    | Horizon Route Middleware
    |--------------------------------------------------------------------------
    |
    | These middleware will get attached onto each Horizon route, giving you
    | the chance to add your own middleware to this list or change any of
    | the existing middleware. Or, you can simply stick with this list.
    |
    */

    'middleware' => ['web', 'panel'],

    'basic_auth' => [
        'username' => env('HORIZON_BASIC_AUTH_USERNAME'),
        'password' => env('HORIZON_BASIC_AUTH_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Wait Time Thresholds
    |--------------------------------------------------------------------------
    |
    | This option allows you to configure when the LongWaitDetected event
    | will be fired. Every connection / queue combination may have its
    | own, unique threshold (in seconds) before this event is fired.
    |
    */

    'waits' => [
        'redis:default' => 60,
        'relatorio_exportacao:relatorio_exportacao' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Job Trimming Times
    |--------------------------------------------------------------------------
    |
    | Here you can configure for how long (in minutes) you desire Horizon to
    | persist the recent and failed jobs. Typically, recent jobs are kept
    | for one hour while all failed jobs are stored for an entire week.
    |
    */

    'trim' => [
        'recent' => 60,
        'pending' => 10080,
        'completed' => 10080,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    /*
    |--------------------------------------------------------------------------
    | Silenced Jobs
    |--------------------------------------------------------------------------
    |
    | Silencing a job will instruct Horizon to not place the job in the list
    | of completed jobs within the Horizon dashboard. This setting may be
    | used to fully remove any noisy jobs from the completed jobs list.
    |
    */

    'silenced' => [
        // App\Jobs\ExampleJob::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Metrics
    |--------------------------------------------------------------------------
    |
    | Here you can configure how many snapshots should be kept to display in
    | the metrics graph. This will get used in combination with Horizon's
    | `horizon:snapshot` schedule to define how long to retain metrics.
    |
    */

    'metrics' => [
        'trim_snapshots' => [
            'job' => 24,
            'queue' => 24,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fast Termination
    |--------------------------------------------------------------------------
    |
    | When this option is enabled, Horizon's "terminate" command will not
    | wait on all of the workers to terminate unless the --wait option
    | is provided. Fast termination can shorten deployment delay by
    | allowing a new instance of Horizon to start while the last
    | instance will continue to terminate each of its workers.
    |
    */

    'fast_termination' => false,

    /*
    |--------------------------------------------------------------------------
    | Memory Limit (MB)
    |--------------------------------------------------------------------------
    |
    | This value describes the maximum amount of memory the Horizon master
    | supervisor may consume before it is terminated and restarted. For
    | configuring these limits on your workers, see the next section.
    |
    */

    'memory_limit' => 1024,

    /*
    |--------------------------------------------------------------------------
    | Queue Worker Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may define the queue worker settings used by your application
    | in all environments. These supervisors and settings handle all your
    | queued jobs and will be provisioned by Horizon during deployment.
    |
    */

    'default' => [
    ],

    'environments' => [
        'production' => [
            'supervisor' => [
                'connection' => 'redis',
                'queue' => ['default'],
                'balance' => 'auto',
                'maxProcesses' => 3,
                'minProcesses' => 3,
                'tries' => 3,
                'timeout' => 3600
            ],
            'supervisor-siape' => [
                'connection' => 'redis',
                'queue' => ['siape_queue'],
                'balance' => 'simple',
                'processes' => 1,
                'tries' => 1,
                'timeout' => 60 * 60 * 24 * 2
            ],
            'supervisor-sipec' => [
                'connection' => 'redis',
                'queue' => ['sipec_queue'],
                'balance' => 'simple',
                'processes' => 1,
                'tries' => 1,
                'timeout' => 60 * 60 * 24 * 2
            ],
            'supervisor-relatorio-exportacao' => [
                'connection' => 'relatorio_exportacao',
                'queue' => ['relatorio_exportacao'],
                'balance' => 'simple',
                'processes' => 1,
                'tries' => 1,
                'timeout' => 1800,
                'memory' => 1024,
            ],
            'supervisor-pgd' => [
                'connection' => 'rabbitmq',
                'queue' => ['pgd_queue'],
                'balance' => 'simple',
                'processes' => env('PGD_PROCESSES', 4),
                'tries' => 0,
                'backoff' => 0,
                'timeout' => 60 * 60 * 24,
                'memory' => env('PGD_MEMORY', 1024 * 4),
            ],
            'supervisor-pgd-retry' => [
                'connection' => 'rabbitmq',
                'queue' => ['pgd_queue_retry'],
                'balance' => 'simple',
                'processes' => env('PGD_RETRY_PROCESSES', 1),
                'tries' => 0,
                'backoff' => 0,
                'timeout' => 60 * 60 * 24,
                'memory' => env('PGD_MEMORY', 1024 * 4),
            ],
        ],

        'local' => [
            'supervisor' => [
                'connection' => 'redis',
                'queue' => ['default'],
                'balance' => 'auto',
                'maxProcesses' => 3,
                'minProcesses' => 3,
                'tries' => 3,
                'timeout' => 3600
            ],
            'supervisor-siape' => [
                'connection' => 'redis',
                'queue' => ['siape_queue'],
                'balance' => 'simple',
                'processes' => 1,
                'tries' => 1,
                'timeout' => 60 * 60 * 24 * 2
            ],
            'supervisor-sipec' => [
                'connection' => 'redis',
                'queue' => ['sipec_queue'],
                'balance' => 'simple',
                'processes' => 1,
                'tries' => 1,
                'timeout' => 60 * 60 * 24 * 2
            ],
            'supervisor-relatorio-exportacao' => [
                'connection' => 'relatorio_exportacao',
                'queue' => ['relatorio_exportacao'],
                'balance' => 'simple',
                'processes' => 1,
                'tries' => 1,
                'timeout' => 1800,
                'memory' => 1024,
            ],
            'supervisor-pgd' => [
                'connection' => 'rabbitmq',
                'queue' => ['pgd_queue'],
                'balance' => 'simple',
                'processes' => env('PGD_PROCESSES', 10),
                'tries' => 0,
                'backoff' => 0,
                'timeout' => 60 * 60 * 24,
                'memory' => env('PGD_MEMORY', 1024 * 1),
                'maxJobs' => 1000
            ],
            'supervisor-pgd-retry' => [
                'connection' => 'rabbitmq',
                'queue' => ['pgd_queue_retry'],
                'balance' => 'simple',
                'processes' => env('PGD_RETRY_PROCESSES', 1),
                'tries' => 0,
                'backoff' => 0,
                'timeout' => 60 * 60 * 24,
                'memory' => env('PGD_MEMORY', 1024 * 1),
                'maxJobs' => 1000
            ],
        ],
    ],
];
