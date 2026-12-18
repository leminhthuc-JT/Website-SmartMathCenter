<?php
namespace App\Http\Controllers;

use App\Services\Center;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PlannerController extends Controller
{
    public function index(Request $r,Center $c)
    {
        $classes=$c->m->rows('LopHoc',['TrangThai'=>['$in'=>['Đang tuyển sinh','Đang học']]]);
        $rows=[];
        if ($r->filled('class')) {
            $d=$r->validate(['class'=>'required|string','date'=>'required|date_format:Y-m-d|after_or_equal:today','weeks'=>'required|integer|between:1,8']);
            $cl=collect($classes)->firstWhere('MaLop',$d['class']) ?? abort(404);
            $plan=fn($save)=>$this->plan($c,$cl,$d['date'],(int)$d['weeks'],$save);
            if ($r->isMethod('post')) {
                $rows=Cache::lock('schedule:plan',120)->block(4,fn()=>$plan(true));
            } else {
                $rows=$plan(false);
            }
        }
        return view('planner',compact('classes','rows')+['title'=>'Xếp lịch tự động']);
    }

    private function plan(Center $c,array $cl,string $start,int $weeks,bool $save): array
    {
        $id=$cl['MaLop'];
        $m=$c->m;
        $skill=$m->one('KyNang',['MaKyNang'=>$cl['MaKyNang']]);
        $major=mb_strtolower(trim($skill['ChuyenNganh']??''));
        $teachers=$m->rows('NhanSu',['LoaiNS'=>'Giáo viên','TrangThai'=>'Đang làm việc']);
        $experienced=$m->distinct('LopHoc','MaGiaoVien',['MaKyNang'=>$cl['MaKyNang']]);
        $teachers=array_filter($teachers,fn($t)=>in_array($t['MaNS'],$experienced,true)
            || ($major!=='' && str_contains(mb_strtolower($t['ChuyenNganh']??''),$major)));
        usort($teachers,fn($a,$b)=>($b['MaNS']===$cl['MaGiaoVien'])<=>($a['MaNS']===$cl['MaGiaoVien']));
        $size=max((int)$cl['SiSoToiDa'],$c->seatCounts([$id])[$id]??0);
        $rooms=$m->rows('PhongHoc',['TrangThai'=>'Sẵn sàng','SucChua'=>['$gte'=>$size]],['sort'=>['SucChua'=>1]]);
        $minutes=fn($time)=>(int)substr($time,0,2)*60+(int)substr($time,3,2);
        $length=$minutes($cl['GioKetThuc'])-$minutes($cl['GioBatDau']);
        $rows=[];
        for ($i=0;$i<$weeks*7;$i++) {
            $day=today()->parse($start)->addDays($i);
            $date=$day->toDateString();
            if (!in_array(Display::weekdayOf($day),array_map('intval',$cl['ThuTrongTuan']),true)
                || $day->lt(Display::toDate($cl['NgayBatDau'])->startOfDay())
                || (!empty($cl['NgayKetThuc']) && $day->gt(Display::toDate($cl['NgayKetThuc'])->endOfDay()))) {
                continue;
            }
            $doc=['MaLop'=>$id,'Ngay'=>$date,'TrangThai'=>'Dự kiến','LoaiBuoi'=>'Thường'];
            if ($m->exists('BuoiHoc',['MaLop'=>$id,'Ngay'=>\App\Repositories\Mongo::date($date)])) {
                $rows[]=[$date,'—','—','—','Đã có buổi'];
                continue;
            }
            $found=false;
            foreach (array_unique([$cl['GioBatDau'],'08:00','10:00','14:00','16:00','18:00','19:30']) as $time) {
                $end=$minutes($time)+$length;
                if ($end>1320 || now()->gte($day->copy()->setTimeFromTimeString($time))) {
                    continue;
                }
                $doc['GioBatDau']=$time;
                $doc['GioKetThuc']=sprintf('%02d:%02d',intdiv($end,60),$end%60);
                foreach ($teachers as $t) {
                    foreach ($rooms as $room) {
                        $doc['MaPhong']=$room['MaPhong'];
                        $doc['MaGiaoVien']=$t['MaNS'];
                        if (!$c->sessionConflicts($doc)) {
                            $found=true;
                            break 3;
                        }
                    }
                }
            }
            if (!$found) {
                $rows[]=[$date,'—','—','—','Không có ca phù hợp'];
                continue;
            }
            $status='Đề xuất';
            if ($save) {
                $doc['MaBuoi']=$c->sessionKey($doc);
                if ($doc['MaGiaoVien']!==$cl['MaGiaoVien']) {
                    $doc['MaGiaoVienGoc']=$cl['MaGiaoVien'];
                    $doc['LoaiBuoi']='Dạy thay';
                }
                $result=$c->save('BuoiHoc',$doc);
                $status=$result['ok']?'Đã xếp':implode(' · ',$result['errors']);
                if ($result['ok']) {
                    $c->notifyUsers([$doc['MaGiaoVien']],'Lịch dạy mới',$id.' · '.$date.' '.$time,'/academic/schedule');
                }
            }
            $rows[]=[$date,$time.' – '.$doc['GioKetThuc'],$t['HoTen'],$room['MaPhong'].' · '.$room['SucChua'].' chỗ',$status];
        }
        return $rows;
    }
}
