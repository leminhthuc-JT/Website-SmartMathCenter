<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Cache\LockTimeoutException;

class FinanceWrite
{
    public function handle(Request $request,Closure $next)
    {
        try {
            return Cache::lock('finance:review',120)->block(5,fn()=>$next($request));
        } catch (LockTimeoutException) {
            return back()->with('error','Đang xử lý giao dịch khác. Vui lòng thử lại.');
        }
    }
}
