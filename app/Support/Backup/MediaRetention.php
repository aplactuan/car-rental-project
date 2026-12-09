<?php

namespace App\Support\Backup;

use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaRetention
{
    public function __construct(private StoredFileCopier $copier) {}

    public function restoreMissing(): int
    {
        $restored = 0;

        Media::query()->orderBy('id')->each(function (Media $media) use (&$restored): void {
            $prefix = trim((string) config('backup.retention_prefix'), '/').'/'.$media->getKey();
            $retainedFiles = Storage::disk((string) config('backup.retention_disk'))->allFiles($prefix);

            if ($retainedFiles === []) {
                return;
            }

            $liveDisk = Storage::disk($media->disk);
            $missing = false;

            foreach ($retainedFiles as $retainedFile) {
                $relative = ltrim(substr($retainedFile, strlen($prefix)), '/');
                $target = $media->getKey().'/'.$relative;

                if (! $liveDisk->exists($target)) {
                    $missing = true;
                    break;
                }
            }

            if (! $missing) {
                return;
            }

            $this->copier->copyTree(
                (string) config('backup.retention_disk'),
                $prefix,
                $media->disk,
                (string) $media->getKey(),
            );
            $restored++;
        });

        return $restored;
    }

    public function prune(): void
    {
        $disk = Storage::disk((string) config('backup.retention_disk'));
        $prefix = trim((string) config('backup.retention_prefix'), '/');
        $cutoff = now()->subDays((int) config('backup.retention_days'))->getTimestamp();

        foreach ($disk->allFiles($prefix) as $path) {
            if ($disk->lastModified($path) < $cutoff) {
                $disk->delete($path);
            }
        }
    }
}
