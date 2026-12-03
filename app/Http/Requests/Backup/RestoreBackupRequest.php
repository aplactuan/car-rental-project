<?php

namespace App\Http\Requests\Backup;

class RestoreBackupRequest extends BackupRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'confirm' => ['required', 'in:RESTORE'],
        ];
    }
}
