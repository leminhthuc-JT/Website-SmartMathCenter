<?php
namespace App\Repositories;

use Illuminate\Support\Facades\Http;

class Wide
{
    private function url($p): string
    {
        return rtrim(env('CASSANDRA_URL', 'http://adapter:8001'), '/') . $p;
    }

    public function get($p): array
    {
        $r = Http::timeout(10)->get($this->url($p));
        $r->throw();
        return $r->json() ?? [];
    }

    public function post($p, $d): array
    {
        $r = Http::timeout(30)->post($this->url($p), $d);
        $r->throw();
        return $r->json() ?? [];
    }

    public function ping(): bool
    {
        return (bool) ($this->get('/health')['ok'] ?? false);
    }

    public function gradesOfClass($classId): array
    {
        return $this->get('/grades/class/' . rawurlencode($classId));
    }

    public function gradesOfStudent($studentId): array
    {
        return $this->get('/grades/student/' . rawurlencode($studentId));
    }

    public function gradesOfStudents(array $studentIds, $classId = null): array
    {
        $out = [];
        foreach ($studentIds as $id) {
            foreach ($this->gradesOfStudent($id) as $row) {
                if ($classId === null || ($row['ma_lop'] ?? null) === $classId) {
                    $out[$id][$row['ma_lop']] = $row;
                }
            }
        }
        return $out;
    }

    public function attendanceOfClass($classId, $day): array
    {
        return $this->get('/attendance/' . rawurlencode($classId) . '/' . rawurlencode($day));
    }

    public function attendanceOfStudent($studentId): array
    {
        return $this->get('/attendance/student/' . rawurlencode($studentId));
    }

    public function attendanceOfSession($maBuoi): array
    {
        return $this->get('/attendance/session/' . rawurlencode($maBuoi));
    }

    public function attendanceOfStudents(array $studentIds, $classId = null): array
    {
        $out = [];
        foreach ($studentIds as $id) {
            foreach ($this->attendanceOfStudent($id) as $row) {
                if ($classId === null || ($row['ma_lop'] ?? null) === $classId) {
                    $out[$id][] = $row;
                }
            }
        }
        return $out;
    }

    public function saveAttendance(array $rows): array
    {
        return $this->post('/attendance/bulk', $rows);
    }

    public function saveGrades(array $rows): array
    {
        return $this->post('/grades/bulk', $rows);
    }

    public function repair(): array
    {
        return $this->post('/repair', []);
    }
}

