<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Throwable;

final class CaseProgress
{
    public const OPEN = 'CST0001';
    public const INVESTIGATING = 'CST0002';

    // Called inside the transaction that writes the detail.
    public static function touchDetail(Connection $db, string $caseId): void
    {
        if (! self::start($db, $caseId)) {
            $db->table('ACCIDENT_CASE')->where('case_id', $caseId)
                ->update(['updated_date' => now()]);
        }
    }

    // A procedure or Hub action may already have committed. Never invite a duplicate submission.
    public static function afterSave(Connection $db, string $caseId): void
    {
        try {
            self::start($db, $caseId);
        } catch (Throwable $e) {
            report($e);
            session()->flash('error', "Details saved. Check the status of {$caseId} before continuing. Do not submit the details again.");
        }
    }

    private static function start(Connection $db, string $caseId): bool
    {
        // Test the current status in the UPDATE so a concurrent close cannot be overwritten.
        $changed = $db->table('ACCIDENT_CASE')
            ->where('case_id', $caseId)
            ->where('case_status_id', self::OPEN)
            ->update(['case_status_id' => self::INVESTIGATING, 'updated_date' => now()]);

        if ($changed) {
            $db->afterCommit(static function () use ($caseId) {
                Audit::log('Change case status', 'Accident Case', $caseId,
                    'Open to Under Investigation (automatic after a detail was saved)');
            });
        }

        return $changed > 0;
    }
}
