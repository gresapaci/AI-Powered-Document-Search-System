<?php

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
    Route::view('/dashboard', 'app')->name('dashboard');

    Route::get('/auth/user', function (Request $request) {
        return response()->json(
            $request->user()->only(['id', 'name', 'email'])
        );
    });
});
