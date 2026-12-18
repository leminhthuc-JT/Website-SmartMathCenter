<?php
namespace App\Services;

use App\Repositories\Mongo;

class ClassProfit
{
    public function __construct(private Center $c) {}

    public static function weights(array $sheet): array
    {
        $amounts = [];
        foreach ($sheet['rows'] as $lesson) {
            if ($lesson['income'] > 0) {
                $id = $lesson['MaLop'];
                $amounts[$id] = ($amounts[$id]??0) + $lesson['income'];
            }
        }
        return $amounts;
    }

    public function report(string $month): array
    {
        $m = $this->c->m;
        $from = now()->parse($month.'-01')->startOfMonth();
        $range = ['$gte'=>Mongo::date($from),'$lt'=>Mongo::date($from->copy()->addMonth())];
        $rows = [];
        $unassigned = ['receipts'=>0,'salary'=>0];
        $classes = $m->rows('LopHoc',[],['sort'=>['MaLop'=>1]]);
        $expenses = array_column($m->rows('ChiPhiLop',['month'=>$month]),null,'class');
        foreach ($classes as $cl) {
            $id = $cl['MaLop'];
            $cost = $expenses[$id]??[];
            $rows[$id] = ['name'=>$cl['TenLop'],'receipts'=>0,'salary'=>0,'estimated'=>false,
                'rent'=>$cost['rent']??0,'other'=>$cost['other']??0,'note'=>$cost['note']??'',
                'version'=>$cost['version']??0,'entered'=>isset($expenses[$id])];
        }
        $enrollments = array_column($m->rows('DangKy',[],['projection'=>['MaDangKy'=>1,'MaLop'=>1]]),'MaLop','MaDangKy');
        foreach ($m->rows('ThanhToan',['NgayDong'=>$range]) as $receipt) {
            $class = $enrollments[$receipt['MaDangKy']??'']??'';
            if (isset($rows[$class])) {
                $rows[$class]['receipts'] += $receipt['SoTienDong'];
            } else {
                $unassigned['receipts'] += $receipt['SoTienDong'];
            }
        }
        $payroll = array_column($m->rows('BangLuong',['month'=>$month]),null,'teacher');
        $teachers = array_unique(array_merge(array_keys($payroll),$m->distinct('BuoiHoc','MaGiaoVien',['Ngay'=>$range])));
        foreach ($teachers as $teacher) {
            $pay = $payroll[$teacher]??null;
            $weights = $pay['weights']??self::weights($this->c->timesheet((string)$teacher,$month));
            $total = array_sum($weights);
            $net = $pay['net']??$total;
            if (!$total) {
                $unassigned['salary'] += $net;
                continue;
            }
            $allocated = 0;
            foreach ($weights as $class=>$amount) {
                $part = $class===array_key_last($weights) ? $net-$allocated : round($net*$amount/$total);
                $allocated += $part;
                if (!isset($rows[$class])) {
                    $unassigned['salary'] += $part;
                    continue;
                }
                $rows[$class]['salary'] += $part;
                $rows[$class]['estimated'] = $rows[$class]['estimated'] || !isset($pay['weights']);
            }
        }
        foreach ($rows as &$row) {
            $row['profit'] = $row['receipts']-$row['salary']-$row['rent']-$row['other'];
            $row['margin'] = $row['receipts']>0 ? round(100*$row['profit']/$row['receipts'],1) : null;
        }
        unset($row);
        return compact('rows','unassigned');
    }
}
