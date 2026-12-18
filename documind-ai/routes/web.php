<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\DocumentActionsController;
use App\Http\Controllers\DocumentCollectionController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EmbeddingRecoveryController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\PlatformFeedbackController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\UserPreferencesController;
use App\Http\Controllers\WorkspaceLogoController;
use App\Http\Controllers\WorkspaceStatsController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Public landing page for visitors; signed-in users go straight to the app.
Route::get('/', function () {
    return auth()->check()
        ? redirect('/dashboard')
        : view('landing');
});

// Public feedback submission (guests and signed-in users). CSRF-protected,
// rate limited and honeypot/duplicate filtered in the controller.
Route::post('/feedback', [FeedbackController::class, 'store'])
    ->middleware('throttle:feedback');

// Machine-to-machine call: no session, cookies or CSRF token. Protected by a
// long secret (EMBEDDING_RESUME_TOKEN); disabled when that is not set.
Route::post('/internal/embeddings/resume', EmbeddingRecoveryController::class)
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->middleware('throttle:20,1');

Route::middleware('guest')->group(function () {
    Route::view('/login', 'app')->name('login');
    Route::view('/register', 'app')->name('register');
});

Route::middleware('auth')->group(function () {

    Route::prefix('organizations/{organization}')
        ->group(function () {

            Route::get('/stats', [
                WorkspaceStatsController::class, 'index',
            ]);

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

    // Platform administrator feedback inbox (policy-gated, not workspace roles).
    Route::get('/platform/feedback', [PlatformFeedbackController::class, 'index']);
    Route::patch('/platform/feedback/{feedback}', [PlatformFeedbackController::class, 'update'])
        ->middleware('throttle:60,1');

    Route::get('/auth/user', function (Request $request) {

        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'profile_photo_url' => $user->profilePhotoUrl(),
            'is_platform_admin' => $user->isPlatformAdmin(),
        ]);
    });

    Route::get('/user/preferences', [
        UserPreferencesController::class, 'show',
    ]);

    Route::patch('/user/preferences', [
        UserPreferencesController::class, 'update',
    ])->middleware('throttle:30,1');

    Route::post('/user/profile-photo', [
        ProfilePhotoController::class, 'store',
    ])->middleware('throttle:10,1');

    Route::delete('/user/profile-photo', [
        ProfilePhotoController::class, 'destroy',
    ])->middleware('throttle:10,1');

    Route::get('/users/{user}/profile-photo', [
        ProfilePhotoController::class, 'show',
    ])->name('profile-photo.show');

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

        Route::post('/{organization}/logo', [
            WorkspaceLogoController::class, 'store',
        ])->middleware('throttle:10,1');

        Route::get('/{organization}/logo', [
            WorkspaceLogoController::class, 'show',
        ])->name('workspace-logo.show');

        Route::delete('/{organization}/logo', [
            WorkspaceLogoController::class, 'destroy',
        ])->middleware('throttle:10,1');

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

        Route::delete('/{organization}/members/{user}', [
            OrganizationController::class, 'removeMember',
        ]);
    });

    Route::prefix('organizations/{organization}/documents')
        ->group(function () {

            Route::get('/', [DocumentController::class, 'index']);
            Route::post('/', [DocumentController::class, 'store']);
            Route::post('/bulk', [DocumentActionsController::class, 'bulk'])
                ->middleware('throttle:20,1');
            Route::get('/{document}', [DocumentController::class, 'show']);
            Route::patch('/{document}', [DocumentController::class, 'update']);
            Route::get('/{document}/download', [DocumentController::class, 'download']);
            Route::get('/{document}/preview', [DocumentActionsController::class, 'preview']);
            Route::post('/{document}/reprocess', [DocumentActionsController::class, 'reprocess'])
                ->middleware('throttle:20,1');
            Route::patch('/{document}/organize', [DocumentCollectionController::class, 'organize']);
            Route::delete('/{document}', [DocumentController::class, 'destroy']);
        });

    Route::prefix('organizations/{organization}/collections')
        ->group(function () {

            Route::get('/', [DocumentCollectionController::class, 'index']);
            Route::post('/', [DocumentCollectionController::class, 'store']);
            Route::patch('/{collection}', [DocumentCollectionController::class, 'update']);
            Route::delete('/{collection}', [DocumentCollectionController::class, 'destroy']);
        });
});

require __DIR__.'/advanced.php';
