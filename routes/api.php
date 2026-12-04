<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AmlController;
use App\Http\Controllers\Api\AssuranceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CcmController;
use App\Http\Controllers\Api\ComplianceController;
use App\Http\Controllers\Api\ControlController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EvidenceController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\IncidentController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OperationsController;
use App\Http\Controllers\Api\PolicyController;
use App\Http\Controllers\Api\RiskController;
use App\Http\Controllers\Api\SupplierController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| OysterChecks public API (consumed by the web app)
|--------------------------------------------------------------------------
| Prefix: /api. Authentication: Sanctum bearer token from POST /api/auth/login.
| Permissions are enforced per endpoint from config/oyster.php roles.
| Documentation: docs/api (OpenAPI + Postman collection).
*/

Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    // Session
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('auth/me', [AuthController::class, 'me']);

    // Overview
    Route::get('dashboard', [DashboardController::class, 'dashboard']);
    Route::get('reports/board-pack', [DashboardController::class, 'boardPack']);
    Route::get('search', [DashboardController::class, 'search']);
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read', [NotificationController::class, 'read']);
    Route::get('users/lookup', [AdminController::class, 'lookup']);

    // Alerts & continuous controls monitoring
    Route::get('alerts', [AlertController::class, 'index']);
    Route::post('alerts', [AlertController::class, 'store']);
    Route::post('alerts/bulk-assign', [AlertController::class, 'bulkAssign']);
    Route::get('alerts/{id}', [AlertController::class, 'show'])->whereNumber('id');
    Route::post('alerts/{id}/{action}', [AlertController::class, 'action'])->whereNumber('id');
    Route::get('ccm/rules', [CcmController::class, 'index']);
    Route::post('ccm/rules', [CcmController::class, 'store']);
    Route::patch('ccm/rules/{code}', [CcmController::class, 'update']);
    Route::post('ccm/run', [CcmController::class, 'run']);

    // Risk & controls
    Route::get('risks', [RiskController::class, 'index']);
    Route::post('risks', [RiskController::class, 'store']);
    Route::patch('risks/{id}', [RiskController::class, 'update'])->whereNumber('id');
    Route::patch('kris/{id}', [RiskController::class, 'updateKri'])->whereNumber('id');
    Route::get('controls', [ControlController::class, 'index']);
    Route::post('controls', [ControlController::class, 'store']);
    Route::patch('controls/{id}', [ControlController::class, 'update'])->whereNumber('id');
    Route::post('controls/{id}/tests', [ControlController::class, 'test'])->whereNumber('id');

    // Compliance & governance
    Route::get('obligations', [ComplianceController::class, 'obligations']);
    Route::post('obligations', [ComplianceController::class, 'storeObligation']);
    Route::patch('obligations/{id}', [ComplianceController::class, 'updateObligation'])->whereNumber('id');
    Route::get('regulatory-reports', [ComplianceController::class, 'reports']);
    Route::post('regulatory-reports/{id}/{action}', [ComplianceController::class, 'reportAction'])->whereNumber('id');
    Route::get('policies', [PolicyController::class, 'index']);
    Route::post('policies', [PolicyController::class, 'store']);
    Route::patch('policies/{id}', [PolicyController::class, 'update'])->whereNumber('id');
    Route::get('policies/{id}/history', [PolicyController::class, 'history'])->whereNumber('id');
    Route::post('policies/{id}/{action}', [PolicyController::class, 'action'])->whereNumber('id');

    // Assurance, audit & CSA
    Route::get('assurance', [AssuranceController::class, 'assurance']);
    Route::post('assurance/activities', [AssuranceController::class, 'storeActivity']);
    Route::patch('assurance/activities/{id}', [AssuranceController::class, 'updateActivity'])->whereNumber('id');
    Route::get('audit', [AssuranceController::class, 'audit']);
    Route::post('audit/engagements', [AssuranceController::class, 'storeEngagement']);
    Route::patch('audit/engagements/{id}', [AssuranceController::class, 'updateEngagement'])->whereNumber('id');
    Route::post('audit/findings', [AssuranceController::class, 'storeFinding']);
    Route::patch('audit/findings/{id}', [AssuranceController::class, 'updateFinding'])->whereNumber('id');
    Route::get('csa', [AssuranceController::class, 'csa']);
    Route::post('csa/{id}/submit', [AssuranceController::class, 'submitCsa'])->whereNumber('id');

    // Financial crime
    Route::get('aml/overview', [AmlController::class, 'overview']);
    Route::get('aml/cases', [AmlController::class, 'cases']);
    Route::get('aml/cases/{id}', [AmlController::class, 'showCase'])->whereNumber('id');
    Route::post('aml/cases/{id}/{action}', [AmlController::class, 'caseAction'])->whereNumber('id');
    Route::get('aml/transactions', [AmlController::class, 'transactions']);
    Route::post('aml/transactions/{id}/screen', [AmlController::class, 'screen'])->whereNumber('id');
    Route::get('aml/customers', [AmlController::class, 'customers']);
    Route::post('aml/customers/{id}/{action}', [AmlController::class, 'customerAction'])->whereNumber('id');

    // Third parties, incidents & actions
    Route::get('suppliers', [SupplierController::class, 'index']);
    Route::post('suppliers', [SupplierController::class, 'store']);
    Route::post('suppliers/{id}/{action}', [SupplierController::class, 'action'])->whereNumber('id');
    Route::get('incidents', [IncidentController::class, 'index']);
    Route::post('incidents', [IncidentController::class, 'store']);
    Route::get('incidents/{id}', [IncidentController::class, 'show'])->whereNumber('id');
    Route::patch('incidents/{id}', [IncidentController::class, 'update'])->whereNumber('id');
    Route::post('incidents/{id}/close', [IncidentController::class, 'close'])->whereNumber('id');
    Route::get('actions', [IncidentController::class, 'actions']);
    Route::post('actions', [IncidentController::class, 'storeAction']);
    Route::patch('actions/{id}', [IncidentController::class, 'updateAction'])->whereNumber('id');

    // ESG, people, security, programme, integrations
    Route::get('esg', [OperationsController::class, 'esg']);
    Route::patch('esg/{id}', [OperationsController::class, 'updateEsg'])->whereNumber('id');
    Route::get('vetting', [OperationsController::class, 'vetting']);
    Route::patch('vetting/{id}', [OperationsController::class, 'updateVetting'])->whereNumber('id');
    Route::get('security/access', [OperationsController::class, 'access']);
    Route::post('security/access/{id}/review', [OperationsController::class, 'reviewAccess'])->whereNumber('id');
    Route::get('programme', [OperationsController::class, 'programme']);
    Route::patch('programme/tasks/{id}', [OperationsController::class, 'updateTask'])->whereNumber('id');
    Route::post('programme/phases/{id}/signoff', [OperationsController::class, 'signOff'])->whereNumber('id');
    Route::get('integrations', [OperationsController::class, 'integrations']);
    Route::post('integrations/{key}/sync', [OperationsController::class, 'sync']);

    // Evidence & exports
    Route::get('evidence', [EvidenceController::class, 'index']);
    Route::post('evidence', [EvidenceController::class, 'store']);
    Route::get('evidence/{id}', [EvidenceController::class, 'download'])->whereNumber('id');
    Route::get('export/{register}', ExportController::class);

    // Administration
    Route::get('admin/users', [AdminController::class, 'users']);
    Route::post('admin/users', [AdminController::class, 'storeUser']);
    Route::patch('admin/users/{id}', [AdminController::class, 'updateUser'])->whereNumber('id');
    Route::get('admin/audit-log', [AdminController::class, 'auditLog']);
    Route::get('admin/audit-log/verify', [AdminController::class, 'verifyAuditLog']);
});
