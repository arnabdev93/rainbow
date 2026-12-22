<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AdController;
use App\Http\Controllers\AdSetController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadImportController;
use App\Http\Controllers\LeadStatusController;
use App\Http\Controllers\ManagerController;
use App\Http\Controllers\MetaOAuthController;
use App\Http\Controllers\MetaWebhookController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserDataController;
// Swagger UI convenience alias
Route::redirect('/api-docs', '/api/docs');

// Meta Lead Ads Webhook Endpoint (GET verification + POST incoming leads)
Route::get('/webhooks/meta-leads', [MetaWebhookController::class, 'verify'])->name('webhooks.meta.verify');
Route::post('/webhooks/meta-leads', [MetaWebhookController::class, 'handle'])->name('webhooks.meta.handle');

// Authentication
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
});

Route::middleware(['auth', 'active.panel'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Profile & Password Change
    Route::get('/profile', [AuthController::class, 'editProfile'])->name('profile.edit');
    Route::post('/profile/password', [AuthController::class, 'updatePassword'])->name('profile.password');

    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/agents/{agent}/calls', [DashboardController::class, 'agentCalls'])->name('dashboard.agent-calls');
    // Managers (Super Admin or Manager with manage_managers)
    Route::middleware('perm:manage_managers')->prefix('managers')->name('managers.')->group(function () {
        Route::get('/', [ManagerController::class, 'index'])->name('index');
        Route::get('/create', [ManagerController::class, 'create'])->name('create');
        Route::post('/', [ManagerController::class, 'store'])->name('store');
        Route::get('/{manager}/edit', [ManagerController::class, 'edit'])->name('edit');
        Route::put('/{manager}', [ManagerController::class, 'update'])->name('update');
        Route::post('/{manager}/toggle-block', [ManagerController::class, 'toggleBlock'])->name('toggle-block');
    });

    // Agents (Super Admin or Manager with manage_agents)
    Route::middleware('perm:manage_agents')->prefix('agents')->name('agents.')->group(function () {
        Route::get('/', [AgentController::class, 'index'])->name('index');
        Route::get('/create', [AgentController::class, 'create'])->name('create');
        Route::post('/', [AgentController::class, 'store'])->name('store');
        Route::get('/{agent}/edit', [AgentController::class, 'edit'])->name('edit');
        Route::put('/{agent}', [AgentController::class, 'update'])->name('update');
        Route::post('/{agent}/toggle-block', [AgentController::class, 'toggleBlock'])->name('toggle-block');
    });

    // AJAX helper for Manager -> Agents dropdown
    Route::get('/ajax/managers/{manager}/agents', [LeadController::class, 'agentsByManager'])->name('ajax.manager-agents');

    // Lead Management
    Route::prefix('leads')->name('leads.')->group(function () {
        Route::get('/', [LeadController::class, 'index'])->name('index');
        Route::get('/board-index', [LeadController::class, 'boardIndex'])->name('board-index');
        Route::get('board-column', [LeadController::class, 'boardColumn'])->name('board-column');
        Route::get('/create', [LeadController::class, 'create'])->name('create');
        Route::post('/', [LeadController::class, 'store'])->name('store');
        Route::post('/bulk-action', [LeadController::class, 'bulkAction'])->name('bulk-action');

        // Bulk Import (Super Admin & Manager)
        Route::middleware('role:super_admin,manager')->prefix('import')->name('import.')->group(function () {
            Route::get('/', [LeadImportController::class, 'index'])->name('index');
            Route::get('/template', [LeadImportController::class, 'downloadTemplate'])->name('template');
            Route::post('/preview', [LeadImportController::class, 'preview'])->name('preview');
            Route::post('/confirm', [LeadImportController::class, 'confirm'])->name('confirm');
            Route::get('/{importJob}/errors', [LeadImportController::class, 'downloadErrors'])->name('errors');
        });

        Route::get('/{lead}', [LeadController::class, 'show'])->name('show');
        Route::post('/{lead}/status', [LeadController::class, 'updateStatus'])->name('status');
        Route::post('/{lead}/assignment', [LeadController::class, 'updateAssignment'])->name('assignment');
        Route::post('/{lead}/notes', [LeadController::class, 'addNote'])->name('notes');
        Route::post('/{lead}/tags', [LeadController::class, 'updateTags'])->name('tags');
        Route::get('/{lead}/logs/{log}/document', [LeadController::class, 'downloadLogDocument'])->name('logs.document');

        Route::get('{lead}/documents/{document}', [LeadController::class, 'downloadDocument'])
        ->name('documents.download');



        // Lead Activities
        Route::post('/{lead}/calls', [ActivityController::class, 'storeCall'])->name('calls.store');
        Route::post('/{lead}/follow-ups', [ActivityController::class, 'storeFollowUp'])->name('follow-ups.store');
        Route::post('/{lead}/site-visits', [ActivityController::class, 'storeSiteVisit'])->name('site-visits.store');
        Route::post('/{lead}/convert', [ClientController::class, 'convertFromLead'])->name('convert');
    });
    Route::middleware('role:super_admin,manager')->prefix('my-data')->name('user-data.')->group(function () {
        Route::get('/', [UserDataController::class, 'index'])->name('index');
        Route::get('/template', [UserDataController::class, 'downloadTemplate'])->name('template');
        Route::post('/preview', [UserDataController::class, 'preview'])->name('preview');
        Route::post('/confirm', [UserDataController::class, 'confirm'])->name('confirm');
        Route::post('/cancel', [UserDataController::class, 'cancel'])->name('cancel');
        Route::get('/errors/{importJob}', [UserDataController::class, 'downloadErrors'])->name('errors');
    });
    // Follow-Ups & Site Visits Modules
    Route::get('/follow-ups', [ActivityController::class, 'followUps'])->name('follow-ups.index');
    Route::post('/follow-ups/{followUp}', [ActivityController::class, 'updateFollowUp'])->name('follow-ups.update');

    Route::get('/site-visits', [ActivityController::class, 'siteVisits'])->name('site-visits.index');
    Route::post('/site-visits/{siteVisit}', [ActivityController::class, 'updateSiteVisit'])->name('site-visits.update');

    // Clients, Deals & Documents
    Route::prefix('clients')->name('clients.')->group(function () {
        Route::get('/', [ClientController::class, 'index'])->name('index');
        Route::get('/{client}', [ClientController::class, 'show'])->name('show');
        Route::post('/{client}/deals', [ClientController::class, 'storeDeal'])->name('deals.store');
        Route::post('/deals/{deal}/stage', [ClientController::class, 'updateDealStage'])->name('deals.stage');
        Route::post('/{client}/documents', [ClientController::class, 'uploadDocument'])->name('documents.store');
        Route::get('/documents/{document}/download', [ClientController::class, 'downloadDocument'])->name('documents.download');
    });

    // Reports & Analytics
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/export', [ReportController::class, 'exportExcel'])->name('export');
    });

    // Audit Trail (Super Admin sees all, Manager sees own team)
    Route::middleware('role:super_admin,manager')->get('/audit-trail', [SettingsController::class, 'auditTrail'])->name('audit.index');
    /*
    // Ad Sets: Meta sync, manual CRUD, manager assignment (Super Admin only)
    Route::middleware('role:super_admin')->prefix('adsets')->name('adsets.')->group(function () {
        Route::get('/', [AdSetController::class, 'index'])->name('index');
        Route::get('/create', [AdSetController::class, 'create'])->name('create');
        Route::post('/', [AdSetController::class, 'store'])->name('store');
        Route::post('/sync', [AdSetController::class, 'sync'])->name('sync');
        Route::get('/{adSet}/edit', [AdSetController::class, 'edit'])->name('edit');
        Route::put('/{adSet}', [AdSetController::class, 'update'])->name('update');
        Route::post('/{adSet}/assign', [AdSetController::class, 'assign'])->name('assign');
        Route::post('/{adSet}/toggle-auto-assign', [AdSetController::class, 'toggleAutoAssign'])->name('toggle-auto-assign');
        Route::delete('/{adSet}', [AdSetController::class, 'destroy'])->name('destroy');
    });
    */
    // Ads: Meta sync, manual CRUD, manager/agent assignment (Super Admin only)
    Route::middleware('role:super_admin')->prefix('ads')->name('ads.')->group(function () {
        Route::get('/', [AdController::class, 'index'])->name('index');
        Route::get('/create', [AdController::class, 'create'])->name('create');
        Route::post('/', [AdController::class, 'store'])->name('store');
        Route::post('/sync', [AdController::class, 'sync'])->name('sync');
        Route::get('/{ad}/edit', [AdController::class, 'edit'])->name('edit');
        Route::put('/{ad}', [AdController::class, 'update'])->name('update');
        Route::post('/{ad}/assign', [AdController::class, 'assign'])->name('assign');
        Route::post('/{ad}/toggle-auto-assign', [AdController::class, 'toggleAutoAssign'])->name('toggle-auto-assign');
        Route::delete('/{ad}', [AdController::class, 'destroy'])->name('destroy');
    });

    // Admin Settings (Super Admin only)
    Route::middleware('role:super_admin')->prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [SettingsController::class, 'index'])->name('general');
        Route::post('/general', [SettingsController::class, 'updateGeneral'])->name('general.update');
        Route::post('/sources', [SettingsController::class, 'storeSource'])->name('sources.store');
        Route::post('/sources/{source}/toggle', [SettingsController::class, 'toggleSource'])->name('sources.toggle');
        Route::post('/projects', [SettingsController::class, 'storeProject'])->name('projects.store');
        Route::post('/projects/{project}/toggle', [SettingsController::class, 'toggleProject'])->name('projects.toggle');

        // Meta Lead Ads & CAPI (Automatic OAuth Login + Manual Override)
        Route::get('/meta', [SettingsController::class, 'meta'])->name('meta');
        Route::post('/meta', [SettingsController::class, 'updateMeta'])->name('meta.update');
        Route::post('/meta/app-credentials', [MetaOAuthController::class, 'saveAppCredentials'])->name('meta.app-credentials');
        Route::get('/meta/oauth/redirect', [MetaOAuthController::class, 'redirect'])->name('meta.oauth.redirect');
        Route::get('/meta/oauth/callback', [MetaOAuthController::class, 'callback'])->name('meta.oauth.callback');
        Route::post('/meta/select-assets', [MetaOAuthController::class, 'selectAssets'])->name('meta.select-assets');
        Route::post('/meta/forms/{metaForm}', [MetaOAuthController::class, 'updateFormConfig'])->name('meta.forms.update');
        Route::post('/meta/sync-leads', [MetaOAuthController::class, 'syncMissedLeads'])->name('meta.sync-leads');
        Route::post('/meta/oauth/disconnect', [MetaOAuthController::class, 'disconnect'])->name('meta.oauth.disconnect');
        Route::post('/meta/simulate', [MetaWebhookController::class, 'simulateLead'])->name('meta.simulate');
        Route::post('/meta/capi/{capiEventLog}/retry', [MetaWebhookController::class, 'retryCapi'])->name('meta.capi.retry');

        // Lead Status Management (CFG-FR-7 to CFG-FR-19)
        // Route::get('/statuses', [LeadStatusController::class, 'index'])->name('statuses.index');
        // Route::post('/statuses', [LeadStatusController::class, 'store'])->name('statuses.store');
        // Route::put('/statuses/{leadStatus}', [LeadStatusController::class, 'update'])->name('statuses.update');
        // Route::post('/statuses/{leadStatus}/toggle', [LeadStatusController::class, 'toggleActive'])->name('statuses.toggle');
        // Route::post('/statuses/reorder', [LeadStatusController::class, 'reorder'])->name('statuses.reorder');
    });
});
