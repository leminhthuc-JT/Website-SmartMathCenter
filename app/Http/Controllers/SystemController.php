<?php
namespace App\Http\Controllers;

use App\Services\Center;
use App\Support\Display;
use Illuminate\Http\Request;

class SystemController extends Controller
{
    /** Đồ thị ego-network vẽ bằng SVG phía server (không cần JS). */
    public function graph(Request $request)
    {
        $center = app(Center::class);
        $q = trim((string) $request->query('q', ''));
        $keys = [];
        if ($q !== '') {
            // Chống rò rỉ dữ liệu: người dùng chỉ được tra cứu chính mình hoặc lớp của mình.
            if (!$center->isAdmin()) {
                $allowed = array_values(array_unique(array_filter(array_merge(
                    array_map('strval', $center->myClassIds()),
                    [(string) $center->myId()]
                ))));
                abort_unless(in_array($q, $allowed, true), 403, 'Bạn không có quyền xem đối tượng này');
            }
            $keys[] = $q;
        } elseif ($center->isAdmin()) {
            $keys = array_map('strval', array_column($center->m->rows('LopHoc', [], ['projection' => ['MaLop' => 1]]), 'MaLop'));
        } else {
            $keys = array_merge($center->myClassIds(), [(string) $center->myId()]);
        }
        $graph = ['nodes' => [], 'edges' => []];
        $error = null;
        try {
            $graph = $center->g->neighbors(array_values(array_unique(array_filter($keys))), 250);
        } catch (\Throwable $e) {
            $error = 'Không tải được dữ liệu mạng lưới: ' . $e->getMessage();
        }
        $nodes = array_slice($graph['nodes'], 0, 60);
        $ids = array_column($nodes, 'id');
        $edges = array_values(array_filter($graph['edges'], fn ($e) => in_array($e['from'], $ids, true) && in_array($e['to'], $ids, true)));
        return view('system.graph', [
            'q' => $q,
            'nodes' => $nodes,
            'edges' => $edges,
            'positions' => $this->layout($nodes),
            'error' => $error,
            'classes' => $center->classes(),
            'students' => $center->isAdmin()
                ? $center->m->rows('HocVien', [], ['sort' => ['MaHV' => 1], 'limit' => 60, 'projection' => ['MaHV' => 1, 'HoTen' => 1]])
                : [],
            'title' => 'Mạng lưới học tập',
        ]);
    }

    private function layout(array $nodes): array
    {
        $total = count($nodes);
        $positions = [];
        if ($total === 0) {
            return [];
        }
        $cx = 430;
        $cy = 290;
        $radius = 230;
        foreach (array_values($nodes) as $index => $node) {
            if ($index === 0) {
                $positions[$node['id']] = ['x' => $cx, 'y' => $cy];
                continue;
            }
            $angle = 2 * M_PI * ($index - 1) / max(1, $total - 1);
            $positions[$node['id']] = [
                'x' => (int) round($cx + $radius * cos($angle)),
                'y' => (int) round($cy + $radius * sin($angle)),
            ];
        }
        return $positions;
    }

    /** Trang kiểm tra các kho dữ liệu + hàng đợi đồng bộ + nhật ký đăng nhập. */
    public function health()
    {
        $center = app(Center::class);
        $checks = [];
        try {
            $counts = [];
            foreach (array_keys(Center::META) as $collection) {
                $counts[$collection] = $center->m->count($collection);
            }
            foreach (['Diem' => 'Diem', 'DiemDanh' => 'DiemDanh', 'LichSuDangNhap' => 'LichSuDangNhap', 'GiaoDichTaiChinh' => 'GiaoDichTaiChinh', 'PhieuThuThang' => 'Phieu thu tháng', 'SyncLog' => 'SyncLog', 'DangKyKhoaHoc' => 'DangKyKhoaHoc', 'YeuCauDoiLich' => 'Yêu cầu đổi ca'] as $label => $collection) {
                $counts[$label] = $center->m->count($collection);
            }
            $checks['mongo'] = ['ok' => true, 'detail' => count($counts) . ' bảng dữ liệu', 'counts' => $counts];
        } catch (\Throwable $e) {
            $checks['mongo'] = ['ok' => false, 'detail' => $e->getMessage()];
        }
        try {
            $checks['redis'] = ['ok' => true, 'detail' => $center->k->dbSize() . ' mục', 'counters' => $center->k->counters()];
        } catch (\Throwable $e) {
            $checks['redis'] = ['ok' => false, 'detail' => $e->getMessage()];
        }
        try {
            $checks['cassandra'] = ['ok' => true, 'detail' => 'dịch vụ sổ học vụ online', 'counts' => $center->w->get('/stats')];
        } catch (\Throwable $e) {
            $checks['cassandra'] = ['ok' => false, 'detail' => mb_substr($e->getMessage(), 0, 160)];
        }
        try {
            $rows = $center->g->query('MATCH (n) RETURN count(n) AS total');
            $total = (int) ($rows[0]['row'][0] ?? 0);
            $rels = $center->g->query('MATCH ()-[r]->() RETURN count(r) AS total');
            $checks['neo4j'] = ['ok' => true, 'detail' => $total . ' điểm · ' . (int) ($rels[0]['row'][0] ?? 0) . ' quan hệ'];
        } catch (\Throwable $e) {
            $checks['neo4j'] = ['ok' => false, 'detail' => mb_substr($e->getMessage(), 0, 160)];
        }
        $syncLogs = [];
        $logins = [];
        try {
            $syncLogs = $center->m->rows('SyncLog', [], ['sort' => ['ThoiGian' => -1], 'limit' => 8]);
            $logins = $center->m->rows('LichSuDangNhap', [], ['sort' => ['ThoiGian' => -1], 'limit' => 10]);
        } catch (\Throwable) {
        }
        return view('system.health', [
            'checks' => $checks,
            'syncLogs' => $syncLogs,
            'logins' => $logins,
            'demo' => $center->m->one('DemoState', ['_id' => 'demo']),
            'title' => 'Tình trạng dữ liệu',
        ]);
    }
}
