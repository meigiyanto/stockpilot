<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Database backup directory
    |--------------------------------------------------------------------------
    |
    | Directory used by `stockpilot:backup` when no --path option is given.
    | Keep it outside the web root and copy backups off-server; the command
    | only writes a local file and never uploads anywhere.
    |
    */

    'backup_path' => env('STOCKPILOT_BACKUP_PATH', storage_path('app/backups')),

];
