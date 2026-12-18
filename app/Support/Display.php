<?php
namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use MongoDB\BSON\UTCDateTime;

/**
 * Chuyển đổi dữ liệu thô (BSON, chuỗi, số) sang dạng hiển thị thống nhất.
 * Mọi view phải đi qua lớp này để tránh in rỗng với UTCDateTime.
 */
class Display
{
    public const WEEKDAYS = [2 => 'Thứ Hai', 3 => 'Thứ Ba', 4 => 'Thứ Tư', 5 => 'Thứ Năm', 6 => 'Thứ Sáu', 7 => 'Thứ Bảy', 8 => 'Chủ Nhật'];
    public const WEEKDAYS_SHORT = [2 => 'T2', 3 => 'T3', 4 => 'T4', 5 => 'T5', 6 => 'T6', 7 => 'T7', 8 => 'CN'];

    public static function toDate($value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof UTCDateTime) {
            return Carbon::instance($value->toDateTime())->setTimezone(config('app.timezone'));
        }
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->setTimezone(config('app.timezone'));
        }
        try {
            return Carbon::parse((string) $value, config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    public static function date($value, string $format = 'd/m/Y'): string
    {
        $date = self::toDate($value);
        return $date ? $date->format($format) : '—';
    }

    public static function datetime($value): string
    {
        return self::date($value, 'd/m/Y H:i');
    }

    public static function time($value): string
    {
        if (!is_string($value) || $value === '') {
            return '—';
        }
        return substr($value, 0, 5);
    }

    public static function money($value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        return number_format((float) $value, 0, ',', '.') . ' ₫';
    }

    public static function number($value, int $decimals = 1): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        return number_format((float) $value, $decimals, ',', '.');
    }

    public static function percent($part, $total, int $decimals = 0): string
    {
        $total = (float) $total;
        if ($total <= 0) {
            return '0%';
        }
        return number_format(((float) $part) * 100 / $total, $decimals, ',', '.') . '%';
    }

    public static function value($value): string
    {
        if ($value instanceof UTCDateTime || $value instanceof DateTimeInterface) {
            return self::date($value);
        }
        if (is_bool($value)) {
            return $value ? 'Có' : 'Không';
        }
        if (is_array($value)) {
            return implode(', ', array_map(fn ($v) => self::value($v), $value));
        }
        if (is_scalar($value)) {
            return (string) $value;
        }
        return '—';
    }

    public static function rank($score): string
    {
        if ($score === null || $score === '') {
            return 'Chưa có điểm';
        }
        $score = (float) $score;
        return match (true) {
            $score >= 9 => 'Xuất sắc',
            $score >= 8 => 'Giỏi',
            $score >= 6.5 => 'Khá',
            $score >= 5 => 'Trung bình',
            default => 'Yếu',
        };
    }

    public static function rankTone($score): string
    {
        if ($score === null || $score === '') {
            return 'muted';
        }
        $score = (float) $score;
        return match (true) {
            $score >= 8 => 'good',
            $score >= 6.5 => 'ok',
            $score >= 5 => 'warn',
            default => 'bad',
        };
    }

    public static function tone($value): string
    {
        $value = mb_strtolower(trim((string) $value));
        return match (true) {
            str_contains($value, 'đang học'), str_contains($value, 'đang làm việc'),
            str_contains($value, 'hoạt động'), str_contains($value, 'sẵn sàng'),
            str_contains($value, 'đang dạy'), str_contains($value, 'thành công'),
            str_contains($value, 'đang tuyển sinh') => 'good',
            str_contains($value, 'chờ'), str_contains($value, 'bảo lưu'),
            str_contains($value, 'tạm'), str_contains($value, 'sắp') => 'warn',
            str_contains($value, 'nghỉ'), str_contains($value, 'khoá'),
            str_contains($value, 'khóa'), str_contains($value, 'huỷ'),
            str_contains($value, 'bảo trì'), str_contains($value, 'thất bại') => 'bad',
            default => 'muted',
        };
    }

    public static function badge($value): string
    {
        $text = self::value($value);
        return '<span class="badge ' . self::tone($text) . '">' . e($text) . '</span>';
    }

    public static function schedule(array $days, $start = null, $end = null): string
    {
        $days = array_values(array_filter(array_map('intval', $days), fn ($d) => isset(self::WEEKDAYS_SHORT[$d])));
        sort($days);
        $labels = array_map(fn ($d) => self::WEEKDAYS_SHORT[$d], $days);
        $text = $labels ? implode(' · ', $labels) : 'Chưa xếp lịch';
        if ($start && $end) {
            $text .= ' · ' . self::time($start) . '–' . self::time($end);
        }
        return $text;
    }

    public static function weekdaysIso(array $days): array
    {
        // 2..7 => Thứ Hai..Thứ Bảy (Carbon 1..6), 8 => Chủ Nhật (Carbon 7)
        return array_map(fn ($d) => $d === 8 ? 7 : max(1, (int) $d - 1), $days);
    }

    public static function weekdayOf(Carbon $date): int
    {
        return $date->dayOfWeekIso === 7 ? 8 : $date->dayOfWeekIso + 1;
    }
}
