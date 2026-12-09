<?php

namespace App\Http\Controllers\V1\Backups;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backup\BackupRequest;
use App\Support\Backup\BackupFailedException;
use App\Support\Backup\BackupInProgressException;
use App\Support\Backup\DatabaseBackup;
use App\Support\JsonApiError;
use Illuminate\Http\JsonResponse;

class CreateBackupController extends Controller
{
    public function __invoke(BackupRequest $request, DatabaseBackup $backups): JsonResponse
    {
        try {
            return response()->json([
                'data' => $backups->create(),
            ], 201);
        } catch (BackupInProgressException $exception) {
            return JsonApiError::response('409', 'Backup In Progress', $exception->getMessage(), null, null, 409);
        } catch (BackupFailedException $exception) {
            return JsonApiError::response('500', 'Backup Failed', $exception->getMessage(), null, null, 500);
        }
    }
}
