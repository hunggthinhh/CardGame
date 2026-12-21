<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CaoToController;
use App\Http\Controllers\CoinDepositRequestController;
use App\Http\Controllers\CoinWithdrawalRequestController;
use App\Http\Controllers\LobbyController;
use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (! Auth::check()) {
        return redirect()->route('login');
    }

    $user = Auth::user();

    return redirect()->route($user->isAdmin() ? 'admin.home' : 'lobby');
})->name('home');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/register', [AuthController::class, 'registerDisabled'])->name('register');

// Legacy URL redirects
Route::redirect('/auth/login.php', '/login');
Route::redirect('/auth/register.php', '/register');
Route::redirect('/lobby.php', '/lobby');
Route::redirect('/admin/dashboard.php', '/admin');
Route::redirect('/games/tien_len/index.php', '/games/cao-to');
Route::redirect('/games/tien-len', '/games/cao-to');

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/lobby', [LobbyController::class, 'index'])->name('lobby');
    Route::get('/lobby/rooms', [LobbyController::class, 'rooms'])->name('lobby.rooms');
    Route::post('/lobby/rooms', [LobbyController::class, 'createRoom'])->name('lobby.rooms.store');
    Route::get('/notifications/coins', [NotificationController::class, 'coins'])->name('notifications.coins');
    Route::post('/notifications/coins/read', [NotificationController::class, 'markCoinsRead'])->name('notifications.coins.read');
    Route::post('/coin-deposit-requests', [CoinDepositRequestController::class, 'store'])
        ->name('coin-deposit-requests.store');
    Route::post('/coin-withdrawal-requests', [CoinWithdrawalRequestController::class, 'store'])
        ->name('coin-withdrawal-requests.store');

    Route::prefix('/games/cao-to')->name('cao_to.')->group(function () {
        Route::get('/', [CaoToController::class, 'index'])->name('index');
        Route::post('/leave', [CaoToController::class, 'leave'])->name('leave');
        Route::get('/{room}/state', [CaoToController::class, 'state'])->name('state');
        Route::post('/{room}/action', [CaoToController::class, 'action'])->name('action');
    });

    Route::middleware('admin')->prefix('/admin')->name('admin.')->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('home');
        Route::get('/manage', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/overview', [AdminDashboardController::class, 'overview'])
            ->middleware('admin:manage_players')
            ->name('overview');
        Route::get('/coins/export', [AdminDashboardController::class, 'exportCoinTransactions'])
            ->middleware('admin:manage_players')
            ->name('coins.export');
        Route::get('/deposit-requests', [CoinDepositRequestController::class, 'index'])
            ->middleware('admin:manage_players')
            ->name('deposit-requests');
        Route::post('/deposit-requests/{depositRequest}/approve', [CoinDepositRequestController::class, 'approve'])
            ->middleware('admin:manage_players')
            ->name('deposit-requests.approve');
        Route::post('/deposit-requests/{depositRequest}/reject', [CoinDepositRequestController::class, 'reject'])
            ->middleware('admin:manage_players')
            ->name('deposit-requests.reject');
        Route::get('/withdrawal-requests', [CoinWithdrawalRequestController::class, 'index'])
            ->middleware('admin:manage_players')
            ->name('withdrawal-requests');
        Route::post('/withdrawal-requests/{withdrawalRequest}/approve', [CoinWithdrawalRequestController::class, 'approve'])
            ->middleware('admin:manage_players')
            ->name('withdrawal-requests.approve');
        Route::post('/withdrawal-requests/{withdrawalRequest}/reject', [CoinWithdrawalRequestController::class, 'reject'])
            ->middleware('admin:manage_players')
            ->name('withdrawal-requests.reject');
        Route::get('/users/{target}/coins/history', [AdminDashboardController::class, 'userCoinHistory'])
            ->middleware('admin:manage_players')
            ->name('users.coins.history');
        Route::post('/users', [AdminDashboardController::class, 'createUser'])
            ->middleware('admin:create_user')
            ->name('users.store');
        Route::post('/users/{target}/status', [AdminDashboardController::class, 'updateUserStatus'])
            ->middleware('admin:manage_players')
            ->name('users.status');
        Route::post('/users/{target}/coins', [AdminDashboardController::class, 'adjustUserCoins'])
            ->middleware('admin:manage_players')
            ->name('users.coins');
        Route::post('/users/{target}/password', [AdminDashboardController::class, 'updateUserPassword'])
            ->middleware('admin:manage_players')
            ->name('users.password');
        Route::post('/users/{target}/delete', [AdminDashboardController::class, 'deleteUser'])
            ->middleware('admin:manage_players')
            ->name('users.delete');
        Route::post('/users/{target}/permissions', [AdminDashboardController::class, 'updatePermissions'])
            ->middleware('admin:super')
            ->name('users.permissions');
        Route::post('/rooms', [AdminDashboardController::class, 'createRoom'])
            ->middleware('admin:create_room')
            ->name('rooms.store');
        Route::post('/rooms/{room}/close', [AdminDashboardController::class, 'closeRoom'])
            ->middleware('admin:manage_rooms')
            ->name('rooms.close');
        Route::post('/rooms/{room}/reopen', [AdminDashboardController::class, 'reopenRoom'])
            ->middleware('admin:manage_rooms')
            ->name('rooms.reopen');
        Route::post('/rooms/{room}/delete', [AdminDashboardController::class, 'deleteRoom'])
            ->middleware('admin:manage_rooms')
            ->name('rooms.delete');
    });
});
