<?php
namespace App\Http\Controllers;

use App\Services\Center;
use Illuminate\Http\Request;

/** Xuất dữ liệu CSV theo phạm vi quyền (UTF-8 kèm BOM để Excel mở đúng tiếng Việt). */
class ExportController extends Controller
{
    private const TYPES = ['students', 'classes', 'enrollments', 'tuition', 'attendance', 'grades', 'schedule', 'audit'];

    public function download(Request $request, string $type)
    {
        abort_unless(in_array($type, self::TYPES, true), 404, 'Loại dữ liệu không tồn tại');
        $center = app(Center::class);
        if ($type === 'audit') {
            abort_unless($center->isAdmin(), 403, 'Chỉ quản trị viên được xuất nhật ký hệ thống');
        }
        if ($type === 'tuition' && $center->role() === 'GiaoVien') {
            abort(403, 'Giáo viên không truy cập dữ liệu học phí');
        }
        try {
            $export = $center->exportRows($type, [
                'q' => trim((string) $request->query('q', '')),
                'class' => trim((string) $request->query('class', '')),
                'status' => trim((string) $request->query('status', '')),
                'debt' => $request->boolean('debt'),
                'from' => (string) $request->query('from', ''),
                'to' => (string) $request->query('to', ''),
                'collection' => trim((string) $request->query('collection', '')),
                'action' => trim((string) $request->query('action', '')),
                'actor' => trim((string) $request->query('actor', '')),
            ]);
        } catch (\InvalidArgumentException $e) {
            abort(404, $e->getMessage());
        }

        return response()->streamDownload(function () use ($export) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $export['headers'], ',', '"', '');
            foreach ($export['rows'] as $row) {
                fputcsv($out, array_map(fn ($value) => $this->csvValue($value), $row), ',', '"', '');
            }
            fclose($out);
        }, $export['filename'], [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    /** Vô hiệu hoá công thức Excel (CSV injection) nhưng giữ nguyên số. */
    private function csvValue($value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        $text = (string) $value;
        return preg_match('/^[=+\-@\t\r]/', $text) ? "'" . $text : $text;
    }
}
