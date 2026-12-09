<?php

return [

    /*
    | Days to keep database dumps and replaced or deleted media objects.
    */
    'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),

    /*
    | Connection used for mysqldump and mysql import. Null uses the default
    | database connection, which must use the mysql driver.
    */
    'connection' => env('BACKUP_DB_CONNECTION'),

    'disk' => 'backups',

    'retention_disk' => 's3',

    'retention_prefix' => 'media-retention',

];
