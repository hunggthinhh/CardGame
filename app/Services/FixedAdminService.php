<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class FixedAdminService
{
    public function fixedAdminUsername(): string
    {
        $username = strtolower(trim((string) config('cardgame.admin_username', 'admin')));

        if (! preg_match('/^[a-zA-Z0-9_]{4,40}$/', $username)) {
            return 'admin';
        }

        return $username;
    }

    public function ensureFixedAdmin(): User
    {
        $username = $this->fixedAdminUsername();
        $password = (string) config('cardgame.admin_password', 'Admin@CardGame2026!');

        $admin = User::query()->where('username', $username)->first();

        if (! $admin) {
            $admin = User::query()->create([
                'username' => $username,
                'password_hash' => Hash::make($password),
                'display_name' => 'Quản trị viên',
                'coins' => 1000000,
                'role' => 'admin',
                'status' => 'active',
            ]);
        } else {
            $updates = [
                'display_name' => 'Quản trị viên',
                'role' => 'admin',
                'status' => 'active',
            ];

            if (! Hash::check($password, (string) $admin->password_hash)) {
                $updates['password_hash'] = Hash::make($password);
            }

            $admin->update($updates);
        }

        User::query()
            ->where('role', 'admin')
            ->where('username', '!=', $username)
            ->update(['role' => 'user']);

        return $admin->fresh();
    }
}
