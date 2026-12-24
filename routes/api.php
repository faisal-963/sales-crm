<?php

use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\CompanyImportController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\DealController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\QuoteController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SetupController;
use App\Http\Controllers\Api\TargetController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// Everything below needs a valid token of an active user. Lists only return records the user may see
// (the visibleTo() scopes); routes for a single record check the same rule through the "access" gate.
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/users/assignable', [UserController::class, 'assignable']);
    Route::middleware('can:manage-users')->controller(UserController::class)->group(function () {
        Route::get('/users', 'index');
        Route::post('/users', 'store');
        Route::patch('/users/{user}', 'update');
        Route::delete('/users/{user}', 'destroy');
    });

    // How the CRM is set up: everyone reads it, admins change it.
    Route::controller(SetupController::class)->prefix('setup')->group(function () {
        Route::get('/', 'show');

        Route::middleware('can:customize')->group(function () {
            Route::get('/details', 'details');
            Route::put('/{kind}/order', 'reorder')->whereIn('kind', ['stages', 'choices', 'fields']);
            Route::post('/stages', 'storeStage');
            Route::put('/stages/{stage}', 'updateStage');
            Route::delete('/stages/{stage}', 'destroyStage');
            Route::post('/choices', 'storeChoice');
            Route::put('/choices/{choice}', 'updateChoice');
            Route::delete('/choices/{choice}', 'destroyChoice');
            Route::post('/fields', 'storeField');
            Route::put('/fields/{field}', 'updateField');
            Route::delete('/fields/{field}', 'destroyField');
            Route::put('/business', 'business');
            Route::post('/templates/{template}', 'template');
        });
    });

    // The price list: everyone picks from it, admins change it.
    Route::controller(ProductController::class)->prefix('products')->group(function () {
        Route::get('/', 'index');

        Route::middleware('can:customize')->group(function () {
            Route::post('/', 'store');
            Route::put('/{product}', 'update');
            Route::delete('/{product}', 'destroy');
        });
    });

    Route::controller(CompanyController::class)->prefix('companies')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::post('/import/preview', [CompanyImportController::class, 'preview']);
        Route::post('/import', [CompanyImportController::class, 'store']);
        Route::get('/{company}', 'show')->can('access', 'company');
        Route::put('/{company}', 'update')->can('access', 'company');
        Route::delete('/{company}', 'destroy')->can('access', 'company');
    });

    Route::controller(ContactController::class)->prefix('contacts')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::put('/{contact}', 'update')->can('access', 'contact');
        Route::delete('/{contact}', 'destroy')->can('access', 'contact');
    });

    Route::controller(DealController::class)->prefix('deals')->group(function () {
        Route::get('/', 'index');
        Route::get('/board', 'board');
        Route::post('/', 'store');
        Route::get('/{deal}', 'show')->can('access', 'deal');
        Route::put('/{deal}', 'update')->can('access', 'deal');
        Route::post('/{deal}/move', 'move')->can('access', 'deal');
        Route::delete('/{deal}', 'destroy')->can('access', 'deal');
    });

    Route::controller(ActivityController::class)->prefix('activities')->group(function () {
        Route::get('/', 'index');
        Route::get('/counts', 'counts');
        Route::post('/', 'store');
        Route::put('/{activity}', 'update')->can('access', 'activity');
        Route::post('/{activity}/complete', 'complete')->can('access', 'activity');
        Route::post('/{activity}/reopen', 'reopen')->can('access', 'activity');
        Route::delete('/{activity}', 'destroy')->can('access', 'activity');
    });

    Route::controller(QuoteController::class)->prefix('quotes')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');

        Route::middleware('can:access,quote')->group(function () {
            Route::get('/{quote}', 'show');
            Route::put('/{quote}', 'update');
            Route::delete('/{quote}', 'destroy');
            Route::get('/{quote}/pdf', 'pdf');
            Route::post('/{quote}/submit', 'submit');
            Route::post('/{quote}/approve', 'approve')->can('approve', 'quote');
            Route::post('/{quote}/reject', 'reject')->can('approve', 'quote');
            Route::post('/{quote}/send', 'send');
            Route::post('/{quote}/accept', 'accept');
            Route::post('/{quote}/decline', 'decline');
        });
    });

    Route::get('/targets', [TargetController::class, 'index']);
    Route::put('/targets', [TargetController::class, 'update'])->middleware('can:view-team');

    Route::controller(ReportController::class)->prefix('reports')->group(function () {
        Route::get('/dashboard', 'dashboard');
        Route::get('/team', 'team')->middleware('can:view-team');
        Route::get('/forecast', 'forecast');
        Route::get('/losses', 'losses');
        Route::get('/stage-times', 'stageTimes');
        Route::get('/best', 'best');
    });
});
