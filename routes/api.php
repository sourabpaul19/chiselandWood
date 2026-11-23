<?php

use App\Http\Controllers\Api\LeadController;
use App\Http\Controllers\Api\V1Controller;
use Illuminate\Support\Facades\Route;

/*
 * Integration API. Authenticate with an API token (Setup → API tokens): `Authorization: Bearer cw_…`.
 * Each token carries abilities; each route needs one. Rate limited per token / IP.
 */

// WordPress Contact Form 7 webhook (website enquiry forms) - needs a token with "leads.create"
Route::post('/leads/cf7', [LeadController::class, 'storeFromCf7'])->middleware(['throttle:60,1', 'api.token:leads.create']);

Route::prefix('v1')->middleware('throttle:120,1')->group(function () {
    Route::get('projects', [V1Controller::class, 'projects'])->middleware('api.token:projects.read');
    Route::get('projects/{project}', [V1Controller::class, 'project'])->middleware('api.token:projects.read');
    Route::get('catalogue', [V1Controller::class, 'catalogue'])->middleware('api.token:catalogue.read');
    Route::post('leads', [V1Controller::class, 'storeLead'])->middleware('api.token:leads.create');
    Route::post('walk-ins', [V1Controller::class, 'storeWalkIn'])->middleware('api.token:walk_ins.create');
    Route::get('metrics', [V1Controller::class, 'metrics'])->middleware('api.token:metrics.read');
});
