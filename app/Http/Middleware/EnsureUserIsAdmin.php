<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next, ?string $permission = null): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(403, 'Bạn không có quyền truy cập.');
        }

        if ($permission === 'super') {
            if (! $user->isAdmin()) {
                abort(403, 'Chỉ quản trị viên chính mới có quyền phân quyền.');
            }

            return $next($request);
        }

        if ($permission !== null) {
            if (! $user->hasPermission($permission)) {
                abort(403, 'Bạn không có quyền thực hiện chức năng này.');
            }

            return $next($request);
        }

        if (! $user->hasAnyAdminPermission()) {
            abort(403, 'Bạn không có quyền truy cập.');
        }

        return $next($request);
    }
}
