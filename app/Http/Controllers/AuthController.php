<?php

namespace App\Http\Controllers;

use App\Services\FixedAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(FixedAdminService $fixedAdminService): View|RedirectResponse
    {
        $fixedAdminService->ensureFixedAdmin();

        if (Auth::check()) {
            $user = Auth::user();

            return redirect()->route($user->isAdmin() ? 'admin.dashboard' : 'lobby');
        }

        return view('auth.login');
    }

    public function login(Request $request, FixedAdminService $fixedAdminService): RedirectResponse
    {
        $fixedAdminService->ensureFixedAdmin();

        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ], [
            'username.required' => 'Vui lòng nhập tên đăng nhập.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
        ]);

        $username = trim($credentials['username']);

        if (! Auth::attempt(['username' => $username, 'password' => $credentials['password']])) {
            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => 'Tên đăng nhập hoặc mật khẩu không đúng.']);
        }

        $user = Auth::user();
        if (! $user || ! $user->isActive()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => 'Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.']);
        }

        $request->session()->regenerate();

        return redirect()->intended(
            route($user->isAdmin() ? 'admin.dashboard' : 'lobby')
        );
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function registerDisabled(): Response
    {
        return response(
            'Tính năng tự đăng ký đã tắt. Tài khoản người chơi do quản trị viên cấp.',
            403
        );
    }
}
