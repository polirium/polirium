<?php

namespace Polirium\Modules\VnAccounting\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

final class LedgerPdf
{
    public function __construct(private VietnamLedger $ledger)
    {
    }

    public static function words(string $amount): string
    {
        $digits = explode(' ', 'không một hai ba bốn năm sáu bảy tám chín');
        $units = ['', 'nghìn', 'triệu', 'tỷ', 'nghìn tỷ', 'triệu tỷ'];
        $parts = array_reverse(str_split(str_pad($amount, 18, '0', STR_PAD_LEFT), 3));
        $out = [];
        for ($i = 5; $i >= 0; $i--) {
            if (! (int) $parts[$i]) {
                continue;
            }
            [$h, $t, $u] = array_map('intval', str_split($parts[$i]));
            if ($h || $out) {
                $out[] = $digits[$h] . ' trăm';
                if (! $t && $u) {
                    $out[] = 'lẻ';
                }
            }
            if ($t) {
                $out[] = $t === 1 ? 'mười' : $digits[$t] . ' mươi';
            }
            if ($u) {
                $out[] = $t > 1 && $u === 1 ? 'mốt' : ($t && $u === 5 ? 'lăm' : $digits[$u]);
            }
            if ($i) {
                $out[] = $units[$i];
            }
        }

        $text = implode(' ', $out) ?: 'không';

        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1) . ' đồng';
    }

    public function render(object $book, object $period, string $type, ?int $id, ?string $account)
    {
        $ym = sprintf('%04d-%02d', $book->year, $period->month);
        $profile = json_decode($book->profile ?? '{}', true);
        $posted = $this->ledger->entries($period->id)->whereNotNull('posted_at');
        $hkd = $book->regime === 'TT152';
        $statements = new BookStatements($this->ledger);
        $rows = $headers = $numeric = [];
        $entry = null;
        $wide = false;
        $title = match ($type) {
            'home' => 'Báo cáo tổng hợp tháng',
            'cash' => 'Sổ tiền mặt và tiền gửi',
            'accounts' => 'Sổ cái tài khoản',
            'balance' => 'Bảng cân đối số phát sinh',
            'finance' => 'Báo cáo kết quả kinh doanh',
            'position' => 'Tình hình tài chính',
            'household' => 'Sổ hoạt động kinh doanh',
            'journal' => 'Nhật ký chứng từ',
            'taxbook' => 'Bảng kê phát sinh thuế',
            'voucher' => 'Phiếu kế toán',
            default => abort(404),
        };
        abort_if($hkd && ! in_array($type, ['home', 'household', 'cash', 'voucher', 'journal']), 404);
        abort_if(! $hkd && $type === 'household', 404);
        if ($type === 'voucher') {
            $entry = $posted->where('id', $id)->firstOrFail();
            if (! $entry->reversal_of && in_array($entry->kind, ['receipt', 'expense']) &&
                ($hkd || str_starts_with((string) ($entry->kind === 'receipt' ? $entry->debit : $entry->credit), '111'))) {
                $title = $entry->kind === 'receipt' ? 'Phiếu thu' : 'Phiếu chi';
            }
            $headers = $hkd ? ['Nội dung', 'Số tiền'] : ['Nội dung', 'TK Nợ', 'TK Có', 'Số tiền'];
            $numeric = [count($headers) - 1];
            foreach ($this->ledger->lines($posted)->get() as $line) {
                $rows[] = [$line->description, ...($hkd ? [] : [$line->debit, $line->credit]), $line->amount];
            }
            $rows[] = ['Tổng cộng', ...($hkd ? [] : ['', '']), $entry->amount];
        } elseif ($type === 'journal' || $type === 'taxbook') {
            $wide = true;
            $headers = ['Ngày', 'Số chứng từ', 'Diễn giải', ...($hkd ? [] : ['Nợ', 'Có']), 'Số tiền'];
            $numeric = [count($headers) - 1];
            $total = '0';
            foreach ($this->ledger->lines($posted)->cursor() as $line) {
                if ($type === 'taxbook' && ! preg_match('/^(133|333)/', $line->debit) && ! preg_match('/^(133|333)/', $line->credit)) {
                    continue;
                }
                $value = $hkd && $line->reversal_of ? '-' . $line->amount : $line->amount;
                $rows[] = [date('d/m', strtotime($line->date)), $line->reference, $line->description,
                    ...($hkd ? [] : [$line->debit, $line->credit]), $value];
                $total = bcadd($total, $value, 0);
            }
            $rows[] = ['Cộng', '', '', ...($hkd ? [] : ['', '']), $total];
        } else {
            $account = in_array($type, ['cash', 'accounts']) ? $account : null;
            abort_if($type === 'cash' && $account && ($hkd || ! in_array(substr($account, 0, 3), ['111', '112'])), 422);
            $r = (new JournalReport($this->ledger))->forMonth($book, $period, $type, $account);
            if ($type === 'balance' || ($type === 'accounts' && ! $account)) {
                $wide = true;
                $title = 'Bảng cân đối số phát sinh';
                $headers = ['TK', 'Đầu kỳ Nợ', 'Đầu kỳ Có', 'Phát sinh Nợ', 'Phát sinh Có', 'Cuối kỳ Nợ', 'Cuối kỳ Có'];
                $numeric = range(1, 6);
                [$trial, $sums] = OpeningBalances::trial($r['positions']);
                foreach ($trial + ['Cộng' => $sums] as $code => $v) {
                    $rows[] = [$code, ...array_values($v)];
                }
            } elseif ($type === 'cash' || $type === 'accounts') {
                $wide = true;
                if ($account) {
                    $title .= ' · TK ' . $account;
                }
                $headers = ['Ngày', 'Chứng từ', 'Diễn giải', $account ? 'Nợ' : 'Thu', $account ? 'Có' : 'Chi', 'Số dư'];
                $numeric = [3, 4, 5];
                $rows[] = ['', '', 'Số dư đầu kỳ', '', '', $r['opening']];
                $in = $out = '0';
                foreach ($r['movements'] as [$line, $plus, $net]) {
                    $rows[] = [date('d/m', strtotime($line->date)), $line->reference, $line->description,
                        $plus ? $line->amount : '', $plus ? '' : $line->amount, $net];
                    if ($plus) {
                        $in = bcadd($in, $line->amount, 0);
                    } else {
                        $out = bcadd($out, $line->amount, 0);
                    }
                }
                $rows[] = ['', '', 'Cộng phát sinh và số dư cuối kỳ', $in, $out, $r['running']];
            } elseif ($type === 'position') {
                $headers = ['Chỉ tiêu', 'Cuối kỳ'];
                $numeric = [1];
                foreach (BookStatements::position($r['positions']) as $label => $value) {
                    $rows[] = [$label, $value];
                }
            } else {
                $headers = ['Chỉ tiêu', 'Trong tháng', 'Lũy kế năm'];
                $numeric = [1, 2];
                if ($type === 'home' && ! $hkd) {
                    $rows[] = ['Tiền thu trong tháng', $r['cash']['in'], ''];
                    $rows[] = ['Tiền chi trong tháng', $r['cash']['out'], ''];
                    $rows[] = ['Biến động tiền thuần', bcsub($r['cash']['in'], $r['cash']['out'], 0), ''];
                }
                foreach ($statements->activity($book, $period)['result'] as $label => $values) {
                    $rows[] = [$label, ...$values];
                }
            }
        }
        $words = $entry ? self::words((string) $entry->amount) : null;
        $dir = storage_path('framework/cache/ledger-pdf');
        File::ensureDirectoryExists($dir);
        $pdf = new Dompdf(new Options(['fontCache' => $dir, 'tempDir' => $dir,
            'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false]));
        $pdf->setPaper('A4', $wide ? 'landscape' : 'portrait');
        $pdf->loadHtml(view('modules/vnaccounting::ledger.pdf', compact(
            'title', 'book', 'ym', 'rows', 'headers', 'numeric', 'entry', 'profile', 'wide', 'type', 'words'
        ))->render(), 'UTF-8');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 30, 'Trang {PAGE_NUM} / {PAGE_COUNT}',
            $pdf->getFontMetrics()->getFont('DejaVu Serif'), 8);

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="polirium-' . $type . '-' . ($entry->id ?? $ym) . '.pdf"',
            'Cache-Control' => 'private, no-store']);
    }
}
