<?php

namespace App\Support\Backup;

use Illuminate\Support\Facades\Storage;

class StoredFileCopier
{
    public function copyTree(string $fromDisk, string $fromDirectory, string $toDisk, string $toDirectory): void
    {
        $fromDirectory = trim($fromDirectory, '/');
        $toDirectory = trim($toDirectory, '/');

        if ($fromDirectory === '' || $toDirectory === '') {
            throw new BackupFailedException('Cannot copy a storage tree without a directory.');
        }

        $source = Storage::disk($fromDisk);

        foreach ($source->allFiles($fromDirectory) as $path) {
            $relative = ltrim(substr($path, strlen($fromDirectory)), '/');
            $stored = Storage::disk($toDisk)->put($toDirectory.'/'.$relative, $source->get($path));

            if ($stored === false) {
                throw new BackupFailedException("Could not copy {$path} to {$toDisk}.");
            }
        }
    }
}
