<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\LobbyController;
use App\Http\Controllers\TienLenController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (! Auth::check()) {
        return redirect()->route('login');
    }

    return redirect()->route(Auth::user()->isAdmin() ? 'admin.dashboard' : 'lobby');
})->name('home');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/register', [AuthController::class, 'registerDisabled'])->name('register');

// Legacy URL redirects for backward compatibility
Route::redirect('/auth/login.php', '/login');
Route::redirect('/auth/register.php', '/register');
Route::redirect('/lobby.php', '/lobby');
Route::redirect('/admin/dashboard.php', '/admin');
Route::redirect('/games/tien_len/index.php', '/games/tien-len');

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/lobby', [LobbyController::class, 'index'])->name('lobby');

    Route::prefix('/games/tien-len')->name('tien_len.')->group(function () {
        Route::get('/', [TienLenController::class, 'index'])->name('index');
        Route::post('/leave', [TienLenController::class, 'leave'])->name('leave');
        Route::get('/{room}/state', [TienLenController::class, 'state'])->name('state');
        Route::post('/{room}/action', [TienLenController::class, 'action'])->name('action');
    });

    Route::middleware('admin')->prefix('/admin')->name('admin.')->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::post('/users', [AdminDashboardController::class, 'createUser'])->name('users.store');
        Route::post('/users/{target}/status', [AdminDashboardController::class, 'updateUserStatus'])->name('users.status');
        Route::post('/users/{target}/coins', [AdminDashboardController::class, 'adjustUserCoins'])->name('users.coins');
        Route::post('/rooms', [AdminDashboardController::class, 'createRoom'])->name('rooms.store');
        Route::post('/rooms/{room}/close', [AdminDashboardController::class, 'closeRoom'])->name('rooms.close');
    });
});
