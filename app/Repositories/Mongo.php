<?php
namespace App\Repositories;

use MongoDB\BSON\UTCDateTime;

class Mongo
{
    private const TYPES = ['root' => 'array', 'document' => 'array', 'array' => 'array'];
    private const OPTIONS = ['serverSelectionTimeoutMS' => 3000, 'connectTimeoutMS' => 3000];

    public $db;

    public function __construct()
    {
        $this->db = (new \MongoDB\Client(env('MONGO_URI', 'mongodb://mongo:27017'), self::OPTIONS))
            ->selectDatabase(env('MONGO_DATABASE', 'QuanLyTrungTam'));
    }

    public function rows($c, $f = [], $opts = []): array
    {
        return $this->db->$c->find($f, $opts + ['typeMap' => self::TYPES])->toArray();
    }

    public function one($c, $f)
    {
        return $this->rows($c, $f, ['limit' => 1])[0] ?? null;
    }

    public function put($c, $id, $data): void
    {
        $this->db->$c->updateOne(['_id' => (string) $id], ['$set' => $data], ['upsert' => true]);
    }

    public function putMany($c, array $docs): void
    {
        foreach ($docs as $doc) {
            $this->put($c, $doc['_id'] ?? uniqid(), $doc);
        }
    }

    public function count($c, $f = []): int
    {
        return $this->db->$c->countDocuments($f);
    }

    public function exists($c, $f): bool
    {
        return $this->count($c, $f) > 0;
    }

    public function remove($c, $f): int
    {
        return $this->db->$c->deleteMany($f)->getDeletedCount();
    }

    public function distinct($c, $field, $f = []): array
    {
        return $this->db->$c->distinct($field, $f);
    }

    public function agg($c, $pipeline): array
    {
        return $this->db->$c->aggregate($pipeline, ['typeMap' => self::TYPES])->toArray();
    }

    public function sum($c, $field, $f = []): float
    {
        $pipeline = [];
        if ($f) {
            $pipeline[] = ['$match' => $f];
        }
        $pipeline[] = ['$group' => ['_id' => null, 'total' => ['$sum' => '$' . $field]]];
        $row = $this->agg($c, $pipeline)[0] ?? null;
        return (float) ($row['total'] ?? 0);
    }

    public function nextId($c, $field, string $prefix, int $pad = 2): string
    {
        $last = $this->rows($c, [], ['sort' => [$field => -1], 'limit' => 1, 'projection' => [$field => 1]])[0][$field] ?? null;
        $number = $last ? (int) preg_replace('/\D+/', '', (string) $last) : 0;
        return $prefix . str_pad((string) ($number + 1), $pad, '0', STR_PAD_LEFT);
    }

    /** Số thứ tự lớn nhất + 1 của một field kiểu số (chịu được dữ liệu cũ dạng chuỗi). */
    public function nextNumber($c, $field): int
    {
        $convert = ['$convert' => ['input' => '$' . $field, 'to' => 'int', 'onError' => 0, 'onNull' => 0]];
        $rows = $this->agg($c, [['$group' => ['_id' => null, 'max' => ['$max' => $convert]]]]);
        return (int) ($rows[0]['max'] ?? 0) + 1;
    }

    /**
     * Index cho các truy vấn nóng (lọc theo thời gian, hộp thư, lịch dạy).
     * MongoDB createIndex là idempotent: index đã tồn tại thì giữ nguyên.
     *
     * @return string[] danh sách "Collection.index" đã đảm bảo
     */
    public function ensureIndexes(array $definitions): array
    {
        $ensured = [];
        foreach ($definitions as $collection => $indexes) {
            foreach ($indexes as $definition) {
                $options = $definition['options'] ?? [];
                $name = $options['name'] ?? implode('_', array_map(
                    fn ($field, $dir) => $field . '_' . $dir,
                    array_keys($definition['keys']),
                    array_values($definition['keys'])
                ));
                $options['name'] = $name;
                $this->db->$collection->createIndex($definition['keys'], $options);
                $ensured[] = $collection . '.' . $name;
            }
        }
        return $ensured;
    }

    /** Số index hiện có của một collection (dùng cho kiểm tra vận hành). */
    public function indexCount(string $collection): int
    {
        try {
            return iterator_count($this->db->$collection->listIndexes());
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Xoá index lỗi thời còn lại từ bản cũ (idempotent: index vắng mặt thì bỏ qua).
     *
     * @param  array<int, array{0: string, 1: string}>  $targets  cặp [collection, tên index]
     * @return string[] danh sách "Collection.index" đã xoá
     */
    public function dropIndexes(array $targets): array
    {
        $dropped = [];
        foreach ($targets as [$collection, $name]) {
            foreach ($this->db->$collection->listIndexes() as $index) {
                if ($index->getName() === $name) {
                    $this->db->$collection->dropIndex($name);
                    $dropped[] = $collection . '.' . $name;
                    break;
                }
            }
        }
        return $dropped;
    }

    /** Bộ index nền tảng, dùng chung cho seed MongoDB và lệnh center:index. */
    public static function indexDefinitions(): array
    {
        return [
            'BaiNop' => [['keys'=>['task'=>1,'student'=>1]]],
            'ChiPhiLop' => [['keys'=>['month'=>1,'class'=>1]]],
            'HocVien' => [
                ['keys' => ['TrangThai' => 1], 'options' => ['name' => 'hv_status']],
                ['keys' => ['Email' => 1], 'options' => ['name' => 'hv_email']],
                ['keys' => ['NgayBaoLuu' => -1], 'options' => ['name' => 'hv_leave_date']],
            ],
            'NhanSu' => [
                ['keys' => ['LoaiNS' => 1], 'options' => ['name' => 'ns_type']],
                ['keys' => ['TrangThai' => 1], 'options' => ['name' => 'ns_status']],
                ['keys' => ['Email' => 1], 'options' => ['name' => 'ns_email']],
            ],
            'KyNang' => [
                ['keys' => ['TrangThai' => 1], 'options' => ['name' => 'kn_status']],
            ],
            'PhongHoc' => [
                ['keys' => ['TrangThai' => 1], 'options' => ['name' => 'room_status']],
            ],
            'LopHoc' => [
                ['keys' => ['MaGiaoVien' => 1], 'options' => ['name' => 'class_teacher']],
                ['keys' => ['MaKyNang' => 1], 'options' => ['name' => 'class_skill']],
                ['keys' => ['TrangThai' => 1], 'options' => ['name' => 'class_status']],
            ],
            'DangKy' => [
                ['keys' => ['MaLop' => 1, 'TrangThai' => 1], 'options' => ['name' => 'enroll_class_status']],
                ['keys' => ['MaHV' => 1, 'TrangThai' => 1], 'options' => ['name' => 'enroll_student_status']],
            ],
            'DangKyKhoaHoc' => [
                ['keys' => ['MaHV' => 1, 'MaKyNang' => 1, 'TrangThai' => 1], 'options' => ['name' => 'course_reg_student']],
                ['keys' => ['MaKyNang' => 1, 'TrangThai' => 1], 'options' => ['name' => 'course_reg_course_status']],
                ['keys' => ['NgayDangKy' => -1], 'options' => ['name' => 'course_reg_day_desc']],
            ],
            'BuoiHoc' => [
                ['keys' => ['MaLop' => 1, 'Ngay' => -1], 'options' => ['name' => 'session_class_day']],
                ['keys' => ['MaGiaoVien' => 1, 'Ngay' => 1], 'options' => ['name' => 'session_teacher_day']],
                ['keys' => ['TrangThai' => 1, 'Ngay' => 1], 'options' => ['name' => 'session_status_day']],
            ],
            'ThanhToan' => [
                ['keys' => ['NgayDong' => -1], 'options' => ['name' => 'payment_day_desc']],
                ['keys' => ['MaDangKy' => 1], 'options' => ['name' => 'payment_enrollment']],
            ],
            'PhieuThuThang' => [
                ['keys' => ['Thang' => -1, 'TrangThai' => 1], 'options' => ['name' => 'invoice_month_status']],
                ['keys' => ['MaDangKy' => 1, 'Thang' => 1], 'options' => ['name' => 'invoice_enrollment_month']],
                ['keys' => ['MaHV' => 1, 'Thang' => -1], 'options' => ['name' => 'invoice_student_month']],
            ],
            'GiaoDichTaiChinh' => [
                ['keys' => ['LoaiGD' => 1, 'NgayGD' => -1], 'options' => ['name' => 'finance_type_day']],
            ],
            'Diem' => [
                ['keys' => ['MaLop' => 1], 'options' => ['name' => 'grade_class']],
            ],
            'DiemDanh' => [
                ['keys' => ['MaLop' => 1, 'NgayDiemDanh' => -1], 'options' => ['name' => 'attendance_class_day']],
                ['keys' => ['MaBuoi' => 1, 'MaHV' => 1], 'options' => ['name' => 'attendance_session_student']],
            ],
            'TaiKhoan' => [
                ['keys' => ['MaNguoiDung' => 1], 'options' => ['name' => 'account_owner']],
                ['keys' => ['Quyen' => 1, 'TrangThai' => 1], 'options' => ['name' => 'account_role_status']],
            ],
            'LichSuDangNhap' => [
                ['keys' => ['ThoiGian' => -1], 'options' => ['name' => 'login_time_desc']],
            ],
            'LichSuLich' => [
                ['keys' => ['ThoiGian' => -1], 'options' => ['name' => 'schedule_history_time']],
                ['keys' => ['MaLop' => 1, 'ThoiGian' => -1], 'options' => ['name' => 'schedule_history_class']],
            ],
            'ThongBao' => [
                ['keys' => ['MaNguoiDung' => 1, 'TaoLuc' => -1], 'options' => ['name' => 'notify_user_time']],
                ['keys' => ['MaNguoiDung' => 1, 'DaDoc' => 1], 'options' => ['name' => 'notify_user_unread']],
            ],
            'YeuCauDoiLich' => [
                ['keys' => ['TrangThai' => 1, 'TaoLuc' => -1], 'options' => ['name' => 'request_status_time']],
                ['keys' => ['MaGiaoVien' => 1, 'TaoLuc' => -1], 'options' => ['name' => 'request_requester_time']],
                ['keys' => ['MaGiaoVienMoi' => 1, 'TrangThai' => 1], 'options' => ['name' => 'request_target_status']],
                ['keys' => ['MaBuoi' => 1], 'options' => ['name' => 'request_session']],
            ],
            'AuditLog' => [
                ['keys' => ['ThoiGian' => -1], 'options' => ['name' => 'audit_time_desc']],
                ['keys' => ['Collection' => 1, 'ThoiGian' => -1], 'options' => ['name' => 'audit_collection_time']],
                ['keys' => ['NguoiThucHien' => 1, 'ThoiGian' => -1], 'options' => ['name' => 'audit_actor_time']],
                ['keys' => ['HanhDong' => 1], 'options' => ['name' => 'audit_action']],
            ],
            'SyncLog' => [
                ['keys' => ['TrangThai' => 1, 'ThoiGian' => -1], 'options' => ['name' => 'sync_status_time']],
            ],
        ];
    }

    public static function now(): UTCDateTime
    {
        return new UTCDateTime((int) floor(microtime(true) * 1000));
    }

    public static function date($value): ?UTCDateTime
    {
        $date = \App\Support\Display::toDate($value);
        return $date ? new UTCDateTime($date->copy()->startOfDay()->getTimestamp() * 1000) : null;
    }
}

