<?php

namespace App\Http\Controllers\V1\Backups;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backup\RestoreBackupRequest;
use App\Support\Backup\BackupFailedException;
use App\Support\Backup\BackupInProgressException;
use App\Support\Backup\BackupNotFoundException;
use App\Support\Backup\DatabaseBackup;
use App\Support\JsonApiError;
use Illuminate\Http\JsonResponse;

class RestoreBackupController extends Controller
{
    public function __invoke(RestoreBackupRequest $request, string $filename, DatabaseBackup $backups): JsonResponse
    {
        try {
            $restoredFiles = $backups->restore($filename);
        } catch (BackupNotFoundException $exception) {
            return JsonApiError::response('404', 'Not Found', $exception->getMessage(), null, null, 404);
        } catch (BackupInProgressException $exception) {
            return JsonApiError::response('409', 'Backup In Progress', $exception->getMessage(), null, null, 409);
        } catch (BackupFailedException $exception) {
            return JsonApiError::response('500', 'Restore Failed', $exception->getMessage(), null, null, 500);
        }

        return response()->json([
            'data' => [
                'filename' => $filename,
                'restored_files' => $restoredFiles,
            ],
        ]);
    }
}
