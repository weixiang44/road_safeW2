<?php

namespace App\Http\Controllers\It;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Databases;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * System audit trail: every sign-in, change and backup, stored in AUDIT_LOG.
 */
class SystemController extends Controller
{
    public function audit(Request $request): View
    {
        $filters = $this->filters($request);

        [$data, $error] = Databases::attempt('users', fn ($db) => [
            'entries' => $this->query($db, $filters)->paginate(25)->withQueryString(),
            'actions' => $db->table('AUDIT_LOG')->distinct()->orderBy('action')->pluck('action'),
        ]);

        return view('it.audit', compact('data', 'error', 'filters'));
    }

    /** The same entries as on screen, as a CSV file for Excel. */
    public function export(Request $request): StreamedResponse
{
    $filters = $this->filters($request);
    $rows = $this->query(DB::connection('users'), $filters)
        ->limit(10000)
        ->get();

    Audit::log(
        'Export audit trail',
        'Database Maintenance',
        null,
        $rows->count().' entries'
    );

    return response()->streamDownload(function () use ($rows) {
        $out = fopen('php://output', 'w');

        fputcsv($out, [
            'When',
            'User ID',
            'Name',
            'Role',
            'Action',
            'Details',
            'Record',
            'IP address'
        ]);

        foreach ($rows as $r) {
            fputcsv($out, [
                $r->created_at,
                $r->user_id,
                $r->full_name,
                $r->role_name,
                $r->action,
                $r->details,
                $r->record_id,
                $r->ip_address
            ]);
        }

        fclose($out);
    }, 'roadsafe-audit-'.now()->format('Ymd-His').'.csv', [
        'Content-Type' => 'text/csv'
    ]);
}

    private function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'action' => (string) $request->query('action', ''),
        ];
    }

    private function query(ConnectionInterface $db, array $filters)
{
    $query = $db->table('AUDIT_LOG as a')
        ->leftJoin('USERS as u', 'u.user_id', '=', 'a.user_id')
        ->leftJoin('ROLE as r', 'r.role_id', '=', 'u.role_id')
        ->select([
            'a.audit_id',
            'a.user_id',
            'a.action',
            'a.module',
            'a.record_id',
            'a.details',
            'a.ip_address',
            'a.created_at',
            'u.full_name',
            'r.role_name'
        ])
        ->orderByDesc('a.created_at')
        ->orderByDesc('a.audit_id');

    if ($filters['action'] !== '') {
        $query->where('a.action', $filters['action']);
    }

    if (($q = $filters['q']) !== '') {
        $query->where(function ($w) use ($q) {
            $w->where('u.full_name', 'like', "%{$q}%")
                ->orWhere('a.user_id', 'like', "%{$q}%")
                ->orWhere('a.record_id', 'like', "%{$q}%")
                ->orWhere('a.details', 'like', "%{$q}%")
                ->orWhere('a.action', 'like', "%{$q}%");
        });
    }

    return $query;
}
}
