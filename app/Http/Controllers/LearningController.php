<?php
namespace App\Http\Controllers;

use App\Services\Center;
use App\Repositories\Mongo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class LearningController extends Controller
{
    public function __construct(private Center $c) {}

    public function work()
    {
        $c=$this->c;
        $teacher=$c->role()==='GiaoVien';
        $classes=$c->m->rows('LopHoc',['MaLop'=>['$in'=>$c->myClassIds()]]);
        $tasks=$c->m->rows('BaiTap',['class'=>['$in'=>array_column($classes,'MaLop')]],['sort'=>['due'=>-1]]);
        $filter=['task'=>['$in'=>array_column($tasks,'_id')]];
        if (!$teacher) {
            $filter['student']=$c->myId();
        }
        $answers=collect($c->m->rows('BaiNop',$filter,['projection'=>['binary'=>0]]))->groupBy('task');
        return view('work',compact('tasks','classes','teacher','answers')+['title'=>'Bài tập']);
    }

    public function assign(Request $r)
    {
        $d=$r->validate(['class'=>'required|string','title'=>'required|string|max:150','body'=>'required|string|max:8000',
            'due'=>'required|date_format:Y-m-d\TH:i|after:now']);
        $c=$this->c;
        abort_unless(in_array($d['class'],$c->myClassIds(),true),403);
        $c->m->put('BaiTap',(string)Str::uuid(),$d+['teacher'=>$c->myId()]);
        $students=$c->m->distinct('DangKy','MaHV',['MaLop'=>$d['class'],'TrangThai'=>'Đang học']);
        $c->notifyUsers($students,'Bài tập mới',$d['title'].' · '.$d['due'],'/work');
        return back()->with('message','Đã giao bài.');
    }

    public function submit(Request $r,string $id)
    {
        $d=$r->validate([
            'answer'=>'nullable|string|max:30000',
            'attachment'=>'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'remove'=>'nullable|boolean',
        ]);
        $c=$this->c;
        $task=$c->m->one('BaiTap',['_id'=>$id]) ?? abort(404);
        abort_unless($c->m->exists('DangKy',['MaLop'=>$task['class'],'MaHV'=>$c->myId(),'TrangThai'=>'Đang học']),403);
        $key=$id.'|'.$c->myId();
        $changes=['answer'=>$d['answer']??''];
        if ($file=$r->file('attachment')) {
            $mime=$file->getMimeType();
            $ext=['image/jpeg'=>'jpg','image/png'=>'png','application/pdf'=>'pdf'][$mime]??null;
            if (!$ext || ($ext!=='pdf' && !@getimagesize($file->getRealPath()))
                || ($ext==='pdf' && !str_starts_with($file->getContent(),'%PDF-'))) {
                throw ValidationException::withMessages(['attachment'=>'Chỉ nhận ảnh JPG, PNG hoặc PDF hợp lệ.']);
            }
            $changes+=['binary'=>new \MongoDB\BSON\Binary($file->getContent(),0),'ext'=>$ext,'size'=>$file->getSize()];
        } elseif ($r->boolean('remove')) {
            $changes+=['binary'=>null,'ext'=>null,'size'=>0];
        }
        Cache::lock('answer:'.$key,15)->block(3,function () use ($c,$key,$id,$changes,$task) {
            $hasFile=array_key_exists('ext',$changes) ? $changes['ext'] : $c->m->exists('BaiNop',['_id'=>$key,'ext'=>['$ne'=>null]]);
            if (!$hasFile && trim($changes['answer'])==='') {
                throw ValidationException::withMessages(['answer'=>'Nhập lời giải hoặc đính kèm một tệp.']);
            }
            if (now()->gte(now()->parse($task['due'])) || $c->m->exists('BaiNop',['_id'=>$key,'score'=>['$exists'=>true]])) {
                throw ValidationException::withMessages(['answer'=>'Bài đã được chấm hoặc hết hạn.']);
            }
            $c->m->put('BaiNop',$key,$changes+['task'=>$id,'student'=>$c->myId(),'at'=>Mongo::now(),'version'=>(string)Str::uuid()]);
        });
        return back()->with('message','Đã lưu bài nộp.');
    }

    public function download(string $task,string $student)
    {
        $c=$this->c;
        $work=$c->m->one('BaiTap',['_id'=>$task]) ?? abort(404);
        abort_unless(($c->role()==='HocVien' && $student===$c->myId()) ||
            ($c->role()==='GiaoVien' && in_array($work['class'],$c->myClassIds(),true)),403);
        $a=$c->m->one('BaiNop',['task'=>$task,'student'=>$student]);
        abort_unless(isset($a['binary']) && in_array($a['ext'],['pdf','jpg','png'],true),404);
        return response($a['binary']->getData(),200,[
            'Content-Type'=>'application/octet-stream','Content-Disposition'=>'attachment; filename="bai-nop.'.$a['ext'].'"',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff',
        ]);
    }

    public function grade(Request $r)
    {
        $d=$r->validate(['key'=>'required|string','version'=>'required|uuid','score'=>'required|numeric|between:0,10','feedback'=>'required|string|max:3000']);
        $c=$this->c;
        $answer=$c->m->rows('BaiNop',['_id'=>$d['key']],['projection'=>['binary'=>0],'limit'=>1])[0] ?? abort(404);
        $task=$c->m->one('BaiTap',['_id'=>$answer['task']]) ?? abort(404);
        abort_unless(in_array($task['class'],$c->myClassIds(),true),403);
        Cache::lock('answer:'.$d['key'],10)->block(3,function () use ($c,$d) {
            $result=$c->m->db->BaiNop->updateOne(['_id'=>$d['key'],'version'=>$d['version']],
                ['$set'=>['score'=>(float)$d['score'],'feedback'=>$d['feedback'],'graded'=>Mongo::now(),'grader'=>$c->myId(),'version'=>(string)Str::uuid()]]);
            if (!$result->getMatchedCount()) {
                throw ValidationException::withMessages(['key'=>'Bài đã thay đổi. Hãy đọc lại bài mới.']);
            }
        });
        $c->notifyUsers([$answer['student']],'Đã chấm bài',$task['title'],'/work');
        return back()->with('message','Đã gửi điểm và phản hồi.');
    }

    public function progress(Request $r)
    {
        $c=$this->c;
        $classes=$c->myClassIds();
        $scope=['MaLop'=>['$in'=>$classes]];
        if ($c->role()==='HocVien') {
            $scope['MaHV']=$c->myId();
        }
        $students=$c->m->rows('HocVien',['MaHV'=>['$in'=>$c->m->distinct('DangKy','MaHV',$scope)]],['sort'=>['MaHV'=>1]]);
        $id=$r->string('student',$students[0]['MaHV']??'')->toString();
        abort_if($id!=='' && !in_array($id,array_column($students,'MaHV'),true),403);
        $scope['MaHV']=$id;
        $grades=$c->m->rows('Diem',$scope);
        $months=[];
        foreach ($c->m->rows('DiemThang',$scope,['sort'=>['Thang'=>1]]) as $g) {
            $months[$g['MaLop']][$g['Thang']]=$g['Diem'];
        }
        $topics=[];
        $tasks=array_column($c->m->rows('BaiTap',['class'=>['$in'=>$classes]]),null,'_id');
        foreach ($c->m->rows('BaiNop',['student'=>$id,'task'=>['$in'=>array_keys($tasks)],'score'=>['$lt'=>6.5]],['sort'=>['graded'=>-1],'projection'=>['binary'=>0]]) as $answer) {
            $task=$tasks[$answer['task']];
            $topics[]=$task['class'].' · '.$task['title'].' ('.$answer['score'].'/10) — '.$answer['feedback'];
        }
        $ideas=app(\App\Services\Recommendations::class)->forStudent($id,$grades,$classes);
        return view('progress',compact('students','id','grades','months','ideas','topics')+['title'=>'Tiến bộ và gợi ý khóa học']);
    }
}
