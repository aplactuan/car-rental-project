<?php

namespace App\Support\Media;

use App\Support\Backup\StoredFileCopier;
use Spatie\MediaLibrary\MediaCollections\Filesystem;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\FileRemover\DefaultFileRemover;

class RetainingFileRemover extends DefaultFileRemover
{
    public function removeAllFiles(Media $media): void
    {
        $this->retain($media);

        parent::removeAllFiles($media);
    }

    private function retain(Media $media): void
    {
        $directory = trim(app(Filesystem::class)->getMediaDirectory($media), '/');

        if ($directory === '') {
            return;
        }

        app(StoredFileCopier::class)->copyTree(
            $media->disk,
            $directory,
            (string) config('backup.retention_disk'),
            config('backup.retention_prefix').'/'.$media->getKey(),
        );
    }
}
