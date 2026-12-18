<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'MathCenter' }} · MathCenter</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body class="role-{{ $roleCard['slug'] }}">
@php
    $navPath = trim(request()->path(), '/');
    $navQuery = request()->query();
    $navMatches = [];
    foreach ($navGroups as $gi => $group) {
        foreach ($group['items'] as $ii => $item) {
            $urls = [$item['url'] => null];
            foreach ($item['children'] as $ci => $child) {
                $urls[$child['url']] = $ci;
            }
            foreach ($urls as $url => $ci) {
                $parts = parse_url($url);
                if (trim($parts['path'] ?? '/', '/') !== $navPath) {
                    continue;
                }
                $score = 10;
                if (!empty($parts['query'])) {
                    parse_str($parts['query'], $wanted);
                    $matched = true;
                    foreach ($wanted as $k => $v) {
                        $current = $navQuery[$k] ?? '';
                        $current = is_scalar($current) ? (string) $current : '';
                        if ($current !== (string) $v) {
                            $matched = false;
                        }
                    }
                    if (!$matched) {
                        continue;
                    }
                    $score += 20;
                }
                if ($ci !== null) {
                    $score += 5;
                }
                $navMatches[$url] = ['score' => $score, 'group' => $gi, 'item' => $ii, 'child' => $ci];
            }
        }
    }
    uasort($navMatches, fn ($a, $b) => $b['score'] <=> $a['score']);
    $activeUrl = $navMatches ? array_key_first($navMatches) : null;
    $active = $activeUrl ? $navMatches[$activeUrl] : null;
    $crumbs = [];
    if ($active) {
        $crumbs[] = $navGroups[$active['group']]['label'];
        $crumbs[] = $navGroups[$active['group']]['items'][$active['item']]['label'];
        if ($active['child'] !== null) {
            $crumbs[] = $navGroups[$active['group']]['items'][$active['item']]['children'][$active['child']]['label'];
        }
    }
@endphp
<aside>
    <div class="brand">
        <span class="logo">∑</span>
        <div><strong>MathCenter</strong><small>Hệ quản lý trung tâm Toán</small></div>
    </div>
    <div class="role-card">
        <span class="role-mark">{{ $roleCard['mark'] ?? '?' }}</span>
        <strong>{{ $roleCard['label'] }}</strong>
        <small>{{ $roleCard['tagline'] }}</small>
        <small class="role-scope">{{ $roleCard['scope'] }}</small>
    </div>
    <nav>
        @foreach($navGroups as $gi => $group)
            <p class="nav-group">
                <span>{{ $group['label'] }}</span>
                @if($group['hint'] !== '')<em>{{ $group['hint'] }}</em>@endif
            </p>
            @foreach($group['items'] as $ii => $item)
                @php($onParent = $active && $active['group'] === $gi && $active['item'] === $ii)
                @if($item['children'] !== [])
                    <details class="nav-item nav-parent {{ $onParent ? 'active-parent' : '' }}" @if($onParent) open @endif>
                        <summary>
                            <span class="nav-label">{{ $item['label'] }}</span>
                            @if($item['badge'] !== '')<span class="nav-badge {{ $item['tone'] }}">{{ $item['badge'] }}</span>@endif
                            <span class="nav-caret"></span>
                        </summary>
                        <div class="nav-sub">
                            <a href="{{ $item['url'] }}" class="{{ $activeUrl === $item['url'] ? 'active' : '' }}">{{ $item['all'] }}</a>
                            @foreach($item['children'] as $child)
                                <a href="{{ $child['url'] }}" class="{{ $activeUrl === $child['url'] ? 'active' : '' }}">{{ $child['label'] }}</a>
                            @endforeach
                        </div>
                    </details>
                @else
                    <a class="nav-item {{ $activeUrl === $item['url'] ? 'active' : '' }}" href="{{ $item['url'] }}">
                        <span class="nav-label">{{ $item['label'] }}</span>
                        @if($item['badge'] !== '')<span class="nav-badge {{ $item['tone'] }}">{{ $item['badge'] }}</span>@endif
                    </a>
                @endif
            @endforeach
        @endforeach
        <p class="nav-group">Học tập và quản lý</p>
        @php($links = match(session('account.Quyen')) {
            'Admin'=>['profit'=>'Lợi nhuận lớp','leaves'=>'Đơn bảo lưu','transfers'=>'Đối soát chuyển khoản','planner'=>'Xếp lịch tự động','backups'=>'Sao lưu'],
            'GiaoVien'=>['work'=>'Bài tập'],
            default=>['work'=>'Bài tập','leaves'=>'Đơn bảo lưu'],
        })
        @foreach($links+['progress'=>'Tiến bộ và gợi ý','reports'=>'Tải báo cáo'] as $url=>$label)
        <a class="nav-item {{ request()->is($url)?'active':'' }}" href="/{{ $url }}"><span class="nav-label">{{ $label }}</span></a>
        @endforeach
    </nav>
    @if(!empty($inbox))
        <div class="side-inbox">
            <div class="side-inbox-head">
                <span>Hộp thư</span>
                <a href="/notifications">Tất cả @if(($unread ?? 0) > 0)<b>{{ $unread }}</b>@endif</a>
            </div>
            @foreach($inbox as $note)
                <a class="side-note {{ empty($note['DaDoc']) ? 'unread' : '' }}" href="{{ $note['LienKet'] ?: '/notifications' }}">
                    <strong>{{ \Illuminate\Support\Str::limit($note['TieuDe'] ?? 'Thông báo', 42) }}</strong>
                    <small>{{ \App\Support\Display::datetime($note['TaoLuc'] ?? null) }}</small>
                </a>
            @endforeach
        </div>
    @endif
    <div class="side-foot">
        <strong>{{ session('account.TenHienThi') ?? 'Khách' }}</strong>
        @if(session('account.TenDangNhap'))<small>{{ '@' . session('account.TenDangNhap') }}</small>@endif
    </div>
</aside>
<main>
    <header>
        <div>
            <h1>{{ $title ?? 'Bảng điều khiển' }}</h1>
            <span class="muted">
                @if($crumbs)<span class="crumbs">{{ implode(' › ', $crumbs) }}</span> · @endif
                Trung tâm Toán học · Nhóm 12 · {{ now()->format('d/m/Y') }}
            </span>
        </div>
        <div class="user">
            <a href="/notifications" class="chip" aria-live="polite">
                Thông báo @if(($unread ?? 0) > 0)<span class="badge warn">{{ $unread }}</span>@endif
            </a>
            <a href="/profile" class="chip">
                <span class="avatar">{{ mb_strtoupper(mb_substr(session('account.TenHienThi') ?? '?', 0, 1)) }}</span>
                {{ session('account.TenHienThi') ?? session('account.TenDangNhap') }}
            </a>
            <form method="post" action="/logout">@csrf<button class="btn ghost">Đăng xuất</button></form>
        </div>
    </header>
    @if(session('message'))<div class="alert ok">{{ session('message') }}</div>@endif
    @if(session('error'))<div class="alert error">{{ session('error') }}</div>@endif
    @if($errors->any())
        <div class="alert error">
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    <div id="live-content" style="display:contents" data-user="{{ session('account.TenDangNhap') }}">@yield('content')</div>
    <script defer src="/js/live.js"></script>
    <footer>Trung tâm Toán học MathCenter · Nhóm 12</footer>
</main>
</body>
</html>

