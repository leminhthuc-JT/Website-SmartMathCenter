<?php
namespace App\Http\Controllers;

use App\Repositories\Mongo;
use App\Services\Center;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use MongoDB\BSON\Regex;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (session('account')) {
            return redirect('/');
        }
        return view('login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string|max:60',
            'password' => 'required|string|max:100',
        ]);
        $username = trim($data['username']);
        $throttle = 'login:' . mb_strtolower($username) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttle, 5)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($throttle) / 60));
            return back()->withInput()->withErrors(['username' => 'Sai quá nhiều lần. Vui lòng thử lại sau ' . $minutes . ' phút.']);
        }
        $center = app(Center::class);
        try {
            $account = $center->m->one('TaiKhoan', [
                'TenDangNhap' => new Regex('^' . preg_quote($username, '/') . '$', 'i'),
            ]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['username' => 'Không kết nối được cơ sở dữ liệu: ' . $e->getMessage()]);
        }
        if (!$account || !Hash::check($data['password'], (string) ($account['MatKhau'] ?? ''))) {
            RateLimiter::hit($throttle, 900);
            $this->logFailure($center, $username, $request->ip());
            return back()->withInput()->withErrors(['username' => 'Tên đăng nhập hoặc mật khẩu không đúng']);
        }
        if (($account['TrangThai'] ?? '') !== 'Hoạt động') {
            $this->logFailure($center, $username, $request->ip());
            return back()->withInput()->withErrors(['username' => 'Tài khoản đã bị khoá. Liên hệ quản trị viên.']);
        }
        RateLimiter::clear($throttle);
        return $this->finishLogin($request, $center, $account);
    }

    public function google(Request $request)
    {
        if (session('account')) {
            return redirect('/');
        }
        if (!config('google.client_id') || !config('google.secret')) {
            return redirect('/login')->withErrors(['google' => 'Đăng nhập Google chưa được cấu hình.']);
        }
        $state = bin2hex(random_bytes(32));
        $request->session()->put('google_login', ['state' => $state, 'expires' => time() + 600]);
        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => config('google.client_id'),
            'redirect_uri' => config('google.redirect'),
            'response_type' => 'code',
            'scope' => 'openid',
            'prompt' => 'select_account',
            'state' => $state,
        ]));
    }

    public function googleCallback(Request $request)
    {
        $login = $request->session()->pull('google_login');
        $state = $request->query('state');
        $code = $request->query('code');
        if (session('account')) {
            return redirect('/');
        }
        if (!$login || $login['expires'] < time() || !is_string($state)
            || !hash_equals($login['state'], $state) || !is_string($code) || $code === '') {
            return redirect('/login')->withErrors(['google' => 'Phiên đăng nhập Google đã hết hạn hoặc bị hủy.']);
        }
        try {
            $token = Http::asForm()->timeout(10)->withoutRedirecting()
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => config('google.client_id'),
                    'client_secret' => config('google.secret'),
                    'redirect_uri' => config('google.redirect'),
                    'grant_type' => 'authorization_code',
                    'code' => $code,
                ])->throw()->json('access_token');
            if (!is_string($token) || $token === '') {
                throw new \UnexpectedValueException();
            }
            $sub = Http::withToken($token)->timeout(10)->withoutRedirecting()
                ->get('https://openidconnect.googleapis.com/v1/userinfo')->throw()->json('sub');
            if (!is_string($sub) || $sub === '') {
                throw new \UnexpectedValueException();
            }
            $admins = config('google.admins');
            $username = is_array($admins) ? ($admins[$sub] ?? null) : null;
            if (!is_string($username) || $username === '') {
                return redirect('/login')->withErrors(['google' =>
                    'Google chỉ dành cho quản trị viên đã liên kết. Mã Google của bạn: ' . $sub]);
            }
            $center = app(Center::class);
            $account = $center->m->one('TaiKhoan', ['TenDangNhap' => $username]);
        } catch (\Throwable) {
            return redirect('/login')->withErrors(['google' => 'Không thể xác thực Google. Vui lòng thử lại sau.']);
        }
        if (($account['Quyen'] ?? '') !== 'Admin' || ($account['TrangThai'] ?? '') !== 'Hoạt động') {
            $this->logFailure($center, $username, $request->ip());
            return redirect('/login')->withErrors(['google' => 'Google chỉ dành cho quản trị viên đang hoạt động.']);
        }
        return $this->finishLogin($request, $center, $account);
    }

    private function finishLogin(Request $request, Center $center, array $account)
    {
        $request->session()->forget('google_login');
        $request->session()->regenerate();
        unset($account['MatKhau']);
        session(['account' => $account]);
        try {
            $center->k->history((string) $account['TenDangNhap'], true, $request->ip());
            $center->k->touchSession((string) $account['TenDangNhap'], $request->session()->getId());
            $center->m->put('LichSuDangNhap', uniqid('LS'), [
                'TenDangNhap' => (string) $account['TenDangNhap'],
                'ThoiGian' => Mongo::now(),
                'TrangThai' => 'Thành công',
                'IP' => $request->ip(),
            ]);
        } catch (\Throwable) {
        }
        return redirect('/')->with('message', 'Xin chào ' . ($account['TenHienThi'] ?? $account['TenDangNhap']));
    }

    public function logout(Request $request)
    {
        $account = session('account', []);
        try {
            app(Center::class)->k->dropSession($account['TenDangNhap'] ?? null, $request->session()->getId());
        } catch (\Throwable) {
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/login')->with('message', 'Đã đăng xuất khỏi hệ thống');
    }

    private function logFailure(Center $center, string $username, string $ip): void
    {
        try {
            $center->k->history($username, false, $ip);
            $center->m->put('LichSuDangNhap', uniqid('LS'), [
                'TenDangNhap' => $username,
                'ThoiGian' => Mongo::now(),
                'TrangThai' => 'Thất bại',
                'IP' => $ip,
            ]);
        } catch (\Throwable) {
        }
    }
}
