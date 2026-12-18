<?php
namespace App\Http\Controllers;

use App\Services\Center;
use Illuminate\Http\Request;

/** Tải giảng dạy: bảng giờ/tuần, heatmap, gợi ý giáo viên và khung giờ trống. */
class WorkloadController extends Controller
{
    public function index(Request $request)
    {
        $center = app(Center::class);
        $week = trim((string) $request->query('week', ''));
        $start = $center->weekStart($week !== '' ? $week : null);
        $end = $start->copy()->addDays(6);
        $load = $center->teacherLoad($start->format('Y-m-d'), $end->format('Y-m-d'));
        $skill = trim((string) $request->query('skill', ''));
        $date = trim((string) $request->query('date', now()->addDay()->format('Y-m-d')));
        $from = trim((string) $request->query('start', '18:00'));
        $to = trim((string) $request->query('end', '19:30'));
        $suggestions = null;
        if ($skill !== '') {
            $suggestions = $center->suggestTeachers($skill, $date, $from, $to);
        }
        $slotClass = trim((string) $request->query('slot_class', ''));
        $graphSessions = null;
        try {
            $rows = $center->g->query('MATCH (b:BuoiHoc) RETURN count(b) AS total');
            $graphSessions = (int) ($rows[0]['row'][0] ?? 0);
        } catch (\Throwable) {
        }
        return view('schedule.workload', [
            'load' => $load,
            'week' => $start->format('Y-m-d'),
            'prev' => $start->copy()->subWeek()->format('Y-m-d'),
            'next' => $start->copy()->addWeek()->format('Y-m-d'),
            'today' => now()->startOfWeek()->format('Y-m-d'),
            'skills' => $center->m->rows('KyNang', [], ['sort' => ['MaKyNang' => 1]]),
            'classes' => $center->m->rows('LopHoc', ['TrangThai' => ['$in' => ['Đang tuyển sinh', 'Đang học']]], ['sort' => ['MaLop' => 1]]),
            'skill' => $skill,
            'date' => $date,
            'from' => $from,
            'to' => $to,
            'suggestions' => $suggestions,
            'slotClass' => $slotClass,
            'slots' => $slotClass !== '' ? $center->freeSlots($slotClass) : [],
            'graphSessions' => $graphSessions,
            'title' => 'Tải giảng dạy & gợi ý phân công',
        ]);
    }
}
