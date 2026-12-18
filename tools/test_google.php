<?php
use App\Http\Controllers\AuthController;
use App\Repositories\Mongo;
use App\Services\Center;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['session.driver'=>'array', 'session.encrypt'=>false, 'google.client_id'=>'test',
    'google.secret'=>'test', 'google.admins'=>['123'=>'user']]);
Http::preventStrayRequests();
Http::fake([
    'oauth2.googleapis.com/token'=>Http::response(['access_token'=>'test']),
    'openidconnect.googleapis.com/v1/userinfo'=>Http::response(['sub'=>'123']),
]);
$center = (new ReflectionClass(Center::class))->newInstanceWithoutConstructor();
$center->m = new class extends Mongo {
    public array $account;
    public function __construct() {}
    public function one($c, $f) {
        return $c === 'TaiKhoan' && $f === ['TenDangNhap'=>'user'] ? $this->account : null;
    }
};
$app->instance(Center::class, $center);
$auth = new AuthController();
foreach (['GiaoVien','HocVien','locked','invalid-state','Admin','unlinked'] as $case) {
    session()->flush();
    $request = Request::create('/login/google');
    $request->setLaravelSession(session()->driver());
    $center->m->account = ['TenDangNhap'=>'user','MatKhau'=>'hidden',
        'Quyen'=>in_array($case,['GiaoVien','HocVien']) ? $case : 'Admin',
        'TrangThai'=>$case === 'locked' ? 'Khoá' : 'Hoạt động'];
    if ($case === 'unlinked') {
        config(['google.admins'=>[]]);
    }
    parse_str(parse_url($auth->google($request)->getTargetUrl(), PHP_URL_QUERY), $params);
    $request->query->replace(['code'=>'test','state'=>$case === 'invalid-state' ? 'wrong' : $params['state']]);
    $response = $auth->googleCallback($request);
    $success = $case === 'Admin';
    if (session()->has('account') !== $success || session()->has('account.MatKhau')
        || session()->has('google_login') || str_ends_with($response->getTargetUrl(), '/login') === $success) {
        throw new RuntimeException('Failed '.$case);
    }
    echo "PASS $case\n";
}