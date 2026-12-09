<?php

namespace App\Support\Backup;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DatabaseBackup
{
    public const FILENAME_PATTERN = '/^car-rental-\d{4}-\d{2}-\d{2}-\d{6}\.sql\.gz$/';

    public function __construct(private MediaRetention $retention) {}

    /**
     * Store a database dump only. Manual backups use this path.
     *
     * @return array{filename: string, size: int, created_at: string}
     */
    public function create(): array
    {
        return $this->exclusive(fn (): array => $this->writeDump());
    }

    /**
     * Store a database dump, then prune old dumps and retained media.
     * The daily schedule uses this path.
     *
     * @return array{filename: string, size: int, created_at: string}
     */
    public function run(): array
    {
        return $this->exclusive(function (): array {
            $created = $this->writeDump();
            $this->deleteExpired();
            $this->retention->prune();

            return $created;
        });
    }

    public function prune(): void
    {
        $this->exclusive(function (): void {
            $this->deleteExpired();
            $this->retention->prune();
        });
    }

    /**
     * @return Collection<int, array{filename: string, size: int, created_at: string}>
     */
    public function list(): Collection
    {
        $disk = Storage::disk($this->disk());

        return collect($disk->files())
            ->map(fn (string $path): string => basename($path))
            ->filter(fn (string $filename): bool => $this->isValidFilename($filename))
            ->map(fn (string $filename): array => $this->describe($filename))
            ->sortByDesc('created_at')
            ->values();
    }

    public function download(string $filename): StreamedResponse
    {
        $this->assertFilename($filename);

        $disk = Storage::disk($this->disk());

        if (! $disk->exists($filename)) {
            throw new BackupNotFoundException('That backup could not be found.');
        }

        return $disk->download($filename, $filename, [
            'Content-Type' => 'application/gzip',
        ]);
    }

    public function restore(string $filename): int
    {
        return $this->exclusive(function () use ($filename): int {
            $this->assertMysql();
            $this->assertFilename($filename);

            $disk = Storage::disk($this->disk());

            if (! $disk->exists($filename)) {
                throw new BackupNotFoundException('That backup could not be found.');
            }

            $sql = gzdecode($disk->get($filename));

            if ($sql === false) {
                throw new BackupFailedException('The backup archive could not be read.');
            }

            $defaultsFile = $this->writeDefaultsFile();

            try {
                $result = Process::timeout(600)
                    ->input($sql)
                    ->run($this->mysqlCommand($defaultsFile));

                if (! $result->successful()) {
                    throw new BackupFailedException($this->processError($result->errorOutput(), 'mysql import failed.'));
                }
            } finally {
                @unlink($defaultsFile);
            }

            return $this->retention->restoreMissing();
        });
    }

    public function isValidFilename(string $filename): bool
    {
        return preg_match(self::FILENAME_PATTERN, $filename) === 1;
    }

    /**
     * @return array{filename: string, size: int, created_at: string}
     */
    private function writeDump(): array
    {
        $this->assertMysql();
        $this->assertBackupBucket();

        $filename = 'car-rental-'.now()->format('Y-m-d-His').'.sql.gz';
        $disk = Storage::disk($this->disk());

        if ($disk->exists($filename)) {
            throw new BackupFailedException('A backup for this second already exists. Try again.');
        }

        $defaultsFile = $this->writeDefaultsFile();

        try {
            $result = Process::timeout(600)->run($this->dumpCommand($defaultsFile));

            if (! $result->successful()) {
                throw new BackupFailedException($this->processError($result->errorOutput(), 'mysqldump failed.'));
            }

            $sql = $result->output();

            if ($sql === '') {
                throw new BackupFailedException('mysqldump returned an empty database dump.');
            }

            $gzipped = gzencode($sql, 9);

            if ($gzipped === false) {
                throw new BackupFailedException('The database dump could not be compressed.');
            }

            $disk->put($filename, $gzipped);
        } finally {
            @unlink($defaultsFile);
        }

        return $this->describe($filename);
    }

    private function deleteExpired(): void
    {
        $disk = Storage::disk($this->disk());
        $cutoff = now()->subDays((int) config('backup.retention_days'))->getTimestamp();

        foreach ($disk->files() as $path) {
            $filename = basename($path);

            if (! $this->isValidFilename($filename)) {
                continue;
            }

            if ($disk->lastModified($path) < $cutoff) {
                $disk->delete($path);
            }
        }
    }

    /**
     * @return array{filename: string, size: int, created_at: string}
     */
    private function describe(string $filename): array
    {
        $disk = Storage::disk($this->disk());

        return [
            'filename' => $filename,
            'size' => $disk->size($filename),
            'created_at' => Carbon::createFromTimestamp($disk->lastModified($filename))->toIso8601String(),
        ];
    }

    private function assertFilename(string $filename): void
    {
        if (! $this->isValidFilename($filename)) {
            throw new BackupNotFoundException('That backup could not be found.');
        }
    }

    private function assertBackupBucket(): void
    {
        if (blank(config('filesystems.disks.backups.bucket'))) {
            throw new BackupFailedException('Set AWS_BACKUP_BUCKET before creating a database backup.');
        }
    }

    private function assertMysql(): void
    {
        if (($this->connection()['driver'] ?? null) !== 'mysql') {
            throw new BackupFailedException('Database backups require a mysql connection.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function connection(): array
    {
        $name = config('backup.connection') ?: config('database.default');
        $connection = config('database.connections.'.$name);

        if (! is_array($connection)) {
            throw new BackupFailedException('Database backups require a mysql connection.');
        }

        return $connection;
    }

    private function disk(): string
    {
        return (string) config('backup.disk');
    }

    private function writeDefaultsFile(): string
    {
        $connection = $this->connection();
        $path = tempnam(sys_get_temp_dir(), 'mysql-defaults-');

        if ($path === false) {
            throw new BackupFailedException('Could not create a MySQL defaults file.');
        }

        $password = str_replace(['"', "\r", "\n"], ['\\"', '', ''], (string) ($connection['password'] ?? ''));
        $contents = implode("\n", [
            '[client]',
            'host='.$connection['host'],
            'port='.$connection['port'],
            'user='.$connection['username'],
            'password="'.$password.'"',
            '',
        ]);

        if (file_put_contents($path, $contents) === false) {
            throw new BackupFailedException('Could not write a MySQL defaults file.');
        }

        @chmod($path, 0600);

        return $path;
    }

    private function dumpCommand(string $defaultsFile): string
    {
        return sprintf(
            'mysqldump --defaults-extra-file=%s --single-transaction --routines --triggers --no-tablespaces %s',
            escapeshellarg($defaultsFile),
            escapeshellarg((string) $this->connection()['database']),
        );
    }

    private function mysqlCommand(string $defaultsFile): string
    {
        return sprintf(
            'mysql --defaults-extra-file=%s %s',
            escapeshellarg($defaultsFile),
            escapeshellarg((string) $this->connection()['database']),
        );
    }

    private function processError(string $errorOutput, string $fallback): string
    {
        $message = trim($errorOutput);

        return $message !== '' ? $message : $fallback;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function exclusive(callable $callback): mixed
    {
        $lock = Cache::lock('database-backup', 600);

        if (! $lock->get()) {
            throw new BackupInProgressException('A database backup or restore is already running.');
        }

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }
}
