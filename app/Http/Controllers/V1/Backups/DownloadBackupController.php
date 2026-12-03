<?php

namespace App\Http\Controllers\V1\Backups;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backup\BackupRequest;
use App\Support\Backup\BackupNotFoundException;
use App\Support\Backup\DatabaseBackup;
use App\Support\JsonApiError;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadBackupController extends Controller
{
    public function __invoke(BackupRequest $request, string $filename, DatabaseBackup $backups): StreamedResponse|JsonResponse
    {
        try {
            return $backups->download($filename);
        } catch (BackupNotFoundException $exception) {
            return JsonApiError::response('404', 'Not Found', $exception->getMessage(), null, null, 404);
        }
    }
}
