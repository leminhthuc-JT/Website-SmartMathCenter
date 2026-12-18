<?php
namespace App\Services;

use App\Repositories\Mongo;

class LeaveStart
{
    public function __construct(private Center $c) {}

    public function run(?string $id=null): void
    {
        $m = $this->c->m;
        $today = today()->toDateString();
        $query = ['status'=>'Đã duyệt','start'=>['$lte'=>$today]];
        if ($id) {
            $query['_id']=$id;
        }
        foreach ($m->rows('DonBaoLuu',$query) as $row) {
            $key = $row['_id'];
            $changes = ['TrangThai'=>'Bảo lưu','NgayBaoLuu'=>Mongo::date($row['start']),
                'NgayKetThucBaoLuu'=>null,'DonBaoLuu'=>$key,'CapNhatLuc'=>Mongo::now()];
            if ($row['end'] >= $today) {
                $m->db->HocVien->updateOne(['MaHV'=>$row['MaHV'],'TrangThai'=>'Đang học'],['$set'=>$changes]);
            }
            $student = $m->one('HocVien',['MaHV'=>$row['MaHV']]);
            $ok = ($student['DonBaoLuu']??null)===$key;
            if ($ok) {
                $this->c->syncSafe('HocVien',$student);
            }
            $m->db->DonBaoLuu->updateOne(['_id'=>$key,'status'=>'Đã duyệt'],['$set'=>['status'=>$ok?'Đã áp dụng':'Cần kiểm tra']]);
            if (!$ok) {
                $this->c->notifyUsers($this->c->adminUserIds(),'Chưa áp dụng bảo lưu',$row['MaHV'],'/leaves');
            }
        }
    }
}
