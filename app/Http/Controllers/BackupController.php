<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

class BackupController extends Controller
{
    public function index(Request $r)
    {
        $jobs=storage_path('jobs');
        $dir=storage_path('archives');
        $files=[];
        foreach (glob($dir.'/*.archive.gz') as $path) {
            $name=basename($path);
            if (preg_match('/^\d{8}T\d{6}Z\.archive\.gz$/D',$name)) {
                $files[$name]=['size'=>filesize($path),'verified'=>is_file($path.'.ok')?filemtime($path.'.ok'):null];
            }
        }
        if ($r->isMethod('post')) {
            $job=$r->validate(['job'=>'required|string'])['job'];
            abort_unless($job==='create'||isset($files[$job]),404);
            abort_unless(is_dir($jobs),503);
            File::put($jobs.'/'.$job.'.job',$job);
            return back()->with('message','Đã xếp hàng. Kết quả sẽ tự cập nhật.');
        }
        krsort($files);
        $busy=is_file($jobs.'/current') || glob($jobs.'/*.job');
        $result=is_file($jobs.'/result')?file_get_contents($jobs.'/result'):'';
        return view('backups',compact('files','busy','result')+['title'=>'Sao lưu MongoDB']);
    }
}
