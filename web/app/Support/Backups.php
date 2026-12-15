<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;
use App\Services\HubApiService;
/**
 * Backup and recovery for all five databases. One backup is one JSON file holding every table
 * of every reachable database, kept outside the public folder in storage/app/private/backups.
 * File names look like roadsafe-20261124-000000-auto.json.
 *
 * This copies data only. Tables and procedures come from the SQL scripts in database/,
 * use the VM dump for enforcement recovery, including its audit history and routines.
 */
class Backups
{
    public const DIR = 'backups';
    public const AUTO_TIME = '00:00';   // the daily automatic backup, see routes/console.php
    private const NAME = '/^roadsafe-(\d{8})-(\d{6})-(auto|manual)\.json$/';

    /** Tables in creation order, so parents come before children. PostgreSQL names are lowercase. */
    public const TABLES = [
        'users' => ['ROLE', 'ORGANIZATION', 'USERS', 'STAFF', 'AUDIT_LOG'],
        'reports' => ['ACCIDENT_VERIFY', 'ACCIDENT_REPORT', 'ACCIDENT_LOCATION'],
        'cases' => ['CASE_STATUS_LOOKUP', 'CASE_EVIDENCE_TYPE_LOOKUP', 'VEHICLE_TYPE_LOOKUP', 'LEGAL_STATUS_LOOKUP',
            'INJURY_STATUS_LOOKUP', 'PERSON_ROLE_LOOKUP', 'ACCIDENT_CASE', 'CASE_ASSIGNMENT', 'INVESTIGATION_LOG',
            'CASE_EVIDENCE', 'INVOLVED_VEHICLE', 'INVOLVED_PERSON', 'CASE_STATEMENT', 'HOTSPOT_PREDICTION'],
        'inspections' => ['inspection_schedule', 'hazard_record', 'corrective_action'],
        'enforcement' => ['violation_type', 'enforcement_activity', 'enforcement_assignment', 'traffic_violation',
            'violation_evidence', 'enforcement_outcome'],
    ];

    /** The audit trail is never overwritten by a restore, so the restore itself stays on record. */
    public const KEEP_ON_RESTORE = ['AUDIT_LOG'];

    /**
     * Copies every reachable database into one new file.
     *
     * @return array{file: ?string, saved: array<string,int>, missed: array<int,string>}
     */
    public static function run(string $type, ?string $userId): array
{
    $saved = [];
    $missed = [];
    $sections = [];

    $hubSources = [
        'reports' => 'mssql',
        'inspections' => 'pg2',
        'enforcement' => 'pg',
    ];

    foreach (self::TABLES as $connection => $tables) {
        try {
            if (isset($hubSources[$connection])) {
                $response = app(HubApiService::class)
                    ->backup($hubSources[$connection]);

                if (! ($response['ok'] ?? false) || ! isset($response['tables'])) {
                    throw new \RuntimeException('Invalid backup response from Hub.');
                }

                $section = $response['tables'];

                foreach ($tables as $table) {
                    if (! array_key_exists($table, $section) || ! is_array($section[$table])) {
                        throw new \RuntimeException("Missing table: {$table}");
                    }
                }
            } else {
                [$section, $error] = Databases::attempt(
                    $connection,
                    fn ($db) => collect($tables)
                        ->mapWithKeys(fn ($t) => [
                            $t => $db->table($t)->get()
                                ->map(fn ($r) => (array) $r)->all()
                        ])->all()
                );

                if ($error) {
                    throw new \RuntimeException($error);
                }
            }

            $sections[$connection] = $section;
            $saved[$connection] = collect($section)
                ->sum(fn ($rows) => count($rows));

        } catch (Throwable $e) {
            report($e);
            $missed[] = Databases::label($connection);
        }
    }

    if (! $sections) {
        return ['file' => null, 'saved' => [], 'missed' => $missed];
    }

    $file = 'roadsafe-'.now()->format('Ymd-His')."-{$type}.json";

    Storage::disk('local')->put(self::DIR.'/'.$file, json_encode([
        'created_at' => now()->toIso8601String(),
        'type' => $type,
        'created_by' => $userId,
        'databases' => $sections,
    ], JSON_UNESCAPED_UNICODE));

    Audit::log(
        $type === 'auto' ? 'Automatic backup' : 'Manual backup',
        'Database Maintenance',
        $file,
        array_sum($saved).' records'.($missed ? '; not included: '.implode(', ', $missed) : ''),
        $userId
    );

    return ['file' => $file, 'saved' => $saved, 'missed' => $missed];
}

    /** Backup files, newest first. */
    public static function all(): Collection
    {
        return collect(Storage::disk('local')->files(self::DIR))
            ->map(fn ($path) => basename($path))
            ->filter(fn ($name) => preg_match(self::NAME, $name))
            ->map(function ($name) {
                preg_match(self::NAME, $name, $m);

                return [
                    'name' => $name,
                    'type' => $m[3] === 'auto' ? 'Auto' : 'Manual',
                    'created' => Carbon::createFromFormat('Ymd His', "{$m[1]} {$m[2]}"),
                    'size' => Storage::disk('local')->size(self::DIR.'/'.$name),
                ];
            })
            ->sortByDesc('created')->values();
    }

    /**
     * Excludes enforcement. Replaces each other database's records with the copy in the file. Each database is restored in its own
     * transaction: if one fails, that database is left exactly as it was and the others still restore.
     *
     * @return array{restored: array<string,int>, failed: array<int,string>}
     */
    public static function restore(string $file): array
    {
        $payload = json_decode(Storage::disk('local')->get(self::path($file)), true);
        $restored = [];
        $failed = [];

        foreach ($payload['databases'] ?? [] as $connection => $section) {
            if (! isset(self::TABLES[$connection])) {
                continue;
            }
            // A JSON snapshot cannot recover the audit table, routines or ID sequence.
            // RoadSafe v2 — Skip this section before opening a write connection. Other databases still restore.
            if ($connection === 'enforcement') {
                $failed[] = 'Traffic Enforcement (use the VM recovery script)';
                continue;
            }
            $tables = array_values(array_diff(self::TABLES[$connection], self::KEEP_ON_RESTORE));
            $rows = 0;
            try {
                $db = DB::connection($connection);
                $mysql = $db->getDriverName() === 'mysql';
                // MySQL: audit entries for removed accounts must not block the restore.
                if ($mysql) {
                    $db->statement('SET FOREIGN_KEY_CHECKS = 0');
                }
                try {
                    $db->transaction(function () use ($db, $tables, $section, &$rows) {
                        foreach (array_reverse($tables) as $table) {
                            $db->table($table)->delete();
                        }
                        foreach ($tables as $table) {
                            $records = $section[$table] ?? [];
                            // SQL Server allows about 2,100 values per statement.
                            $size = $records ? max(1, intdiv(2000, max(1, count($records[0])))) : 1;
                            foreach (array_chunk($records, $size) as $chunk) {
                                $db->table($table)->insert($chunk);
                            }
                            $rows += count($records);
                        }
                    });
                } finally {
                    if ($mysql) {
                        $db->statement('SET FOREIGN_KEY_CHECKS = 1');
                    }
                }
                $restored[$connection] = $rows;
            } catch (Throwable $e) {
                report($e);
                $failed[] = Databases::label($connection);
            }
        }

        Audit::log('Restore backup', 'Database Maintenance', $file,
            array_sum($restored).' records restored'.($failed ? '; not restored: '.implode(', ', $failed) : ''));

        return ['restored' => $restored, 'failed' => $failed];
    }

    /** Only plain backup file names are accepted, so a request cannot reach other files. */
    public static function path(string $file): string
    {
        abort_unless(preg_match(self::NAME, $file), 404);
        $path = self::DIR.'/'.$file;
        abort_unless(Storage::disk('local')->exists($path), 404, 'That backup file is not on this server.');

        return $path;
    }
}
