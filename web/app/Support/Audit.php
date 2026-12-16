<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * System audit trail, stored in AUDIT_LOG in the User database.
 * A failed audit write is logged but never stops the action itself.
 */
class Audit
{
    public static function log(string $action, string $module, ?string $recordId = null, ?string $details = null, ?string $userId = null): void
    {
        try {
            $db = DB::connection('users');
            $db->table('AUDIT_LOG')->insert([
                'audit_id' => 'AUD'.strtoupper(
    substr(str_replace('-', '', (string) \Illuminate\Support\Str::uuid()), 0, 17)
),
                'user_id' => $userId ?? auth()->id(),
                'action' => $action,
                'module' => $module,
                'record_id' => $recordId,
                'details' => $details ? mb_substr($details, 0, 500) : null,
                'ip_address' => request()?->ip(),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('RoadSafe: audit write failed', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }
}
