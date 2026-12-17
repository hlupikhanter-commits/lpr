<?php

use App\Http\Controllers\ReportController;
use App\Http\Middleware\AuthenticatePollToken;
use Illuminate\Support\Facades\Route;

Route::get('polls/{poll}/stats', [ReportController::class, 'api'])
    ->middleware([AuthenticatePollToken::class, 'throttle:poll-api'])->name('api.stats');
