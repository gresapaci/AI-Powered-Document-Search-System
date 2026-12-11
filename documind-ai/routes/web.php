<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\SearchController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect('/dashboard')
        : redirect('/login');
});

Route::middleware('guest')->group(function () {
    Route::view('/login', 'app')->name('login');
    Route::view('/register', 'app')->name('register');
});

Route::middleware('auth')->group(function () {

    Route::prefix('organizations/{organization}')
        ->group(function () {

            Route::post('/search', [
                SearchController::class, 'search',
            ])->middleware('throttle:20,1');

            Route::post('/ask', [
                SearchController::class, 'ask',
            ])->middleware('throttle:5,1');

            Route::post(
                '/ask-stream',
                [SearchController::class, 'askStream']
            )->middleware('throttle:5,1');

            Route::get('/search-history', [
                SearchController::class, 'history',
            ]);

            Route::get(
                '/analytics',
                [AnalyticsController::class, 'index']
            );
        });

    Route::view('/dashboard', 'app')->name('dashboard');

    Route::get('/auth/user', function (Request $request) {
        return response()->json(
            $request->user()->only(['id', 'name', 'email'])
        );
    });

    Route::prefix('organizations')->group(function () {

        Route::get('/', [
            OrganizationController::class, 'index',
        ]);

        Route::post('/', [
            OrganizationController::class, 'store',
        ]);

        Route::get('/{organization}', [
            OrganizationController::class, 'show',
        ]);

        Route::patch('/{organization}', [
            OrganizationController::class, 'update',
        ]);

        Route::delete('/{organization}', [
            OrganizationController::class, 'destroy',
        ]);

        Route::get('/{organization}/members', [
            OrganizationController::class, 'members',
        ]);

        Route::post('/{organization}/members', [
            OrganizationController::class, 'addMember',
        ]);

        Route::patch('/{organization}/members/{user}', [
            OrganizationController::class, 'updateRole',
        ]);
    });

    Route::prefix('organizations/{organization}/documents')
        ->group(function () {

            Route::get('/', [
                DocumentController::class, 'index',
            ]);

            Route::post('/', [
                DocumentController::class, 'store',
            ]);

            Route::get('/{document}', [
                DocumentController::class, 'show',
            ]);

            Route::get('/{document}/download', [
                DocumentController::class, 'download',
            ]);

            Route::delete('/{document}', [
                DocumentController::class, 'destroy',
            ]);
        });
});
