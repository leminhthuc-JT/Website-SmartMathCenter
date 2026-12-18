<?php
namespace App\Http\Middleware;

class Role
{
    /** Chặn truy cập theo quyền: Role::class.':Admin' hoặc ':Admin,GiaoVien'. */
    public function handle($request, \Closure $next, string ...$roles)
    {
        $role = session('account.Quyen');
        if (!$role) {
            return redirect('/login');
        }
        if ($roles && !in_array($role, $roles, true)) {
            abort(403, 'Bạn không có quyền truy cập chức năng này.');
        }
        return $next($request);
    }
}
