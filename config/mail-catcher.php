<?php

return [
    // Package is active only in these environments AND when MAIL_MAILER=catcher.
    // Intentionally not read from env: production safety, change only by publishing the config
    'environments' => ['local', 'localhost', 'staging', 'stage'],

    'routePrefix' => trim((string) env('MAIL_CATCHER_ROUTE_PREFIX', 'mail-catcher'), '/') ?: 'mail-catcher',
    // Comma-separated; 'web' is always applied by the package
    'middleware' => array_filter(array_map('trim', explode(',', env('MAIL_CATCHER_MIDDLEWARE', 'auth')))),

    // Disk + directory for raw .eml files and attachments
    'disk' => env('MAIL_CATCHER_DISK', 'local'),
    'directory' => env('MAIL_CATCHER_DIRECTORY', 'mail-catcher'),

    'retentionDays' => (int) env('MAIL_CATCHER_RETENTION_DAYS', 14),
    'pollingIntervalSeconds' => (int) env('MAIL_CATCHER_POLLING_INTERVAL', 5),
    'perPage' => (int) env('MAIL_CATCHER_PER_PAGE', 50),
];
