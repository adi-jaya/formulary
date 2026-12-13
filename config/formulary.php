<?php

declare(strict_types=1);

return [
    'backup_path' => env('FORMULARY_BACKUP_PATH', storage_path('app/backups')),
    'backup_retention_days' => (int) env('FORMULARY_BACKUP_RETENTION_DAYS', 30),
    'admin_passcode' => env('FORMULARY_ADMIN_PASSCODE', ''),
    'sik2_connection' => env('FORMULARY_SIK2_CONNECTION', 'sik2'),
    'excluded_medicine_type_codes' => ['JB03', 'JB04', 'J020', 'J019', 'J018', 'JB05'],
];
