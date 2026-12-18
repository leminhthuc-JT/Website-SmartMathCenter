<?php
use App\Services\Center;
use App\Repositories\Mongo;
use App\Http\Controllers\{LearningController,WorkflowController,ReportController,PlannerController,TimesheetController,BackupController};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['session.driver'=>'array','session.encrypt'=>false,'cache.default'=>'array','cache.stores.array'=>['driver'=>'array']]);
Http::fake(['*'=>Http::response(['results'=>[['data'=>[]]]])]);
view()->share('errors',new Illuminate\Support\ViewErrorBag);
function checkResult($value,$name) {
    if (!$value) throw new RuntimeException($name);
    echo "PASS $name\n";
}
function userRole($role,$id) {
    session(['account'=>['Quyen'=>$role,'MaNguoiDung'=>$id,'TenDangNhap'=>$id,'TenHienThi'=>$id]]);
}
function req($data=[],$method='POST') {
    $r=Request::create('/test',$method,$data);
    $r->setLaravelSession(session()->driver());
    app()->instance('request',$r);
    return $r;
}
function renderTest($view) {
    $html=$view->render();
    checkResult(str_contains($html,'live-content') && !str_contains($html,'@php('),$view->name());
}
$c=app(Center::class);
$m=$c->m;
$db=(new MongoDB\Client(env('MONGO_URI','mongodb://mongo:27017')))->selectDatabase('mc_test_'.bin2hex(random_bytes(8)));
$m->db=$db;
try {
    $day=today()->addDay();
    $m->put('HocVien','TESTHV',['MaHV'=>'TESTHV','HoTen'=>'Học viên','TrangThai'=>'Đang học']);
    $m->put('NhanSu','TESTGV',['MaNS'=>'TESTGV','HoTen'=>'Giáo viên','LoaiNS'=>'Giáo viên','TrangThai'=>'Đang làm việc','ThuLaoBuoi'=>100000]);
    $m->put('PhongHoc','P01',['MaPhong'=>'P01','SucChua'=>30,'TrangThai'=>'Sẵn sàng']);
    $m->put('KyNang','KN01',['MaKyNang'=>'KN01','TenKyNang'=>'Toán','ChuyenNganh'=>'Toán','TrangThai'=>'Hoạt động']);
    $m->put('LopHoc','LH01',['MaLop'=>'LH01','MaGiaoVien'=>'TESTGV','MaKyNang'=>'KN01','TenLop'=>'Toán','TrangThai'=>'Đang học',
        'SiSoToiDa'=>15,'GioBatDau'=>'08:00','GioKetThuc'=>'09:30','NgayBatDau'=>Mongo::date(today()),'ThuTrongTuan'=>[\App\Support\Display::weekdayOf($day)]]);
    $m->put('DangKy','DK01',['MaDangKy'=>'DK01','MaHV'=>'TESTHV','MaLop'=>'LH01','TrangThai'=>'Đang học','HocPhiLop'=>200000]);
    $m->put('Diem','LH01|TESTHV',['MaHV'=>'TESTHV','MaLop'=>'LH01','DiemTongKet'=>7.5,'Diem15p1'=>7,'Diem15p2'=>8]);
    $m->put('PhieuThuThang','PT01',['Id'=>'PT01','MaHV'=>'TESTHV','MaDangKy'=>'DK01','Thang'=>now()->format('Y-m'),'SoTien'=>100000,'TrangThai'=>'Chưa thanh toán']);
    $w=app(WorkflowController::class);
    $l=app(LearningController::class);
    $report=app(ReportController::class);
    userRole('HocVien','TESTHV');
    foreach (['/profit','/planner','/transfers','/backups','/payroll','/work/grade'] as $uri) {
        $route=app('router')->getRoutes()->match(Request::create($uri,'POST'));
        $roles=collect($route->gatherMiddleware())->first(fn($mw)=>str_starts_with($mw,\App\Http\Middleware\Role::class.':'));
        $allowed=explode(',',explode(':',$roles)[1]);
        try {
            (new \App\Http\Middleware\Role)->handle(req(),fn()=>null,...$allowed);
            throw new Exception('Role bypass '.$uri);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            checkResult($e->getStatusCode()===403,'blocked '.$uri);
        }
    }
    userRole('GiaoVien','TESTGV');
    $m->put('KyNang','KN02',['MaKyNang'=>'KN02','TenKyNang'=>'Ôn tập toán','ChuyenNganh'=>'Toán','TrangThai'=>'Hoạt động']);
    $m->put('LopHoc','LH02',['MaLop'=>'LH02','MaKyNang'=>'KN02','TenLop'=>'Ôn tập','TrangThai'=>'Đang tuyển sinh','SiSoToiDa'=>10]);
    $scores=['diem_15p1'=>8,'diem_15p2'=>6,'diem_giua_ky'=>7,'diem_cuoi_ky'=>7];
    foreach ([now()->startOfMonth()->subMonth(),now()->startOfMonth()] as $stamp) {
        \Illuminate\Support\Carbon::setTestNow($stamp);
        $c->saveGrades('LH01',['TESTHV'=>$scores]);
        $scores['diem_cuoi_ky']=9;
    }
    \Illuminate\Support\Carbon::setTestNow();
    checkResult($m->count('DiemThang')===2,'two months');
    $l->assign(req(['class'=>'LH01','body'=>'1+1','title'=>'Kiểm tra','due'=>$day->format('Y-m-d').'T20:00']));
    $task=$m->one('BaiTap',[]);
    renderTest($l->work());
    userRole('HocVien','TESTHV');
    $bad=req();
    $bad->files->set('attachment',\Illuminate\Http\UploadedFile::fake()->createWithContent('test.pdf','plain text'));
    try { $l->submit($bad,$task['_id']); throw new Exception('file validation bypass'); }
    catch (ValidationException) { checkResult(!$m->count('BaiNop'),'fake pdf blocked'); }
    $upload=req();
    $pdf=(new \Dompdf\Dompdf());
    $pdf->loadHtml('Test');
    $pdf->render();
    $upload->files->set('attachment',\Illuminate\Http\UploadedFile::fake()->createWithContent('test.pdf',$pdf->output()));
    $l->submit($upload,$task['_id']);
    checkResult(str_starts_with($l->download($task['_id'],'TESTHV')->getContent(),'%PDF-'),'private PDF');
    userRole('HocVien','Other');
    try { $l->download($task['_id'],'TESTHV'); throw new Exception('download bypass'); }
    catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { checkResult($e->getStatusCode()===403,'foreign file blocked'); }
    userRole('HocVien','TESTHV');
    $photo=req(['answer'=>'2']);
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    $photo->files->set('attachment',\Illuminate\Http\UploadedFile::fake()->createWithContent('test.png',$png));
    $l->submit($photo,$task['_id']);
    checkResult($l->download($task['_id'],'TESTHV')->getContent()===$png,'replace with PNG');
    $answer=$m->one('BaiNop',[]);
    renderTest($l->work());
    userRole('GiaoVien','TESTGV');
    $l->grade(req(['key'=>$answer['_id'],'score'=>10,'feedback'=>'Đúng','version'=>$answer['version']]));
    checkResult($m->one('BaiNop',[])['score']==10,'grading');
    userRole('HocVien','TESTHV');
    try { $l->submit(req(['answer'=>'3']),$task['_id']); throw new Exception('graded resubmit'); } catch (ValidationException) {}
    $progress=$l->progress(req([],'GET'));
    renderTest($progress);
    checkResult(count($progress->getData()['ideas'])===1,'related course');
    try { $l->progress(req(['student'=>'other'],'GET')); throw new Exception('foreign grades'); } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { checkResult($e->getStatusCode()===403,'foreign grades blocked'); }
    $qr=$c->confirmQrPayment('DK01','PT01');
    checkResult($qr['ok'] && !$c->confirmQrPayment('DK01','PT01')['ok'] && !$m->count('ThanhToan'),'pending payment');
    $w->requestLeave(req(['reason'=>'Test','start'=>today()->toDateString(),'end'=>$day->toDateString()]));
    renderTest($w->leaves());
    userRole('Admin','TESTADMIN');
    renderTest($w->transfers(req([],'GET')));
    $w->transfers(req(['action'=>'reject','reason'=>'Test','id'=>'PT01','amount'=>100000]));
    checkResult(!$m->count('ThanhToan'),'reject payment');
    userRole('HocVien','TESTHV');
    checkResult($c->confirmQrPayment('DK01','PT01')['ok'],'resubmit transfer');
    userRole('Admin','TESTADMIN');
    $w->transfers(req(['action'=>'accept','id'=>'PT01','amount'=>100000]));
    checkResult($m->count('ThanhToan')===1 && !$c->confirmQrPayment('DK01','PT01',100000)['ok'],'one payment');
    $w->decide(req(['decision'=>'yes']),$m->one('DonBaoLuu',[])['_id']);
    checkResult($m->one('HocVien',[])['TrangThai']==='Bảo lưu','leave');
    $p=app(PlannerController::class);
    $input=['class'=>'LH01','date'=>$day->toDateString(),'weeks'=>1];
    renderTest($p->index(req($input,'GET'),$c));
    $planned=$p->index(req($input),$c);
    checkResult($m->count('BuoiHoc')===1,'session '.json_encode($planned->getData()['rows'],JSON_UNESCAPED_UNICODE));
    $p->index(req($input),$c);
    checkResult($m->count('BuoiHoc')===1,'no duplicate session');
    $pay=['teacher'=>'TESTGV','base'=>0,'month'=>now()->format('Y-m'),'bonus'=>20000,'extra'=>30000,'deduct'=>5000];
    $w->payroll(req($pay));
    try { $w->payroll(req($pay)); throw new Exception('duplicate payroll'); } catch (ValidationException) {}
    checkResult($m->one('BangLuong',[])['net']==45000,'payroll');
    renderTest(app(TimesheetController::class)->index(req(['gv'=>'TESTGV'],'GET')));
    $profit=app(\App\Http\Controllers\ProfitController::class);
    $profit->save(req(['class'=>'LH01','month'=>now()->format('Y-m'),'rent'=>25000,'other'=>5000,'version'=>0]),$c);
    $reportService=new \App\Services\ClassProfit($c);
    $view=$profit->index(req([],'GET'),$reportService);
    renderTest($view);
    checkResult($view->getData()['rows']['LH01']['profit']==70000,'cash profit');
    $m->put('BangLuong','TESTGV|'.now()->format('Y-m'),['weights'=>['LH01'=>300,'LH02'=>150]]);
    $classes=$reportService->report(now()->format('Y-m'))['rows'];
    checkResult($classes['LH01']['profit']==40000 && $classes['LH02']['profit']==-15000,'payroll distribution');
    renderTest(app(BackupController::class)->index(req([],'GET')));
    foreach (['roster','revenue','grades','receipt'] as $type) {
        $params=['type'=>$type,'receipt'=>'1'];
        renderTest($report->index(req($params,'GET'),$c));
        $response=$report->index(req($params+['format'=>'xlsx'],'GET'),$c);
        $zip=new ZipArchive();
        checkResult($zip->open($response->getFile()->getPathname())===true && simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'))!==false,$type.' xlsx');
        $zip->close();
        $pdf=$report->index(req($params+['format'=>'pdf'],'GET'),$c);
        checkResult(str_starts_with($pdf->getContent(),'%PDF-'),$type.' pdf');
    }
} catch (Throwable $e) {
    echo $e->getMessage().' '.$e->getFile().':'.$e->getLine()."\n";
    echo substr($e->getTraceAsString(),0,650)."\n";
    $failed=true;
} finally {
    $db->drop();
}
exit(isset($failed)?1:0);
