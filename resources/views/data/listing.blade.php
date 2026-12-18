@extends('layout')
@section('content')
    @php
        $D = \App\Support\Display::class;
        $key = $meta['key'];
        $render = function (string $field, array $spec, array $row) use ($refOptions, $D) {
            $value = $row[$field] ?? null;
            $type = $spec[1];
            if (is_array($spec[2] ?? null)) {
                return $D::badge($value);
            }
            if ($type === 'multi') {
                return e($D::schedule((array) $value));
            }
            if ($type === 'date') {
                return e($D::date($value));
            }
            if ($type === 'money') {
                return e($D::money($value));
            }
            if (str_starts_with((string) $type, 'ref:')) {
                return e($refOptions[$field][$value] ?? $D::value($value));
            }
            $text = $D::value($value);
            return e(mb_strlen($text) > 64 ? mb_substr($text, 0, 64) . '…' : $text);
        };
        $editUrl = '/data/' . $c;
        $query = array_filter(['q' => $q, 'tt' => $status, 'lop' => $classFilter], fn ($v) => $v !== '');
        $exportType = match ($c) {
            'HocVien' => 'students',
            'LopHoc' => 'classes',
            'DangKy' => 'enrollments',
            'ThanhToan' => 'tuition',
            default => null,
        };
    @endphp

    <form class="toolbar" method="get" action="/data/{{ $c }}">
        <input type="search" name="q" value="{{ $q }}" placeholder="Tìm {{ mb_strtolower($meta['label']) }}: mã, tên, SĐT...">
        @if(!empty($meta['status']))
            <select name="tt">
                <option value="">Mọi trạng thái</option>
                @foreach($meta['fields'][$meta['status']][2] ?? [] as $option)
                    <option value="{{ $option }}" @selected($status === $option)>{{ $option }}</option>
                @endforeach
            </select>
        @endif
        @if(in_array($c, ['HocVien', 'DangKy'], true))
            <select name="lop">
                <option value="">Mọi lớp</option>
                @foreach($classes as $class)
                    <option value="{{ $class['MaLop'] }}" @selected($classFilter === $class['MaLop'])>{{ $class['MaLop'] }} · {{ $class['TenLop'] ?? '' }}</option>
                @endforeach
            </select>
        @endif
        <button class="btn small">Lọc</button>
        <a class="btn small ghost" href="/data/{{ $c }}">Xoá lọc</a>
        @if($exportType)
            <a class="btn small ghost" href="/export/{{ $exportType }}?{{ http_build_query(array_filter(['q' => $q, 'class' => $classFilter, 'status' => $status], fn ($v) => $v !== '')) }}">Xuất CSV</a>
        @endif
        <span class="muted">{{ $total }} bản ghi</span>
    </form>

    @if($readOnly)
        <div class="alert ok">
            Danh mục này chỉ để tra cứu.
            @if($c === 'BuoiHoc')
                Thay đổi lịch dạy tại <a href="/schedule">Sổ buổi học</a> để có nhật ký và thông báo.
            @else
                Thay đổi tài khoản tại <a href="/accounts">Quản lý tài khoản</a>.
            @endif
        </div>
    @endif

    @if($canEdit)
        <details class="card form-card" @if($errors->any() || (!$edit && !empty($preset))) open @endif>
            <summary>{{ $edit ? 'Sửa ' . $meta['label'] . ' ' . $edit[$key] : 'Thêm ' . mb_strtolower($meta['label']) . ' mới' }}</summary>
            @if(!$edit && !empty($preset))
                <p class="muted">Điền sẵn từ trang đơn đăng ký: khoá {{ $preset['MaKyNang'] ?? '' }} — chọn giáo viên, phòng và lịch học còn trống.</p>
            @endif
            <form method="post" action="/data/{{ $c }}" class="form-grid">
                @csrf
                <input type="hidden" name="_redirect" value="{{ $editUrl }}{{ $query ? '?' . http_build_query($query) : '' }}">
                @foreach($meta['fields'] as $field => $spec)
                    @php
                        $label = $spec[0];
                        $type = $spec[1];
                        $rule = $spec[2] ?? null;
                        $raw = $edit[$field] ?? null;
                        $value = old($field, $preset[$field] ?? (is_scalar($raw) ? (string) $raw : ''));
                        if ($type === 'date') {
                            $value = old($field, $raw ? $D::date($raw, 'Y-m-d') : '');
                        }
                        if ($type === 'time') {
                            $value = old($field, is_string($raw) ? substr($raw, 0, 5) : '');
                        }
                        $selected = array_map('intval', (array) old($field, is_array($raw) ? $raw : []));
                    @endphp
                    @continue($type === 'readonly')
                    <label class="field">
                        <span>{{ $label }}@if($rule === 'req') <b class="req">*</b>@endif</span>
                        @if($type === 'multi')
                            <span class="checks">
                                @foreach($D::WEEKDAYS as $day => $dayName)
                                    <label><input type="checkbox" name="{{ $field }}[]" value="{{ $day }}" @checked(in_array($day, $selected, true))> {{ $D::WEEKDAYS_SHORT[$day] }}</label>
                                @endforeach
                            </span>
                        @elseif(is_array($rule))
                            <select name="{{ $field }}">
                                <option value="">— chọn —</option>
                                @foreach($rule as $option)
                                    <option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        @elseif(str_starts_with((string) $type, 'ref:'))
                            <select name="{{ $field }}">
                                <option value="">— chọn —</option>
                                @foreach($refOptions[$field] ?? [] as $optionValue => $optionLabel)
                                    <option value="{{ $optionValue }}" @selected($value === (string) $optionValue)>{{ $optionLabel }}</option>
                                @endforeach
                            </select>
                        @elseif($type === 'textarea')
                            <textarea name="{{ $field }}" rows="2">{{ $value }}</textarea>
                        @else
                            <input name="{{ $field }}"
                                   type="{{ $type === 'money' ? 'number' : (in_array($type, ['date', 'time', 'number', 'email', 'tel'], true) ? $type : 'text') }}"
                                   value="{{ $value }}"
                                   @if($type === 'money') step="1000" min="0" @endif
                                   @if($type === 'number') min="0" step="1" @endif>
                        @endif
                    </label>
                @endforeach
                <div class="form-actions">
                    <button class="btn">{{ $edit ? 'Lưu thay đổi' : 'Thêm mới' }}</button>
                    @if($edit)<a class="btn ghost" href="{{ $editUrl }}">Huỷ</a>@endif
                </div>
            </form>
        </details>
    @endif

    <section class="card">
        <table class="table">
            <thead>
            <tr>
                @foreach(array_slice($meta['fields'], 0, 7, true) as $field => $spec)
                    <th>
                        <a href="/data/{{ $c }}?{{ http_build_query(array_merge($query, ['sort' => $field, 'dir' => ($sortField === $field && $dir === 1) ? 'desc' : 'asc'])) }}">
                            {{ $spec[0] }} @if($sortField === $field)<span>{{ $dir === 1 ? '▲' : '▼' }}</span>@endif
                        </a>
                    </th>
                @endforeach
                <th>Thao tác</th>
            </tr>
            </thead>
            <tbody>
            @forelse($rows as $row)
                <tr>
                    @foreach(array_slice($meta['fields'], 0, 7, true) as $field => $spec)
                        <td>{!! $render($field, $spec, $row) !!}</td>
                    @endforeach
                    <td class="actions">
                        @if($c === 'LopHoc')
                            <a class="btn small" href="/class/{{ $row[$key] }}">Chi tiết</a>
                        @endif
                        @if($canEdit)
                            <a class="btn small ghost" href="/data/{{ $c }}?{{ http_build_query(array_merge($query, ['edit' => $row[$key]])) }}">Sửa</a>
                            @foreach($statuses as $option)
                                @continue(($row[$meta['status']] ?? '') === $option)
                                <form method="post" action="/data/{{ $c }}/status" class="inline">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $row[$key] }}">
                                    <input type="hidden" name="status" value="{{ $option }}">
                                    <input type="hidden" name="_redirect" value="{{ $editUrl }}{{ $query ? '?' . http_build_query($query) : '' }}">
                                    <button class="btn tiny ghost" title="Chuyển sang {{ $option }}">{{ $option }}</button>
                                </form>
                            @endforeach
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty">Không có dữ liệu phù hợp. Thử xoá bộ lọc hoặc thêm bản ghi mới.</td></tr>
            @endforelse
            </tbody>
        </table>
        @if($pages > 1)
            <div class="pager">
                <a class="btn small ghost {{ $page <= 1 ? 'disabled' : '' }}"
                   href="/data/{{ $c }}?{{ http_build_query(array_merge($query, ['sort' => $sortField, 'dir' => $dir === 1 ? 'asc' : 'desc', 'page' => max(1, $page - 1)])) }}">‹ Trước</a>
                <span>Trang {{ $page }} / {{ $pages }} · {{ $total }} bản ghi</span>
                <a class="btn small ghost {{ $page >= $pages ? 'disabled' : '' }}"
                   href="/data/{{ $c }}?{{ http_build_query(array_merge($query, ['sort' => $sortField, 'dir' => $dir === 1 ? 'asc' : 'desc', 'page' => min($pages, $page + 1)])) }}">Sau ›</a>
            </div>
        @endif
    </section>
@endsection
