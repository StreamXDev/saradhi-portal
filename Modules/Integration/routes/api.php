<?php

use Illuminate\Support\Facades\Route;
use Modules\Integration\Http\Controllers\Api\UnitSyncController;
use Modules\Integration\Http\Middleware\VerifyIntegrationSignature;
use Modules\Integration\Http\Controllers\Api\ReceiveProfileSyncController;

Route::post('units/events', UnitSyncController::class)
    ->middleware(VerifyIntegrationSignature::class)
    ->name('units.events');


Route::post('profile-events', ReceiveProfileSyncController::class)
    ->middleware(VerifyIntegrationSignature::class)
    ->name('profile.events');
