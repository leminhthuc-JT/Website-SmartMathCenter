<?php
namespace App\Repositories;

use Illuminate\Support\Facades\Redis;

class Keys
{
    private const PREFIX = 'mathcenter:';

    public function get($k)
    {
        return Redis::get(self::PREFIX . $k);
    }

    public function set($k, $v, $ttl = 0): void
    {
        $ttl > 0 ? Redis::setex(self::PREFIX . $k, $ttl, $v) : Redis::set(self::PREFIX . $k, $v);
    }

    public function forget($k): void
    {
        Redis::del(self::PREFIX . $k);
    }

    /** Ghi lịch sử đăng nhập vào Redis và tăng bộ đếm theo ngày. */
    public function history($username, $ok, $ip = ''): void
    {
        $key = self::PREFIX . 'login:history:' . $username . ':' . date('YmdHis') . ':' . substr(md5(uniqid('', true)), 0, 6);
        Redis::command('HSET', [$key, 'tenDangNhap', $username, 'thoiGian', now()->toDateTimeString(), 'trangThai', $ok ? 'Thành công' : 'Thất bại', 'ip', $ip]);
        Redis::expire($key, 2592000);
        $counter = 'login:' . ($ok ? 'ok' : 'fail') . ':' . now()->format('Ymd');
        Redis::incr(self::PREFIX . $counter);
        Redis::expire(self::PREFIX . $counter, 2592000);
    }

    public function sessionKey($username, $sessionId): string
    {
        return 'session:' . $username . ':' . $sessionId;
    }

    public function touchSession($username, $sessionId): void
    {
        $this->set($this->sessionKey($username, $sessionId), json_encode(['dangNhap' => now()->toDateTimeString(), 'ip' => request()->ip()]), 259200);
    }

    public function dropSession($username, $sessionId): void
    {
        if ($username) {
            $this->forget($this->sessionKey($username, $sessionId));
        }
    }

    public function sessionCount(): int
    {
        try {
            return count(Redis::keys(self::PREFIX . 'session:*'));
        } catch (\Throwable) {
            return 0;
        }
    }

    public function cacheCount(): int
    {
        try {
            return count(Redis::keys(self::PREFIX . 'cache:*'));
        } catch (\Throwable) {
            return 0;
        }
    }

    public function cacheHit($key)
    {
        Redis::incr(self::PREFIX . 'stat:cacheHit');
        return $this->get($key);
    }

    public function cacheMiss($key, $value, $ttl = 300): void
    {
        Redis::incr(self::PREFIX . 'stat:cacheMiss');
        $this->set($key, $value, $ttl);
    }

    public function counters(): array
    {
        $today = now()->format('Ymd');
        return [
            'hit' => (int) (Redis::get(self::PREFIX . 'stat:cacheHit') ?? 0),
            'miss' => (int) (Redis::get(self::PREFIX . 'stat:cacheMiss') ?? 0),
            'loginOk' => (int) (Redis::get(self::PREFIX . 'login:ok:' . $today) ?? 0),
            'loginFail' => (int) (Redis::get(self::PREFIX . 'login:fail:' . $today) ?? 0),
            'sessions' => $this->sessionCount(),
            'cached' => $this->cacheCount(),
        ];
    }

    public function dbSize(): int
    {
        try {
            return (int) Redis::dbSize();
        } catch (\Throwable) {
            return 0;
        }
    }
}

