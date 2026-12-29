<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HotspotController;
use App\Http\Controllers\Inspector\DashboardController as InspectorDashboard;
use App\Http\Controllers\Inspector\InspectionController as Inspections;
use App\Http\Controllers\It\BackupController;
use App\Http\Controllers\It\SystemController;
use App\Http\Controllers\Police\CaseController as PoliceCases;
use App\Http\Controllers\Police\CaseAnalysisController;
use App\Http\Controllers\Police\DashboardController as PoliceDashboard;
use App\Http\Controllers\Police\PatrolController as PolicePatrols;
use App\Http\Controllers\Police\ViolationController as PoliceViolations;
use App\Http\Controllers\Police\ReportController as PoliceReports;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/hotspots', [HotspotController::class, 'public'])->name('hotspots');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');


// General public: report accidents and follow them (DFD 2.0).
Route::middleware(['auth', 'role:public'])->group(function () {
    Route::get('/reports/new', [ReportController::class, 'create'])->name('reports.create');
    Route::post('/reports', [ReportController::class, 'store'])->name('reports.store');
    Route::get('/dashboard', [ReportController::class, 'dashboard'])->name('reports.dashboard');
    Route::get('/my-reports', [ReportController::class, 'mine'])->name('reports.mine');
    Route::get('/my-reports/{report}', [ReportController::class, 'show'])->name('reports.show');
    Route::get('/my-reports/media/{evidence}', [ReportController::class, 'media'])->name('reports.media');
});

// Traffic police: verify reports and open cases (DFD 2.0 to 3.0)
Route::middleware(['auth', 'role:police,senior_police'])->prefix('police')->name('police.')->group(function () {
    Route::get('/', PoliceDashboard::class)->name('dashboard');
    Route::get('/map', [HotspotController::class, 'portal'])->name('map');
    Route::get('/reports', [PoliceReports::class, 'index'])->name('reports.index');
    Route::get('/reports/{report}', [PoliceReports::class, 'show'])->name('reports.show');
    Route::post('/reports/{report}/verify', [PoliceReports::class, 'verify'])->middleware('role:senior_police')->name('reports.verify');
    Route::post('/reports/{report}/reject', [PoliceReports::class, 'reject'])->middleware('role:senior_police')->name('reports.reject');
    Route::get('/evidence/{evidence}', [PoliceReports::class, 'evidence'])->name('evidence');

    Route::middleware('role:senior_police')->group(function () {
    Route::get('/case-analysis', [CaseAnalysisController::class, 'index'])->name('analysis.index');
    Route::get('/case-analysis/excel', [CaseAnalysisController::class, 'excel'])->name('analysis.excel');
    });

    // Accident case management (DFD 3.0)
    Route::get('/cases', [PoliceCases::class, 'index'])->name('cases.index');
    Route::prefix('/cases/{case}')->name('cases.')->group(function () {
        Route::get('/', [PoliceCases::class, 'show'])->name('show');
        Route::post('/status', [PoliceCases::class, 'updateStatus'])->name('status');
        Route::post('/logs', [PoliceCases::class, 'addLog'])->name('logs');
        Route::post('/officers', [PoliceCases::class, 'addOfficer'])->middleware('role:senior_police')->name('officers');
        Route::patch('/officers/{assignment}/lead', [PoliceCases::class, 'appointLead'])->middleware('role:senior_police')->name('officers.lead');
        Route::post('/referral', [PoliceCases::class, 'referToInspection'])->name('referral');
        Route::delete('/officers/{assignment}', [PoliceCases::class, 'removeOfficer'])->middleware('role:senior_police')->name('officers.remove');
        Route::post('/evidence', [PoliceCases::class, 'addEvidence'])->name('evidence');
        Route::post('/vehicles', [PoliceCases::class, 'addVehicle'])->name('vehicles');
        Route::post('/people', [PoliceCases::class, 'addPerson'])->name('people');
        Route::patch('/people/{person}', [PoliceCases::class, 'updatePerson'])->name('people.update');
        Route::post('/statements', [PoliceCases::class, 'addStatement'])->name('statements');
        Route::get('/statements/{statement}', [PoliceCases::class, 'statementFile'])->name('statements.file');
        Route::post('/violations', [PoliceViolations::class, 'storeForCase'])->name('violations');
    });

    // Traffic enforcement: patrols, violations and outcomes (DFD 5.0)
    Route::get('/patrols', [PolicePatrols::class, 'index'])->name('patrols.index');
    Route::get('/patrols/new', [PolicePatrols::class, 'create'])->name('patrols.create');
    Route::post('/patrols', [PolicePatrols::class, 'store'])->name('patrols.store');
    Route::prefix('/patrols/{activity}')->name('patrols.')->group(function () {
        Route::get('/', [PolicePatrols::class, 'show'])->name('show');
        Route::post('/status', [PolicePatrols::class, 'updateStatus'])->name('status');
        Route::post('/crew', [PolicePatrols::class, 'addCrew'])->name('crew');
        Route::delete('/crew/{officer}', [PolicePatrols::class, 'removeCrew'])->name('crew.remove');
        Route::post('/violations', [PoliceViolations::class, 'storeForPatrol'])->name('violations');
    });

    Route::get('/violations', [PoliceViolations::class, 'index'])->name('violations.index');
    Route::prefix('/violations/{violation}')->name('violations.')->group(function () {
        Route::get('/', [PoliceViolations::class, 'show'])->name('show');
        Route::post('/evidence', [PoliceViolations::class, 'addEvidence'])->name('evidence');
        Route::get('/evidence/{evidence}', [PoliceViolations::class, 'evidenceFile'])->name('evidence.file');
        Route::post('/outcomes', [PoliceViolations::class, 'addOutcome'])->name('outcomes');
    });
});

// Road inspectors (DFD 4.0)
Route::middleware(['auth', 'role:inspector'])->prefix('inspector')->name('inspector.')->group(function () {
    Route::get('/', InspectorDashboard::class)->name('dashboard');
    Route::get('/map', [HotspotController::class, 'portal'])->name('map');
    Route::get('/inspections', [Inspections::class, 'index'])->name('inspections.index');
    Route::post('/users/{userId}/reset-password', [UserManagementController::class, 'resetPassword'])
    ->name('users.reset-password');
    Route::get('/inspections/new', [Inspections::class, 'create'])->name('inspections.create');
    Route::post('/inspections', [Inspections::class, 'store'])->name('inspections.store');
    Route::get('/inspections/{inspection}', [Inspections::class, 'show'])->name('inspections.show');
    Route::post('/inspections/{inspection}/accept', [Inspections::class, 'accept'])->name('inspections.accept');
    Route::post('/inspections/{inspection}/status', [Inspections::class, 'updateStatus'])->name('inspections.status');
    Route::post('/inspections/{inspection}/hazards', [Inspections::class, 'addHazard'])->name('inspections.hazards');
    Route::get('/hazards/{hazard}/photo', [Inspections::class, 'hazardPhoto'])->name('hazards.photo');
    Route::post('/hazards/{hazard}/actions', [Inspections::class, 'addAction'])->name('hazards.actions');
    Route::get('/repairs', [Inspections::class, 'actions'])->name('actions');
    Route::patch('/repairs/{action}', [Inspections::class, 'updateAction'])->name('actions.update');

    
    
    
        Route::get('/report', function (\Illuminate\Http\Request $request, \App\Services\HubApiService $hub) {
        $period = $request->query('period');
        if (! in_array($period, ['day', 'week', 'month', 'year'], true)) {
            $period = 'month';
        }

        try {
            $summary = $hub->query('pg2', 'report_summary')['rows'] ?? [];
            $trend = array_reverse($hub->query('pg2', 'inspector_report_trend', ['period' => $period])['rows'] ?? []);
            $saved = $hub->query('pg2', 'inspector_saved_reports')['rows'] ?? [];
            $severity = $hub->query('pg2', 'inspector_severity_summary')['rows'] ?? [];
            $error = null;
        } catch (\Throwable $e) {
            report($e);
            $summary = $trend = $saved = $severity = [];
            $error = 'Report could not be loaded.';
        }

        return view('inspector.report', compact('period', 'summary', 'trend', 'saved', 'severity', 'error'));
    })->name('report');

    Route::post('/report', function (\Illuminate\Http\Request $request, \App\Services\HubApiService $hub) {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'period' => ['required', 'in:day,week,month,year'],
        ]);

        try {
            $hub->postAction('pg2', 'save_inspection_report', $data + ['created_by' => (string) $request->user()->user_id]);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'Report could not be saved.');
        }

        \App\Support\Audit::log('Save inspection report', 'Road Inspection', null, $data['title']);
        return back()->with('success', 'Report saved.');
    })->name('report.save');

    Route::delete('/report/{report}', function (string $report, \App\Services\HubApiService $hub) {
        try {
            $hub->postAction('pg2', 'delete_inspection_report', ['report_id' => $report]);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'Report could not be deleted.');
        }

        \App\Support\Audit::log('Delete inspection report', 'Road Inspection', $report);
        return back()->with('success', 'Report deleted.');
    })->whereNumber('report')->name('report.delete');
});


// IT officer (DFD 1.0): audit trail and database maintenance
Route::middleware(['auth', 'role:it'])->prefix('it')->name('it.')->group(function () {

    // Main IT Admin Dashboard
    Route::get('/', [SystemController::class, 'dashboard'])->name('dashboard');

    // Full Audit Trail
    Route::get('/audit', [SystemController::class, 'audit'])->name('audit');
    
    Route::get('/inspection-report', function (\Illuminate\Http\Request $request, \App\Services\HubApiService $hub) {
        $period = $request->query('period');
        if (! in_array($period, ['day', 'week', 'month', 'year'], true)) {
            $period = 'month';
        }

        try {
            $summary = $hub->query('pg2', 'report_summary')['rows'] ?? [];
            $trend = array_reverse($hub->query('pg2', 'inspector_report_trend', ['period' => $period])['rows'] ?? []);
            $saved = $hub->query('pg2', 'inspector_saved_reports')['rows'] ?? [];
            $severity = $hub->query('pg2', 'inspector_severity_summary')['rows'] ?? [];
            $error = null;
        } catch (\Throwable $e) {
            report($e);
            $summary = $trend = $saved = $severity = [];
            $error = 'Report could not be loaded.';
        }

        return view('inspector.report', compact('period', 'summary', 'trend', 'saved', 'severity', 'error'));
    })->name('report');
    Route::put('/users/{userId}', [UserManagementController::class, 'update'])
    ->name('users.update');
    Route::post('/users/{userId}/toggle-status', [UserManagementController::class, 'toggleStatus'])
    ->name('users.toggle-status');
    Route::delete('/users/{userId}', [UserManagementController::class, 'destroy'])
    ->name('users.destroy');
    Route::post('/users', [UserManagementController::class, 'store'])
    ->name('users.store');
    Route::post('/users/{userId}/reset-password', [UserManagementController::class, 'resetPassword'])
    ->name('users.reset-password');
    Route::get('/users', [UserManagementController::class, 'index'])
    ->name('users.index');
    Route::get('/users/{userId}', [UserManagementController::class, 'show'])
    ->name('users.show');
    Route::get('/audit/export', [SystemController::class, 'export'])->name('audit.export');
    Route::get('/maintenance', [BackupController::class, 'index'])->name('backups');
    Route::post('/maintenance/backups', [BackupController::class, 'store'])->name('backups.store');
    Route::post('/maintenance/restore', [BackupController::class, 'restore'])->name('backups.restore');
    Route::get('/maintenance/backups/{file}', [BackupController::class, 'download'])->name('backups.download');
    Route::delete('/maintenance/backups/{file}', [BackupController::class, 'destroy'])->name('backups.destroy');

});

Route::middleware(['auth'])->group(function () {

    Route::get('/change-password', [AuthController::class, 'showChangePassword'])
        ->name('password.change');

    Route::post('/change-password', [AuthController::class, 'updateFirstPassword'])
        ->name('password.update-first');

});

    
