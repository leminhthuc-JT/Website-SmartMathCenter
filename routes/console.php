<?php

use App\Repositories\Mongo;
use App\Services\Center;
use App\Services\Demo;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;

Artisan::command('center:init', function (Center $center, Demo $demo) {
    $hashed = 0;
    foreach ($center->m->rows('TaiKhoan') as $account) {
        $password = (string) ($account['MatKhau'] ?? '');
        if (!password_get_info($password)['algo']) {
            $center->m->put('TaiKhoan', (string) $account['TenDangNhap'], ['MatKhau' => Hash::make($password !== '' ? $password : '123')]);
            $hashed++;
        }
    }
    $this->info('Đã băm lại ' . $hashed . ' mật khẩu dạng plaintext');
    $this->line('Đang chuẩn hoá dữ liệu và đồng bộ Neo4j...');
    $state = $demo->run(false, fn (string $line) => $this->line('  · ' . $line));
    $this->info('Hoàn tất. Học viên: ' . $state['hocVien'] . ' · Lớp: ' . $state['lopHoc'] . ' · Ghi danh: ' . $state['dangKy']);
    $this->call('center:index');
    $this->call('center:repair');
})->purpose('Khởi tạo tài khoản, chuẩn hoá dữ liệu và đồng bộ Neo4j');

Artisan::command('center:demo {--fresh} {--graph-only}', function (Demo $demo, Center $center) {
    if ($this->option('graph-only')) {
        $data = $center->m->rows('DangKy');
        $this->info('Đồng bộ lại toàn bộ đồ thị...');
        $state = $demo->run(false, fn (string $line) => $this->line('  · ' . $line));
        $this->info('Xong: ' . json_encode($state, JSON_UNESCAPED_UNICODE));
        return;
    }
    $this->info('Sinh dữ liệu demo' . ($this->option('fresh') ? ' (xoá dữ liệu demo cũ)' : '') . '...');
    $state = $demo->run((bool) $this->option('fresh'), fn (string $line) => $this->line('  · ' . $line));
    $this->newLine();
    $this->table(['Hạng mục', 'Số lượng'], [
        ['Học viên', $state['hocVien']],
        ['Lớp học', $state['lopHoc']],
        ['Phiếu ghi danh', $state['dangKy']],
        ['Tài khoản', $state['taiKhoan']],
        ['Phiếu thu', $state['thanhToan']],
        ['Điểm danh (mới)', $state['diemDanh']],
        ['Dòng điểm (mới)', $state['diem']],
        ['Batch Neo4j', $state['neo4j']],
    ]);
    $this->info('Mật khẩu demo cho mọi tài khoản mới: 123');
})->purpose('Sinh dữ liệu mẫu phong phú (idempotent, bám theo ngày hiện tại)');

Artisan::command('center:repair', function (Center $center) {
    try {
        $result = $center->w->repair();
        $this->info('Cassandra: đã bổ sung ' . ($result['attendance'] ?? 0) . ' dòng điểm danh và '
            . ($result['grades'] ?? 0) . ' dòng điểm còn thiếu giữa 2 bảng đọc.');
    } catch (\Throwable $e) {
        $this->error('Không sửa được Cassandra: ' . $e->getMessage());
    }
})->purpose('Đồng bộ 2 chiều 2 bảng Cassandra (điểm danh & điểm) khi bị lệch');

Artisan::command('center:retry', function (Center $center) {
    $done = 0;
    foreach ($center->m->rows('SyncLog', ['TrangThai' => 'Thất bại']) as $job) {
        $collection = (string) ($job['Collection'] ?? $job['collection'] ?? '');
        $id = (string) ($job['MaBanGhi'] ?? $job['record'] ?? '');
        if ($collection === '' || !isset(Center::META[$collection])) {
            continue;
        }
        $doc = $center->m->one($collection, [Center::META[$collection]['key'] => $id]);
        if (!$doc) {
            continue;
        }
        if ($center->syncSafe($collection, $doc)) {
            $center->m->remove('SyncLog', ['_id' => $job['_id']]);
            $done++;
        }
    }
    $this->info('Đã đồng bộ lại ' . $done . ' bản ghi lỗi sang Neo4j');
})->purpose('Thử lại các bản ghi đồng bộ Neo4j thất bại');

Artisan::command('center:plan {--weeks=4} {--class=}', function (Center $center) {
    $result = $center->generateSessions((int) $this->option('weeks'), $this->option('class'));
    if (!$result['ok']) {
        $this->error($result['message']);
        return;
    }
    $this->info($result['message']);
    $counts = $center->m->agg('BuoiHoc', [
        ['$group' => ['_id' => '$TrangThai', 'total' => ['$sum' => 1]]],
        ['$sort' => ['total' => -1]],
    ]);
    $this->table(['Trạng thái buổi', 'Số lượng'], array_map(fn ($row) => [$row['_id'], $row['total']], $counts));
    $this->line('Mở /schedule để xem sổ buổi học, /workload để xem tải giảng dạy.');
})->purpose('Sinh buổi học từ lịch cố định (idempotent) và đồng bộ node Neo4j');

Artisan::command('center:index', function (Center $center) {
    $ensured = $center->m->ensureIndexes(Mongo::indexDefinitions());
    // Index của bản cũ (thời còn vai trò trợ giảng) không còn dùng nhưng vẫn nằm trong DB đang chạy.
    $dropped = $center->m->dropIndexes([['LopHoc', 'class_assistant']]);
    $rows = [];
    foreach ($ensured as $name) {
        [$collection, $index] = explode('.', $name, 2);
        $rows[] = [$collection, $index];
    }
    $this->info('Đã đảm bảo ' . count($rows) . ' index cho MongoDB (idempotent).');
    if ($dropped) {
        $this->line('Đã xoá index lỗi thời: ' . implode(', ', $dropped));
    }
    foreach (['AuditLog', 'ThongBao', 'LichSuDangNhap', 'DangKy', 'BuoiHoc'] as $collection) {
        $this->line('  · ' . $collection . ': ' . $center->m->indexCount($collection) . ' index');
    }
    $this->table(['Collection', 'Index'], $rows);
})->purpose('Tạo/cập nhật index MongoDB cho các truy vấn nóng (an toàn khi chạy lại)');

Artisan::command('center:prune {--audit-days=} {--notify-days=} {--login-days=} {--dry-run} {--force}', function (Center $center) {
    $targets = [
        [
            'label' => 'AuditLog',
            'collection' => 'AuditLog',
            'days' => (int) ($this->option('audit-days') ?: config('retention.audit_days', 365)),
            'min' => 30,
            'field' => 'ThoiGian',
        ],
        [
            'label' => 'Thông báo đã đọc',
            'collection' => 'ThongBao',
            'days' => (int) ($this->option('notify-days') ?: config('retention.notification_days', 90)),
            'min' => 7,
            'field' => 'TaoLuc',
            'filter' => ['DaDoc' => true],
        ],
        [
            'label' => 'Lịch sử đăng nhập',
            'collection' => 'LichSuDangNhap',
            'days' => (int) ($this->option('login-days') ?: config('retention.login_days', 365)),
            'min' => 30,
            'field' => 'ThoiGian',
        ],
    ];
    foreach ($targets as $target) {
        if ($target['days'] <= 0) {
            $this->error('Số ngày lưu trữ phải lớn hơn 0: ' . $target['label']);
            return 1;
        }
        if ($target['days'] < $target['min'] && !$this->option('force')) {
            $this->error($target['label'] . ' cần tối thiểu ' . $target['min'] . ' ngày (dùng --force nếu thật sự cần).');
            return 1;
        }
    }
    $dryRun = (bool) $this->option('dry-run');
    $deleted = [];
    foreach ($targets as $target) {
        $cutoff = new \MongoDB\BSON\UTCDateTime(now()->subDays($target['days'])->startOfDay()->getTimestamp() * 1000);
        $filter = ($target['filter'] ?? []) + [$target['field'] => ['$lt' => $cutoff]];
        $count = $center->m->count($target['collection'], $filter);
        if (!$dryRun && $count > 0) {
            $center->m->remove($target['collection'], $filter);
        }
        $deleted[] = [$target['label'], $target['days'], $count];
    }
    $total = array_sum(array_column($deleted, 2));
    $this->table(['Nhóm dữ liệu', 'Giữ lại (ngày)', $dryRun ? 'Sẽ xoá' : 'Đã xoá'], $deleted);
    $this->info(($dryRun ? 'Chạy thử: sẽ xoá ' : 'Đã xoá ') . $total . ' bản ghi quá hạn.');
    if (!$dryRun && $total > 0) {
        $center->writeAudit('Dọn dữ liệu lưu trữ', 'AuditLog', 'center:prune', [], [
            'AuditDays' => $targets[0]['days'],
            'NotificationDays' => $targets[1]['days'],
            'LoginDays' => $targets[2]['days'],
            'DaXoa' => $total,
        ], 'center:prune', 'system');
    }
    return 0;
})->purpose('Xoá audit log, thông báo đã đọc và lịch sử đăng nhập quá hạn lưu trữ');

Artisan::command('center:expire-leaves {--dry-run}', function (Center $center) {
    $result = $center->expireLeaves((bool) $this->option('dry-run'));
    $prefix = $this->option('dry-run') ? 'Chạy thử: sẽ chuyển ' : 'Đã chuyển ';
    $this->info($prefix . $result['expired'] . ' học viên bảo lưu quá 1 năm sang "Đã nghỉ".');
    if ($result['initialized'] > 0) {
        $prefix = $this->option('dry-run') ? 'Sẽ neo ngày bắt đầu cho ' : 'Đã neo ngày bắt đầu cho ';
        $this->line($prefix . $result['initialized'] . ' hồ sơ bảo lưu cũ thiếu NgayBaoLuu.');
    }
    if (!empty($result['ids'])) {
        $this->line('Mã học viên: ' . implode(', ', $result['ids']));
    }
})->purpose('Tự động chuyển học viên bảo lưu quá 1 năm sang trạng thái Đã nghỉ');

Artisan::command('center:check', function (Center $center) {
    $rows = [];
    try {
        foreach (['HocVien', 'NhanSu', 'KyNang', 'PhongHoc', 'LopHoc', 'BuoiHoc', 'DangKy', 'ThanhToan', 'PhieuThuThang', 'TaiKhoan', 'Diem', 'DiemDanh', 'LichSuLich', 'ThongBao', 'GiaoDichTaiChinh', 'SyncLog', 'AuditLog'] as $collection) {
            $rows[] = ['MongoDB', $collection, $center->m->count($collection)];
        }
        $this->info('MongoDB: OK');
    } catch (\Throwable $e) {
        $this->error('MongoDB: ' . $e->getMessage());
    }
    try {
        $counters = $center->k->counters();
        $rows[] = ['Redis', 'cache hit/miss', $counters['hit'] . '/' . $counters['miss']];
        $rows[] = ['Redis', 'session đang mở', $counters['sessions']];
        $this->info('Redis: OK');
    } catch (\Throwable $e) {
        $this->error('Redis: ' . $e->getMessage());
    }
    try {
        foreach ($center->w->get('/stats') as $table => $count) {
            $rows[] = ['Cassandra', $table, $count];
        }
        $this->info('Cassandra: OK');
    } catch (\Throwable $e) {
        $this->error('Cassandra: ' . $e->getMessage());
    }
    try {
        $nodes = $center->g->query('MATCH (n) RETURN count(n) AS total');
        $rels = $center->g->query('MATCH ()-[r]->() RETURN count(r) AS total');
        $rows[] = ['Neo4j', 'node', (int) ($nodes[0]['row'][0] ?? 0)];
        $rows[] = ['Neo4j', 'quan hệ', (int) ($rels[0]['row'][0] ?? 0)];
        $this->info('Neo4j: OK');
    } catch (\Throwable $e) {
        $this->error('Neo4j: ' . $e->getMessage());
    }
    $this->table(['Hệ CSDL', 'Đối tượng', 'Số lượng'], $rows);
})->purpose('Kiểm tra kết nối và số liệu trên cả 4 hệ CSDL');

// Vận hành định kỳ: container scheduler chạy `php artisan schedule:work`.
Schedule::command('center:prune')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('center:index')->weeklyOn(1, '02:15')->withoutOverlapping();
Schedule::call(fn()=>app(\App\Services\LeaveStart::class)->run())->name('apply-leaves')->everyFiveMinutes()->withoutOverlapping();
Schedule::call(fn()=>file_put_contents(storage_path('jobs/create.job'),'create'))->name('backup-mongo')->dailyAt('03:15');
Schedule::command('center:expire-leaves')->dailyAt('01:15')->withoutOverlapping();
