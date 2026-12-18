<?php
namespace App\Http\Controllers;

use App\Services\Center;
use App\Services\Workbook;

use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $r,Center $c)
    {
        $d=$r->validate(['type'=>'nullable|in:grades,roster,revenue,receipt','class'=>'nullable|string',
            'receipt'=>'nullable|string','year'=>'nullable|integer|between:2000,2100','format'=>'nullable|in:xlsx,pdf']);
        $type=$d['type']??'grades';
        $class=$d['class']??'';
        $year=(int)($d['year']??now()->year);
        $classes=$c->myClassIds();
        $types=['grades'=>'Bảng điểm'];
        if ($c->role()!=='HocVien') {
            $types['roster']='Danh sách lớp';
        }
        if ($c->isAdmin()) {
            $types['revenue']='Doanh thu';
        }
        if ($c->role()!=='GiaoVien') {
            $types['receipt']='Biên lai';
        }
        abort_unless(isset($types[$type]) && ($class==='' || in_array($class,$classes,true)),403);
        $title=$types[$type];
        $rows=[];
        $headers=[];
        if ($type==='grades') {
            ['headers'=>$headers,'rows'=>$rows]=$c->exportRows('grades',['class'=>$class]);
            if ($class!=='') {
                $rows=array_values(array_filter($rows,fn($row)=>$row[0]===$class));
            }
        } elseif ($type==='roster') {
            $headers=['Lớp','Mã học viên','Họ tên','Trạng thái'];
            $filter=['MaLop'=>['$in'=>$class!==''?[$class]:$classes],'TrangThai'=>['$ne'=>'Đã huỷ']];
            $people=$c->m->distinct('DangKy','MaHV',$filter);
            $names=array_column($c->m->rows('HocVien',['MaHV'=>['$in'=>$people]]),'HoTen','MaHV');
            foreach ($c->m->rows('DangKy',$filter,['sort'=>['MaLop'=>1,'MaHV'=>1]]) as $en) {
                $rows[]=[$en['MaLop'],$en['MaHV'],$names[$en['MaHV']]??'',$en['TrangThai']??''];
            }
        } elseif ($type==='revenue') {
            $title.=' '.$year;
            $headers=['Tháng','Số khoản thu','Đã thu (đ)'];
            $series=$c->m->agg('ThanhToan',[
                ['$match'=>['NgayDong'=>['$type'=>'date']]],
                ['$group'=>['_id'=>['$dateToString'=>['date'=>'$NgayDong','format'=>'%Y-%m','timezone'=>'Asia/Ho_Chi_Minh']],
                    'sum'=>['$sum'=>'$SoTienDong'],'n'=>['$sum'=>1]]],
            ]);
            $map=array_column($series,null,'_id');
            for ($i=1;$i<=12;$i++) {
                $key=sprintf('%04d-%02d',$year,$i);
                $rows[]=[$key,$map[$key]['n']??0,$map[$key]['sum']??0];
            }
            $rows[]=['Tổng',array_sum(array_column($rows,1)),array_sum(array_column($rows,2))];
        } elseif (!empty($d['receipt'])) {
            $info=$c->payment($d['receipt']) ?? abort(404);
            $p=$info['payment'];
            $title.=' #'.$p['Id'];
            $headers=['Nội dung','Chi tiết'];
            $rows=[['Mã phiếu',$p['Id']],['Học viên',$info['student']['HoTen']??$p['MaHV']],['Lớp',$info['class']['TenLop']??''],
                ['Ngày thu',$info['date']],['Hình thức',$p['HinhThuc']??''],['Số tiền (đ)',$p['SoTienDong']],['Ghi chú',$p['GhiChu']??'']];
        }
        if (($d['format']??'')==='pdf' && $headers) {
            $pdf=new \Dompdf\Dompdf(['isRemoteEnabled'=>false,'isPhpEnabled'=>false,'isJavascriptEnabled'=>false]);
            $pdf->setPaper('A4',$type==='grades'?'landscape':'portrait');
            $pdf->loadHtml(view('report-pdf',compact('title','headers','rows'))->render(),'UTF-8');
            $pdf->render();
            return response($pdf->output(),200,[
                'Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.$type.'.pdf"',
                'Cache-Control'=>'private, no-store',
            ]);
        }
        if (($d['format']??'')==='xlsx' && $headers) {
            return (new Workbook)->download($type,[$headers,...$rows]);
        }
        return view('reports',compact('type','types','title','classes','class','year','headers','rows'));
    }
}
