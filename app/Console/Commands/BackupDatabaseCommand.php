<?php

namespace App\Console\Commands;

use App\Support\Backup\BackupFailedException;
use App\Support\Backup\BackupInProgressException;
use App\Support\Backup\DatabaseBackup;
use Illuminate\Console\Command;
use Throwable;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'backup:database';

    protected $description = 'Write a gzipped MySQL backup to S3 and prune old backups and retained media';

    public function handle(DatabaseBackup $backups): int
    {
        try {
            $created = $backups->run();
        } catch (BackupFailedException|BackupInProgressException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Created '.$created['filename'].'.');

        return self::SUCCESS;
    }
}
