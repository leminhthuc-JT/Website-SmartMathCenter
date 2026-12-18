<?php
namespace App\Services;

class Recommendations
{
    public function __construct(private Center $c) {}

    public function forStudent(string $id,array $grades,array $scope): array
    {
        if (!$id || !$grades) {
            return [];
        }
        $m=$this->c->m;
        $taken=$m->distinct('DangKy','MaLop',['MaHV'=>$id,'MaLop'=>['$in'=>$scope],'TrangThai'=>['$ne'=>'Đã huỷ']]);
        $classes=$m->rows('LopHoc',['$or'=>[['MaLop'=>['$in'=>$taken]],['TrangThai'=>'Đang tuyển sinh']]]);
        $courses=array_column($m->rows('KyNang'),null,'MaKyNang');
        $byClass=array_column($classes,'MaKyNang','MaLop');
        $seen=array_intersect_key($byClass,array_flip($taken));
        $seats=$this->c->seatCounts(array_keys($byClass));
        $peers=[];
        try {
            $query='MATCH (h:HocVien {maHV:$id})-[:DANG_KY]->(l:LopHoc)<-[:DANG_KY]-(p:HocVien)
                MATCH (p)-[:DANG_KY]->(:LopHoc)-[:CO_LOP]->(k:KyNang)
                WHERE p <> h AND l.maLop IN $classes
                RETURN l.maLop,k.maKyNang,count(DISTINCT p)';
            foreach ($this->c->g->query($query,['id'=>$id,'classes'=>$taken]) as $result) {
                [$from,$to,$count]=$result['row'];
                $peers[$from][$to]=$count;
            }
        } catch (\Throwable) {
            // Vẫn xét chuyên ngành và điểm nếu đồ thị tạm thời không sẵn sàng.
        }
        $ideas=[];
        foreach ($grades as $g) {
            $from=$g['MaLop'];
            $course=$courses[$seen[$from]??'']??null;
            if (!$course || !isset($g['DiemTongKet'])) {
                continue;
            }
            $weak=$g['DiemTongKet']<6.5;
            foreach ($classes as $cl) {
                $code=$cl['MaKyNang'];
                $target=$courses[$code]??null;
                $left=$cl['SiSoToiDa']-($seats[$cl['MaLop']]??0);
                if ($left<1 || $cl['TrangThai']!=='Đang tuyển sinh' || ($target['TrangThai']??'')!=='Hoạt động' || in_array($code,$seen,true)) {
                    continue;
                }
                $same=!empty($course['ChuyenNganh']) && $course['ChuyenNganh']===($target['ChuyenNganh']??null);
                $n=$peers[$from][$code]??0;
                if (!$same && (!$n || $weak)) {
                    continue;
                }
                $name=$target['TenKyNang'];
                $foundation=preg_match('/cơ bản|nền tảng|ôn tập|bổ trợ/iu',$name);
                if ($weak && preg_match('/nâng cao|chuyên sâu/iu',$name)) {
                    continue;
                }
                $score=($same?10:0)+($weak && $foundation?20:0)+min(9,$n);
                if (($ideas[$code]['score']??-1)>=$score) {
                    continue;
                }
                $reason=$course['TenKyNang'].' · '.$g['DiemTongKet'].'/10. ';
                $reason.=$weak?'Nên củng cố '.$course['ChuyenNganh'].'. ':($same?'Cùng chuyên ngành. ':'');
                $reason.=$n ? $n.' bạn cùng lớp từng đăng ký khóa này.' : '';
                $ideas[$code]=compact('name','reason','score','left')+['class'=>$cl['MaLop']];
            }
        }
        return collect($ideas)->sortByDesc('score')->take(4)->all();
    }
}
