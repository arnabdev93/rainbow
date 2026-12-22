<?php

use App\Http\Controllers\Api\Agent\AgentActivityController;
use App\Http\Controllers\Api\Agent\AgentAuthController;
use App\Http\Controllers\Api\Agent\AgentCallController;
use App\Http\Controllers\Api\Agent\AgentLeadController;
use App\Http\Controllers\Api\SwaggerController;
use Illuminate\Support\Facades\Route;

// Interactive Swagger UI & OpenAPI 3.0.3 JSON Specification
Route::get('/docs', [SwaggerController::class, 'ui'])->name('api.docs.ui');
Route::get('/docs/openapi.json', [SwaggerController::class, 'spec'])->name('api.docs.spec');

// Agent Mobile App REST API (v1)
Route::prefix('v1/agent')->name('api.v1.agent.')->group(function () {
    // Public Auth
    Route::post('/auth/login', [AgentAuthController::class, 'login'])
        ->middleware('throttle:15,1')
        ->name('auth.login');

    // Authenticated Agent Endpoints (Laravel Sanctum)
    Route::middleware(['auth:sanctum', 'active.agent'])->group(function () {
        // Session & Profile
        Route::post('/auth/logout', [AgentAuthController::class, 'logout'])->name('auth.logout');
        Route::get('/profile', [AgentAuthController::class, 'profile'])->name('profile.show');
        Route::put('/profile/password', [AgentAuthController::class, 'updatePassword'])->name('profile.password');
        Route::put('/profile/device-token', [AgentAuthController::class, 'updateDeviceToken'])->name('profile.device-token.update');
        Route::delete('/profile/device-token', [AgentAuthController::class, 'clearDeviceToken'])->name('profile.device-token.clear');

        // Dynamic CRM Reference Metadata (statuses, sources, projects, outcomes)
        Route::get('/meta', [AgentAuthController::class, 'meta'])->name('meta');

        // My Leads & Lead Details
        Route::get('/leads', [AgentLeadController::class, 'index'])->name('leads.index');
        // My Data: third-party records (same detail/status/note/follow-up endpoints as leads, by id)
        Route::get('/my-data', [AgentLeadController::class, 'myData'])->name('my-data.index');
        Route::get('/leads/{lead}', [AgentLeadController::class, 'show'])->name('leads.show');
        // POST is accepted too, for multipart document uploads
        Route::match(['patch', 'post'], '/leads/{lead}/status', [AgentLeadController::class, 'updateStatus'])->name('leads.status');
        Route::get('/leads/{lead}/documents/{document}/download', [AgentLeadController::class, 'downloadDocument'])->name('leads.documents.download');
        Route::post('/leads/{lead}/notes', [AgentLeadController::class, 'addNote'])->name('leads.notes.store');
        Route::post('/leads/{lead}/interest-form', [AgentLeadController::class, 'saveInterestForm'])->name('leads.interest-form');
        // upload documents
        Route::post('leads/{lead}/documents', [AgentLeadController::class, 'uploadDocument'])
        ->name('leads.documents.store');

        // Tap-to-Call, Call Logs, Post-Call Workflow & Pending Updates
        Route::post('/leads/{lead}/tap-to-call', [AgentCallController::class, 'initiateCall'])->name('leads.tap-to-call');
        Route::post('/leads/{lead}/skip-post-call', [AgentCallController::class, 'skipPostCall'])->name('leads.skip-post-call');
        Route::post('/leads/{lead}/post-call', [AgentCallController::class, 'postCallUpdate'])->name('leads.post-call');
        Route::get('/leads/{lead}/calls', [AgentCallController::class, 'leadCalls'])->name('leads.calls.index');
        Route::post('/leads/{lead}/calls', [AgentCallController::class, 'storeCall'])->name('leads.calls.store');
        Route::get('/pending-updates', [AgentCallController::class, 'pendingUpdates'])->name('pending-updates.index');
        Route::get('/calls', [AgentCallController::class, 'index'])->name('calls.index');

        // Follow-Up Reminders
        Route::get('/follow-ups', [AgentActivityController::class, 'followUps'])->name('follow-ups.index');
        Route::post('/leads/{lead}/follow-ups', [AgentActivityController::class, 'storeFollowUp'])->name('leads.follow-ups.store');
        Route::patch('/follow-ups/{followUp}', [AgentActivityController::class, 'updateFollowUp'])->name('follow-ups.update');

        // Site Visits
        Route::get('/site-visits', [AgentActivityController::class, 'siteVisits'])->name('site-visits.index');
        Route::post('/leads/{lead}/site-visits', [AgentActivityController::class, 'storeSiteVisit'])->name('leads.site-visits.store');
        Route::patch('/site-visits/{siteVisit}', [AgentActivityController::class, 'updateSiteVisit'])->name('site-visits.update');

        // My Performance
        Route::get('/performance', [AgentActivityController::class, 'performance'])->name('performance');
    });
});
