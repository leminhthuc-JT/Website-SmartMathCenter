<?php
namespace App\Repositories;

use Illuminate\Support\Facades\Http;

class Graph
{
    private function url($p): string
    {
        return rtrim(env('NEO4J_URL', 'http://neo4j:7474'), '/') . $p;
    }

    public function query($q, $p = []): array
    {
        $r = Http::withBasicAuth('neo4j', env('NEO4J_PASSWORD', 'mathcenter-demo'))
            ->timeout(15)
            ->post($this->url('/db/neo4j/tx/commit'), ['statements' => [['statement' => $q, 'parameters' => (object) $p]]]);
        $r->throw();
        $body = $r->json();
        if (!empty($body['errors'])) {
            throw new \RuntimeException($body['errors'][0]['message'] ?? 'Neo4j error');
        }
        return $body['results'][0]['data'] ?? [];
    }

    /** Trả về nodes/edges đã chuẩn hoá để vẽ đồ thị. */
    public function neighbors(array $keys, int $limit = 200): array
    {
        if (!$keys) {
            return ['nodes' => [], 'edges' => []];
        }
        $data = $this->query(
            'MATCH (a)-[r]->(b)
             WHERE NOT a:BuoiHoc AND NOT b:BuoiHoc
               AND (coalesce(a.maHV,a.maLop,a.maNS,a.maKyNang,a.maPhong) IN $keys
                OR coalesce(b.maHV,b.maLop,b.maNS,b.maKyNang,b.maPhong) IN $keys)
             RETURN coalesce(a.maHV,a.maLop,a.maNS,a.maKyNang,a.maPhong) AS a,
                    labels(a) AS al, coalesce(a.hoTen,a.tenLop,a.tenKyNang,a.tenPhong,a.maKyNang,a.maLop,a.maNS,a.maPhong) AS an,
                    type(r) AS rt,
                    coalesce(b.maHV,b.maLop,b.maNS,b.maKyNang,b.maPhong) AS b,
                    labels(b) AS bl, coalesce(b.hoTen,b.tenLop,b.tenKyNang,b.tenPhong,b.maKyNang,b.maLop,b.maNS,b.maPhong) AS bn
             LIMIT $limit',
            ['keys' => array_values($keys), 'limit' => $limit]
        );
        $nodes = [];
        $edges = [];
        foreach ($data as $row) {
            [$a, $al, $an, $rt, $b, $bl, $bn] = $row['row'];
            if (!$a || !$b) {
                continue;
            }
            $nodes[$a] = ['id' => $a, 'label' => $an ?? $a, 'type' => $al[0] ?? 'Node'];
            $nodes[$b] = ['id' => $b, 'label' => $bn ?? $b, 'type' => $bl[0] ?? 'Node'];
            $edges[$a . '|' . $rt . '|' . $b] = ['from' => $a, 'to' => $b, 'type' => $rt];
        }
        return ['nodes' => array_values($nodes), 'edges' => array_values($edges)];
    }
}

