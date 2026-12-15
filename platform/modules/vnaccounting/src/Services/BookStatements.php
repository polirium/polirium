<?php

namespace Polirium\Modules\VnAccounting\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BookStatements
{
    public function __construct(private VietnamLedger $ledger)
    {
    }

    public function activity(object $book, object $period): array
    {
        $query = DB::table('vn_entries')->whereNotNull('posted_at')->whereIn('period_id',
            DB::table('vn_periods')->select('id')->where('book_id', $book->id)->where('month', '<=', $period->month));
        $totals = [[], []];
        $detail = [];
        foreach ($this->ledger->lines($query)->cursor() as $line) {
            $current = (int) substr($line->date, 5, 2) === (int) $period->month;
            $dr = substr((string) $line->debit, 0, 3);
            $cr = substr((string) $line->credit, 0, 3);
            if ($line->kind === 'closing' || $dr === '911' || $cr === '911') {
                continue;
            }
            $hkd = $book->regime === 'TT152';
            $value = $line->reversal_of ? '-' . $line->amount : (string) $line->amount;
            $changes = [];
            if ($hkd) {
                $changes[$line->kind] = $value;
            } else {
                $changes[$dr] = '-' . $line->amount;
                $changes[$cr] = bcadd($changes[$cr] ?? 0, $line->amount, 0);
            }
            if ($current && ($hkd || isset($changes[133]) || isset($changes[333]))) {
                $detail[] = [$line, $value];
            }
            foreach ($current ? [0, 1] : [1] as $i) {
                foreach ($changes as $key => $v) {
                    $totals[$i][$key] = bcadd($totals[$i][$key] ?? 0, $v, 0);
                }
            }
        }
        $result = [];
        foreach ($totals as $i => $values) {
            $sum = fn (...$keys) => array_reduce($keys, fn ($s, $k) => bcadd($s, $values[$k] ?? 0, 0), '0');
            if ($book->regime === 'TT152') {
                $rows = [
                    'Bán hàng' => $sum('sale'), 'Khách trả hàng' => $sum('sale_return'),
                    'Doanh thu sau trả hàng' => bcsub($sum('sale'), $sum('sale_return'), 0),
                    'Mua hàng' => $sum('purchase'), 'Trả nhà cung cấp' => $sum('purchase_return'),
                    'Thu tiền' => $sum('receipt'), 'Chi tiền' => $sum('expense'),
                    'Nghiệp vụ khác' => $sum('other'),
                ];
            } else {
                $rows = [
                    'Doanh thu thuần' => $sum(511, 521), 'Giá vốn' => bcsub(0, $sum(632), 0),
                    'Lợi nhuận gộp' => $sum(511, 521, 632),
                    'Doanh thu tài chính' => $sum(515), 'Chi phí tài chính' => bcsub(0, $sum(635), 0),
                    'Chi phí bán hàng và quản lý' => bcsub(0, $sum(641, 642), 0),
                    'Thu nhập khác sau chi phí khác' => $sum(711, 811),
                    'Lợi nhuận trước thuế' => $sum(511, 521, 632, 515, 635, 641, 642, 711, 811),
                    'Chi phí thuế TNDN đã ghi nhận' => bcsub(0, $sum(821), 0),
                    'Lợi nhuận sau thuế' => $sum(511, 521, 632, 515, 635, 641, 642, 711, 811, 821),
                ];
            }
            foreach ($rows as $label => $amount) {
                $result[$label][$i] = $amount;
            }
        }

        return compact('result', 'detail');
    }

    public static function position(array $positions): array
    {
        $assets = $debt = $capital = $open = '0';
        foreach ($positions as $p) {
            $code = (string) $p['account'];
            $net = OpeningBalances::ending($p);
            if (in_array(substr($code, 0, 3), ['131', '331']) ? $net >= 0 : $code[0] <= 2) {
                $assets = bcadd($assets, $net, 0);
            } elseif ($code[0] <= 3) {
                $debt = bcsub($debt, $net, 0);
            } elseif ($code[0] == 4) {
                $capital = bcsub($capital, $net, 0);
            } else {
                $open = bcsub($open, $net, 0);
            }
        }

        return ['Tài sản thuần theo nhóm 1–2' => $assets, 'Nợ phải trả' => $debt, 'Vốn chủ sở hữu' => $capital,
            'Số dư chưa kết chuyển (5–9)' => $open, 'Chênh lệch cân đối' => bcsub($assets, bcadd($debt, bcadd($capital, $open, 0), 0), 0)];
    }

    public function closing(object $book, object $period): array
    {
        $balances = (new JournalReport($this->ledger))->forMonth($book, $period, 'balance', null)['balances'];
        $lines = [];
        $profit = '0';
        $blocked = [];
        $add = static function (string $from, string $to, string $net) use (&$lines) {
            if ($net !== '0') {
                $lines[] = ['debit' => $net < 0 ? $from : $to, 'credit' => $net < 0 ? $to : $from,
                    'amount' => ltrim($net, '-')];
            }
        };
        $netSales = '0';
        foreach ($balances as $code => $b) {
            $group = (int) substr((string) $code, 0, 3);
            $net = bcsub($b['debit'] ?? 0, $b['credit'] ?? 0, 0);
            if ($group < 500 || $net === '0') {
                continue;
            }
            if (! in_array($group, [511, 515, 521, 632, 635, 641, 642, 711, 811, 821], true)) {
                $blocked[] = $code;
                continue;
            }
            $profit = bcsub($profit, $net, 0);
            if ($group === 521 || $code == 5111) {
                if ($group === 521) {
                    $add($code, '5111', $net);
                }
                $netSales = bcadd($netSales, $net, 0);
            } else {
                $add($code, '911', $net);
            }
        }
        $add('5111', '911', $netSales);
        $add('911', '4212', bcsub(0, $profit, 0));
        $amount = array_reduce($lines, fn ($s, $l) => bcadd($s, $l['amount'], 0), '0');
        $hash = hash('sha256', json_encode($lines));

        return compact('lines', 'profit', 'amount', 'hash', 'blocked');
    }

    public function checkClosing(object $book, object $period, string $hash): array
    {
        (new JournalAutomation($this->ledger))->assertCurrent($book, $period);
        $plan = $this->closing($book, $period);
        if ($this->ledger->differences($book, $period)?->exists() || $this->ledger->differences($book, $period, true)?->exists()
            || $book->regime === 'TT152' || ! $plan['lines'] || $plan['blocked'] || $plan['hash'] !== $hash ||
            strlen($plan['amount']) > 18 || $this->ledger->entries($period->id)->whereNull('posted_at')
                ->whereNull('discarded_at')->where('kind', '<>', 'closing')->exists()) {
            throw ValidationException::withMessages(['ledger' => 'Cần kiểm tra lại phát sinh, tài khoản và chứng từ chờ duyệt trước khi kết chuyển.']);
        }

        return $plan;
    }
}
