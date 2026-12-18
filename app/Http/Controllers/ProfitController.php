<?php
namespace App\Http\Controllers;

use App\Services\Center;
use App\Services\ClassProfit;
use App\Repositories\Mongo;
use Illuminate\Http\Request;

class ProfitController extends Controller
{
    public function index(Request $r,ClassProfit $report)
    {
        $month = $r->validate(['month'=>'sometimes|date_format:Y-m'])['month']??now()->format('Y-m');
        return view('profit',$report->report($month)+['title'=>'Lợi nhuận từng lớp','month'=>$month]);
    }

    public function save(Request $r,Center $c)
    {
        $d = $r->validate(['class'=>'required|string','month'=>'required|date_format:Y-m',
            'rent'=>'required|integer|between:0,9999999999','other'=>'required|integer|between:0,9999999999',
            'note'=>'nullable|string|max:500','version'=>'required|integer|min:0']);
        abort_unless($c->m->exists('LopHoc',['MaLop'=>$d['class']]),404);
        $id = $d['month'].'|'.$d['class'];
        $before = $c->m->one('ChiPhiLop',['_id'=>$id]);
        $expected = (int)$d['version'];
        $d['version'] = $expected+1;
        $d['rent'] = (int)$d['rent'];
        $d['other'] = (int)$d['other'];
        $d['by'] = $c->myId();
        $d['at'] = Mongo::now();
        $table = $c->m->db->ChiPhiLop;
        if ($expected===0) {
            $saved = $table->updateOne(['_id'=>$id],['$setOnInsert'=>$d],['upsert'=>true])->getUpsertedCount();
        } else {
            $saved = $table->updateOne(['_id'=>$id,'version'=>$expected],['$set'=>$d])->getMatchedCount();
        }
        if (!$saved) {
            return back()->with('error','Chi phí đã thay đổi. Kiểm tra lại số liệu.');
        }
        $c->writeAudit('Cập nhật chi phí lớp','ChiPhiLop',$id,$before??[],$d);
        return redirect('/profit?month='.$d['month'])->with('message','Đã cập nhật chi phí lớp '.$d['class']);
    }
}
