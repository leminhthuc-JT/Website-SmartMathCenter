<?php
namespace App\Support;

use Illuminate\Support\Str;

/**
 * Sinh payload QR chuyển khoản theo chuẩn EMVCo mà NAPAS/VietQR dùng,
 * để ứng dụng ngân hàng Việt Nam quét được trực tiếp.
 *
 * Cấu trúc: TLV (tag 2 số + độ dài 2 số + giá trị) và CRC16-CCITT ở tag 63.
 */
class VietQr
{
    /** Chuỗi payload hoàn chỉnh; trả '' khi thiếu BIN/số tài khoản. */
    public static function payload(string $bankBin, string $account, float $amount, string $content = ''): string
    {
        $bankBin = preg_replace('/\D+/', '', $bankBin) ?? '';
        $account = preg_replace('/\s+/', '', $account) ?? '';
        if ($bankBin === '' || $account === '') {
            return '';
        }
        $content = self::content($content);
        $merchant = self::tlv('00', 'A000000727')
            . self::tlv('01', self::tlv('00', $bankBin) . self::tlv('01', $account))
            . self::tlv('02', 'QRIBFTTA');
        $payload = self::tlv('00', '01')
            . self::tlv('01', '12')
            . self::tlv('38', $merchant)
            . self::tlv('53', '704')
            . ($amount > 0 ? self::tlv('54', (string) (int) round($amount)) : '')
            . self::tlv('58', 'VN')
            . ($content !== '' ? self::tlv('62', self::tlv('08', $content)) : '')
            . '6304';
        return $payload . self::crc16($payload);
    }

    /** Nội dung chuyển khoản: bỏ dấu tiếng Việt, chỉ giữ A-Z 0-9 và vài dấu an toàn. */
    public static function content(string $text): string
    {
        $text = Str::ascii($text);
        $text = strtoupper(preg_replace('/[^A-Za-z0-9 .\-\/]+/', ' ', $text) ?? '');
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        return mb_substr($text, 0, 50);
    }

    private static function tlv(string $id, string $value): string
    {
        return $id . str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT) . $value;
    }

    /** CRC16-CCITT (poly 0x1021, init 0xFFFF), in hoa 4 ký tự hex. */
    private static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        $length = strlen($data);
        for ($i = 0; $i < $length; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }
        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
