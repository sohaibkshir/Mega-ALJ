<?php

return [
    'path' => env('BACKUP_PATH', storage_path('app/backups')),
    'encryption_key' => env('BACKUP_ENCRYPTION_KEY'),
    'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),
];
