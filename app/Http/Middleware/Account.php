<?php
namespace App\Http\Middleware;

class Account
{
    /** Kiểm tra phiên đăng nhập còn hiệu lực và tài khoản chưa bị khoá. */
    public function handle($request, \Closure $next)
    {
        $account = session('account');
        if (!$account || empty($account['TenDangNhap'])) {
            return redirect('/login');
        }
        try {
            $fresh = app(\App\Repositories\Mongo::class)->one('TaiKhoan', ['TenDangNhap' => $account['TenDangNhap']]);
        } catch (\Throwable $e) {
            return response()->view('errors.db', ['message' => 'Không kết nối được MongoDB: ' . $e->getMessage()], 503);
        }
        if (!$fresh || ($fresh['TrangThai'] ?? '') !== 'Hoạt động') {
            session()->forget('account');
            return redirect('/login')->withErrors(['username' => 'Tài khoản đã bị khoá hoặc không còn tồn tại']);
        }
        unset($fresh['MatKhau']);
        session(['account' => $fresh]);
        return $next($request);
    }
}

