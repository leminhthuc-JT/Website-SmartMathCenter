<?php
namespace App\Http\Controllers;

use App\Services\Center;
use Illuminate\Http\Request;

/** Nhật ký kiểm toán toàn hệ thống (chỉ quản trị viên). */
class AuditController extends Controller
{
    public function index(Request $request)
    {
        $center = app(Center::class);
        abort_unless($center->isAdmin(), 403, 'Chỉ quản trị viên xem được nhật ký hệ thống');
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'collection' => (string) $request->query('collection', ''),
            'action' => (string) $request->query('action', ''),
            'actor' => trim((string) $request->query('actor', '')),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
            'page' => max(1, (int) $request->query('page', 1)),
        ];
        return view('system.audit', $center->auditTrail($filters, 25) + [
            'stats' => $center->auditStats(),
            'filters' => $filters,
            'title' => 'Nhật ký kiểm toán',
        ]);
    }
}
