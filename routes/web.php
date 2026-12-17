<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\LinkController;
use App\Http\Controllers\PollController;
use App\Http\Controllers\PublicPollController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TokenController;
use App\Services\ShortLinks;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::prefix('admin')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [AuthController::class, 'form'])->name('login');
        Route::post('login', [AuthController::class, 'login'])->name('login.submit');
    });

    Route::middleware('auth')->group(function () {
        Route::get('/', [PollController::class, 'index'])->name('admin');
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('polls', [PollController::class, 'index'])->name('polls.index');
        Route::get('polls/trash', [PollController::class, 'trash'])->name('polls.trash');
        Route::get('polls/create', [PollController::class, 'create'])->middleware('can:manage-polls')->name('polls.create');
        Route::get('polls/{poll}', [PollController::class, 'show'])->withTrashed()->name('polls.show');
        Route::get('polls/{poll}/links', [LinkController::class, 'index'])->name('links.index');
        Route::get('polls/{poll}/responses', [ReportController::class, 'responses'])->withTrashed()->name('responses.index');
        Route::get('polls/{poll}/responses/export', [ReportController::class, 'export'])->withTrashed()->name('responses.export');
        Route::get('polls/{poll}/stats', [ReportController::class, 'stats'])->withTrashed()->name('polls.stats');
        Route::get('audit', [AuditController::class, 'index'])->name('audit.index');

        Route::middleware('can:manage-polls')->group(function () {
            Route::resource('categories', CategoryController::class)->only('index', 'store', 'update', 'destroy');
            Route::post('polls', [PollController::class, 'store'])->name('polls.store');
            Route::get('polls/{poll}/edit', [PollController::class, 'edit'])->name('polls.edit');
            Route::match(['put', 'patch'], 'polls/{poll}', [PollController::class, 'update'])->name('polls.update');
            Route::delete('polls/{poll}', [PollController::class, 'destroy'])->name('polls.destroy');
            Route::post('polls/{poll}/publish', [PollController::class, 'publish'])->name('polls.publish');
            Route::post('polls/{poll}/close', [PollController::class, 'close'])->name('polls.close');
            Route::post('polls/{poll}/copy', [PollController::class, 'copy'])->name('polls.copy');
            Route::post('polls/{poll}/links', [LinkController::class, 'store'])->name('links.store');
            Route::post('polls/{poll}/links/{link}/toggle', [LinkController::class, 'toggle'])->name('links.toggle');
            Route::delete('polls/{poll}/links/{link}', [LinkController::class, 'destroy'])->name('links.destroy');
            Route::post('polls/{poll}/responses/{response}/exclude', [ReportController::class, 'exclude'])->name('responses.exclude');
            Route::get('api-tokens', [TokenController::class, 'index'])->name('tokens.index');
            Route::post('api-tokens', [TokenController::class, 'store'])->name('tokens.store');
            Route::post('api-tokens/{token}/revoke', [TokenController::class, 'revoke'])->name('tokens.revoke');
        });
    });
});

Route::get('{code}/thanks', [PublicPollController::class, 'thanks'])->where('code', ShortLinks::PATTERN)->name('public.thanks');
Route::get('{code}', [PublicPollController::class, 'show'])->where('code', ShortLinks::PATTERN)->block()->name('public.poll');
Route::post('{code}', [PublicPollController::class, 'submit'])->where('code', ShortLinks::PATTERN)
    ->middleware('throttle:poll-submit')->block()->name('public.submit');
