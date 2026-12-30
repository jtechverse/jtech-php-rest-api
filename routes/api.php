<?php

use App\Controllers\V1\AuthController;
use App\Controllers\V1\UserController;
use Jtech\Http\Response;
use Jtech\Http\Route;

/*
 * Daftar endpoint:
 *   GET    /                        status server
 *   GET    /api/v1/health           health check
 *   POST   /api/v1/auth/register    daftar user baru (throttled)
 *   POST   /api/v1/auth/login       login, dapat Bearer token (throttled)
 *   GET    /api/v1/auth/me          profil user login      [auth]
 *   POST|DELETE /api/v1/auth/logout logout (token dimatikan) [auth]
 *   GET    /api/v1/users            daftar user (paginate) [auth]
 *   POST   /api/v1/users            buat user              [auth]
 *   GET    /api/v1/users/{user}     detail user            [auth]
 *   PUT|PATCH /api/v1/users/{user}  ubah user              [auth]
 *   DELETE /api/v1/users/{user}     hapus user             [auth][role:admin]
 */

Route::get('/', function () {
    return Response::success([
        'name' => 'Jtech PHP REST API',
        'version' => 'v1',
    ], 'Server up');
})->name('home');

Route::group(['prefix' => 'api/v1'], function () {
    Route::get('/health', function () {
        return Response::success([
            'status' => 'ok',
            'timestamp' => date('c'),
        ]);
    })->name('health');

    Route::post('/auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:5,1')
        ->name('auth.register');
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('auth.login');

    Route::group(['middleware' => ['auth']], function () {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::match(['POST', 'DELETE'], '/auth/logout', [AuthController::class, 'logout'])
            ->name('auth.logout');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::match(['PUT', 'PATCH'], '/users/{user}', [UserController::class, 'update'])
            ->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])
            ->middleware('role:admin')
            ->name('users.destroy');
    });
});
