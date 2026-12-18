<?php
namespace App\Http\Controllers;

use App\Services\Center;
use App\Support\Display;
use App\Support\VietQr;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use MongoDB\BSON\Regex;

class FinanceController extends Controller
{
    public function index(Request $request)
    {
        $center = app(Center::class);
        $isAdmin = $center->isAdmin();
        $canConfirm = $center->role() === 'HocVien';
        $q = trim((string) $request->query('q', ''));
        $filter = [];
        if ($q !== '') {
            $filter['$or'] = [
                ['MaHV' => new Regex(preg_quote($q, '/'), 'i')],
                ['MaLop' => new Regex(preg_quote($q, '/'), 'i')],
            ];
        }
        $debtOnly = $request->boolean('debt');
        $month = trim((string) $request->query('month', now()->format('Y-m')));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = now()->format('Y-m');
        }
        $bank = $center->bankInfo();
        [$year, $monthNumber] = array_map('intval', explode('-', $month));
        $monthStart = Carbon::create($year, $monthNumber, 1)->startOfMonth();
        $dueDefault = $monthStart->copy()
            ->day(max(1, min(max(1, (int) ($bank['due_day'] ?: 10)), (int) $monthStart->daysInMonth)))
            ->format('Y-m-d');

        $invoices = ($isAdmin || $canConfirm) ? $center->monthlyInvoices($month) : [];
        $invoices = $this->attachInvoiceQr($center, $invoices);
        $summary = $center->invoiceSummary($invoices);
        if (!$isAdmin && $debtOnly) {
            $invoices = array_values(array_filter($invoices, fn ($row) => empty($row['DaThanhToan'])));
        }

        $rows = [];
        $options = [];
        if ($isAdmin) {
            $rows = $center->tuition($filter);
            if ($debtOnly) {
                $rows = array_values(array_filter($rows, fn ($row) => $row['ConNo'] > 0));
            }
            $summary = $center->financeSummary($rows);
            if ($center->canEdit('ThanhToan')) {
                foreach ($center->tuition() as $row) {
                    if ($row['ConNo'] > 0) {
                        $options[$row['MaDangKy']] = $row['MaHV'] . ' · ' . $row['TenLop'] . ' · còn nợ ' . Display::money($row['ConNo']);
                    }
                }
            }
        }

        $pendingCash = count(array_filter(
            $rows,
            fn ($row) => ($row['ConNo'] ?? 0) > 0
                && ($row['TrangThai'] ?? '') !== 'Đã huỷ'
        )) + count(array_filter(
            $invoices,
            fn ($row) => empty($row['DaThanhToan'])
        ));

        return view('finance.index', [
            'rows' => $rows,
            'summary' => $summary,
            'payments' => $center->payments($q !== '' ? $filter : [], 15),
            'revenue' => $center->canEdit('ThanhToan') ? $center->revenueByMonth(6) : [],
            'options' => $options,
            'q' => $q,
            'debtOnly' => $debtOnly,
            'canPay' => $center->canEdit('ThanhToan'),
            'isAdmin' => $isAdmin,
            'canConfirm' => $canConfirm,
            'pendingCash' => $pendingCash,
            'courses' => $isAdmin ? $center->monthlyCourses() : [],
            'invoices' => $invoices,
            'month' => $month,
            'dueDefault' => $dueDefault,
            'bank' => $bank,
            'title' => $isAdmin ? 'Học phí & công nợ' : 'Học phí của tôi',
        ]);
    }

    /** Gắn payload VietQR cho từng phiếu thu tháng chưa thanh toán và thanh toán online. */
    private function attachInvoiceQr(Center $center, array $rows): array
    {
        foreach ($rows as $i => $row) {
            if (($row['TrangThai'] ?? '') === 'Đã thanh toán'
                || ($row['HinhThucThanhToan'] ?? 'Online') !== 'Online'
                || (float) ($row['SoTien'] ?? 0) <= 0) {
                continue;
            }
            $content = 'HP ' . ($row['MaPhieu'] ?? $row['Id']) . ' ' . ($row['MaHV'] ?? '');
            $rows[$i]['QrPayload'] = $center->qrPayload((float) $row['SoTien'], $content);
            $rows[$i]['QrContent'] = VietQr::content($content);
        }
        return $rows;
    }

    /** Biên lai in được (Ctrl+P) — Admin xem mọi phiếu, người khác chỉ phiếu trong phạm vi. */
    public function receipt(string $id)
    {
        $center = app(Center::class);
        $data = $center->payment($id);
        abort_if(!$data, 404, 'Không tìm thấy phiếu thu ' . $id);
        return view('finance.receipt', $data + ['title' => 'Biên lai #' . $id]);
    }

    public function pay(Request $request)
    {
        $data = $request->validate([
            'MaDangKy' => 'required|string|max:20',
            'SoTienDong' => 'nullable|numeric|min:1000',
            'HinhThuc' => 'required|string|max:30',
            'GhiChu' => 'nullable|string|max:200',
        ], [], ['MaDangKy' => 'Phiếu ghi danh', 'SoTienDong' => 'Số tiền', 'HinhThuc' => 'Hình thức']);
        $center = app(Center::class);
        $enroll = $center->m->one('DangKy', ['MaDangKy' => $data['MaDangKy']]);
        if (!$enroll) {
            return redirect('/finance')->with('error', 'Không tìm thấy phiếu ghi danh ' . $data['MaDangKy']);
        }
        $fee = (float) ($enroll['HocPhiLop'] ?? 0);
        $paid = $center->m->sum('ThanhToan', 'SoTienDong', ['MaDangKy' => $data['MaDangKy']]);
        $remaining = max(0, $fee - $paid);
        if ($remaining <= 0.5) {
            return redirect('/finance?debt=1')->with('error', 'Phiếu ghi danh này đã đóng đủ học phí');
        }
        if (isset($data['SoTienDong']) && abs((float) $data['SoTienDong'] - $remaining) > 0.5) {
            return redirect('/finance?debt=1')->with(
                'error',
                'Chỉ thanh toán full phần còn nợ (' . Display::money($remaining) . '), không thu một phần.'
            );
        }
        $data['SoTienDong'] = $remaining;
        $result = $center->save('ThanhToan', $data + ['NgayDong' => now()->format('Y-m-d')]);
        if ($result['ok']) {
            $payment = $center->m->one('ThanhToan', ['Id' => (string) $result['id']]);
            if ($payment && !empty($payment['MaHV'])) {
                $center->notifyUsers(
                    [(string) $payment['MaHV']],
                    'Đã ghi nhận học phí',
                    'Phiếu ' . $result['id'] . ' · ' . Display::money($payment['SoTienDong'] ?? 0)
                        . ' · ' . ($payment['HinhThuc'] ?? '') . (($payment['GhiChu'] ?? '') ? ' · ' . $payment['GhiChu'] : ''),
                    '/finance',
                    'payment'
                );
            }
        }
        return redirect($result['ok'] ? '/finance?debt=1' : '/finance')->with(
            $result['ok'] ? 'message' : 'error',
            $result['ok'] ? $result['message'] : implode(' · ', $result['errors'])
        );
    }

    /** Học viên bấm "Xác nhận thanh toán" sau khi quét QR chuyển khoản. */
    public function confirmQr(Request $request)
    {
        $data = $request->validate([
            'MaDangKy' => 'required|string|max:20',
            'MaPhieu' => 'nullable|string|max:20',
        ], [], ['MaDangKy' => 'Phiếu ghi danh', 'MaPhieu' => 'Phiếu thu tháng']);
        $result = app(Center::class)->confirmQrPayment($data['MaDangKy'], $data['MaPhieu'] ?? null);
        $month = trim((string) ($result['month'] ?? ''));
        $back = '/finance' . (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? '?month=' . urlencode($month) : '');
        return redirect($back)->with($result['ok'] ? 'message' : 'error', $result['message']);
    }

    /** Admin đổi hình thức thanh toán (Online / Trực tiếp) của phiếu ghi danh. */
    public function updateMethod(Request $request)
    {
        $data = $request->validate([
            'MaDangKy' => 'required|string|max:20',
            'HinhThucThanhToan' => 'required|in:Online,Trực tiếp',
        ], [], ['MaDangKy' => 'Phiếu ghi danh', 'HinhThucThanhToan' => 'Hình thức thanh toán']);
        $result = app(Center::class)->updatePaymentMethod($data['MaDangKy'], $data['HinhThucThanhToan']);
        return $this->backToFinance($request, $result);
    }

    /** Admin xác nhận thanh toán full cho phiếu ghi danh / phiếu thu tháng. */
    public function confirmCash(Request $request)
    {
        $data = $request->validate([
            'MaDangKy' => 'required|string|max:20',
            'MaPhieu' => 'nullable|string|max:20',
            'HinhThucThanhToan' => 'nullable|in:Online,Trực tiếp',
        ], [], ['MaDangKy' => 'Phiếu ghi danh', 'MaPhieu' => 'Phiếu thu tháng', 'HinhThucThanhToan' => 'Hình thức thanh toán']);
        $center = app(Center::class);
        if (!empty($data['HinhThucThanhToan'])) {
            $method = $center->updatePaymentMethod($data['MaDangKy'], $data['HinhThucThanhToan']);
            if (!$method['ok']) {
                return $this->backToFinance($request, $method);
            }
        }
        $result = $center->confirmCashPayment($data['MaDangKy'], $data['MaPhieu'] ?? null);
        // Xác nhận làm phiếu ghi danh hết nợ (kể cả phiếu tháng cuối) thì đưa thẳng về danh sách còn nợ để dòng vừa thu biến mất.
        return $this->backToFinance($request, $result, $result['ok'] && !empty($result['closed']));
    }

    /** Quay lại đúng bộ lọc `/finance` đang xem (chỉ chấp nhận đường dẫn nội bộ). */
    private function backToFinance(Request $request, array $result, bool $onlyDebt = false)
    {
        $back = (string) $request->input('back', '/finance');
        if (!preg_match('#^/finance(?:\?[^\s]*)?$#', $back)) {
            $back = '/finance';
        }
        if ($onlyDebt && !preg_match('/(?:^|[?&])debt=1(?:&|$)/', $back)) {
            $back .= (str_contains($back, '?') ? '&' : '?') . 'debt=1';
        }
        return redirect($back)->with($result['ok'] ? 'message' : 'error', $result['message']);
    }

    /** Admin tạo phiếu thu học phí theo tháng cho các khoá được chọn và gửi thông báo. */
    public function monthly(Request $request)
    {
        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'MaKyNang' => 'required|array|min:1',
            'MaKyNang.*' => 'string|max:20',
            'HanThanhToan' => 'nullable|date',
        ], [], ['month' => 'Tháng', 'MaKyNang' => 'Khoá học', 'HanThanhToan' => 'Hạn thanh toán']);
        $result = app(Center::class)->createMonthlyInvoices($data['month'], $data['MaKyNang'], $data['HanThanhToan'] ?? null);
        $back = '/finance?month=' . urlencode($data['month']) . ($result['ok'] ? '&debt=1' : '');
        return redirect($back)->with(
            $result['ok'] ? 'message' : 'error',
            $result['ok'] ? $result['message'] : implode(' · ', $result['errors'])
        );
    }
}
