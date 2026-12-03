<?php

namespace App\Http\Controllers\V1\Backups;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backup\BackupRequest;
use App\Support\Backup\DatabaseBackup;
use App\Support\JsonApiError;
use Illuminate\Http\JsonResponse;
use Throwable;

class ListBackupsController extends Controller
{
    public function __invoke(BackupRequest $request, DatabaseBackup $backups): JsonResponse
    {
        try {
            return response()->json([
                'data' => $backups->list()->all(),
            ]);
        } catch (Throwable $exception) {
            return JsonApiError::response('500', 'Backup Error', $exception->getMessage(), null, null, 500);
        }
    }
}
