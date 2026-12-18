<?php
namespace App\Http\Controllers;

use App\Repositories\Mongo;
use App\Services\Center;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkflowController extends Controller
{
    public function __construct(private Center $c) {}

    private function check(bool $ok, string $message): void
    {
        if (!$ok) {
            throw ValidationException::withMessages(['form'=>$message]);
        }
    }

    public function leaves()
    {
        $admin = $this->c->isAdmin();
        $rows = $this->c->m->rows('DonBaoLuu', $admin ? [] : ['MaHV'=>$this->c->myId()], ['sort'=>['sent'=>-1]]);
        return view('leaves', compact('admin','rows') + ['title'=>'Đơn bảo lưu']);
    }

    public function requestLeave(Request $r)
    {
        $data = $r->validate(['reason'=>'required|string|max:1500','start'=>'required|date_format:Y-m-d|after_or_equal:today',
            'end'=>'required|date_format:Y-m-d|after:start']);
        $c = $this->c;
        $id = $c->myId();
        $this->check($c->m->exists('HocVien',['MaHV'=>$id,'TrangThai'=>'Đang học']), 'Chỉ học viên đang học được gửi đơn.');
        $this->check(\Illuminate\Support\Carbon::parse($data['end'])->lte(\Illuminate\Support\Carbon::parse($data['start'])->addYearNoOverflow()),'Thời gian bảo lưu tối đa một năm.');
        Cache::lock('leave:'.$id,15)->block(3,function () use ($c,$id,$data) {
            $this->check(!$c->m->exists('DonBaoLuu',['MaHV'=>$id,'status'=>['$in'=>['Chờ duyệt','Đã duyệt']]]),'Bạn đã có đơn đang xử lý.');
            $c->m->put('DonBaoLuu',(string)Str::uuid(),$data+['sent'=>Mongo::now(),'MaHV'=>$id,'status'=>'Chờ duyệt']);
        });
        $c->notifyUsers($c->adminUserIds(),'Đơn bảo lưu mới',$id.' · '.$data['start'].' → '.$data['end'],'/leaves');
        return back()->with('message','Đã gửi đơn bảo lưu.');
    }

    public function decide(Request $r, string $id)
    {
        $data = $r->validate(['decision'=>'required|in:yes,no','note'=>'nullable|string|max:500|required_if:decision,no']);
        $c = $this->c;
        $status = $data['decision']==='yes' ? 'Đã duyệt' : 'Từ chối';
        $row = $c->m->one('DonBaoLuu',['_id'=>$id]) ?? abort(404);
        $this->check($status==='Từ chối' || $row['end']>=today()->toDateString(),'Thời gian dự kiến đã qua.');
        $after = ['status'=>$status,'note'=>$data['note']??'','admin'=>$c->myId()];
        $result = $c->m->db->DonBaoLuu->updateOne(['_id'=>$id,'status'=>'Chờ duyệt'],['$set'=>$after]);
        $this->check($result->getModifiedCount()===1,'Đơn đã được xử lý.');
        $c->writeAudit($status,'DonBaoLuu',$id,[],$after);
        app(\App\Services\LeaveStart::class)->run($id);
        $c->notifyUsers([$row['MaHV']],'Đơn bảo lưu',$status.' · '.$after['note'],'/leaves');
        return back()->with('message',$status);
    }

    public function transfers(Request $r)
    {
        $c = $this->c;
        if ($r->isMethod('get')) {
            $rows = $c->m->rows('PhieuThuThang',['ChoXacNhanQR'=>true,'TrangThai'=>['$ne'=>'Đã thanh toán']],['sort'=>['BaoLuc'=>1]]);
            return view('transfers',compact('rows')+['title'=>'Đối soát chuyển khoản']);
        }
        $data = $r->validate(['id'=>'required|string','amount'=>'required|numeric|min:0','action'=>'required|in:accept,reject',
            'reason'=>'nullable|string|max:500|required_if:action,reject']);
        return Cache::lock('finance:review',60)->block(4,function () use ($c,$data) {
            $filter = ['Id'=>$data['id'],'ChoXacNhanQR'=>true,'TrangThai'=>['$ne'=>'Đã thanh toán']];
            $row = $c->m->one('PhieuThuThang',$filter);
            $this->check((bool)$row,'Phiếu đã được xử lý.');
            if ($data['action']==='accept') {
                $result = $c->confirmQrPayment($row['MaDangKy'],$row['Id'],(float)$data['amount']);
                $this->check($result['ok'],$result['message']);
                $message = 'Đã ghi nhận thanh toán.';
            } else {
                $message = 'Từ chối chuyển khoản '.$row['Id'].' · '.$data['reason'];
                $c->m->db->PhieuThuThang->updateOne($filter,['$set'=>['ChoXacNhanQR'=>false]]);
                $c->notifyUsers([$row['MaHV']],'Đối soát học phí',$message,'/finance');
            }
            $c->writeAudit('Đối soát','PhieuThuThang',$row['Id'],[],$data);
            return back()->with('message',$message);
        });
    }

    public function payroll(Request $r)
    {
        $d = $r->validate(['teacher'=>'required|string','month'=>'required|date_format:Y-m',
            'bonus'=>'required|integer|between:0,999999999','extra'=>'required|integer|between:0,999999999',
            'deduct'=>'required|integer|between:0,999999999','base'=>'required|numeric|min:0','note'=>'nullable|string|max:500']);
        $c = $this->c;
        $this->check($c->m->exists('NhanSu',['MaNS'=>$d['teacher'],'LoaiNS'=>'Giáo viên']),'Giáo viên không hợp lệ.');
        $this->check($d['month']<=now()->format('Y-m'),'Chưa thể chốt tháng tương lai.');
        $sheet = $c->timesheet($d['teacher'],$d['month']);
        $base = $sheet['stats']['income'];
        $net = $base+$d['bonus']+$d['extra']-$d['deduct'];
        $this->check($base==(float)$d['base'] && $net>=0,'Kiểm tra lại bảng công hoặc mức khấu trừ.');
        $id = $d['teacher'].'|'.$d['month'];
        $doc = $d+['weights'=>\App\Services\ClassProfit::weights($sheet),'net'=>$net,'stats'=>$sheet['stats'],'admin'=>$c->myId(),'at'=>Mongo::now()];
        $result = $c->m->db->BangLuong->updateOne(['_id'=>$id],['$setOnInsert'=>$doc],['upsert'=>true]);
        $this->check($result->getUpsertedCount()===1,'Tháng này đã chốt lương.');
        $c->writeAudit('Chốt lương','BangLuong',$id,[],$doc);
        $c->notifyUsers([$d['teacher']],'Đã chốt lương',$d['month'],'/timesheet?month='.$d['month']);
        return back()->with('message','Đã chốt lương.');
    }
}
