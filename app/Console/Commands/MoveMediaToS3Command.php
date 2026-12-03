<?php

namespace App\Console\Commands;

use App\Support\Backup\BackupFailedException;
use App\Support\Backup\StoredFileCopier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class MoveMediaToS3Command extends Command
{
    protected $signature = 'media:move-to-s3';

    protected $description = 'Copy media that is still on the local public disk to S3';

    public function handle(StoredFileCopier $copier): int
    {
        $moved = 0;

        try {
            Media::query()->orderBy('id')->each(function (Media $media) use ($copier, &$moved): void {
                $changed = false;
                $sourceDisk = $media->disk;

                if ($media->disk !== 's3') {
                    if (Storage::disk($media->disk)->allFiles((string) $media->getKey()) === []) {
                        $this->components->warn("Skipped media {$media->getKey()} because {$media->disk} has no files.");

                        return;
                    }

                    $copier->copyTree($media->disk, (string) $media->getKey(), 's3', (string) $media->getKey());
                    $media->disk = 's3';
                    $changed = true;
                }

                if ($media->conversions_disk && $media->conversions_disk !== 's3' && $media->conversions_disk !== $sourceDisk) {
                    $copier->copyTree(
                        $media->conversions_disk,
                        (string) $media->getKey(),
                        's3',
                        (string) $media->getKey(),
                    );
                    $media->conversions_disk = 's3';
                    $changed = true;
                } elseif ($changed && $media->conversions_disk === $sourceDisk) {
                    $media->conversions_disk = 's3';
                }

                if (! $changed) {
                    return;
                }

                $media->save();
                $moved++;
            });
        } catch (BackupFailedException|Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Moved {$moved} media records to S3. Local copies were left in place.");

        return self::SUCCESS;
    }
}
