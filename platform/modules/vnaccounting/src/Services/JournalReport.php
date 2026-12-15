<?php

namespace Polirium\Modules\VnAccounting\Services;

use Illuminate\Support\Facades\DB;

final class JournalReport
{
    public const ACCOUNTS = [
        111 => 'Tiền mặt', 112 => 'Tiền gửi ngân hàng', 113 => 'Tiền đang chuyển',
        131 => 'Phải thu khách hàng', 133 => 'Thuế GTGT được khấu trừ', 138 => 'Phải thu khác',
        141 => 'Tạm ứng', 152 => 'Nguyên liệu, vật liệu', 153 => 'Công cụ, dụng cụ', 154 => 'Chi phí dở dang',
        155 => 'Thành phẩm', 156 => 'Hàng hóa', 157 => 'Hàng gửi đi bán', 211 => 'Tài sản cố định',
        214 => 'Hao mòn tài sản cố định', 242 => 'Chi phí trả trước', 331 => 'Phải trả người bán',
        333 => 'Thuế và các khoản phải nộp', 3331 => 'Thuế GTGT phải nộp', 33311 => 'Thuế GTGT đầu ra',
        3332 => 'Thuế tiêu thụ đặc biệt', 3334 => 'Thuế thu nhập doanh nghiệp', 3335 => 'Thuế thu nhập cá nhân',
        334 => 'Phải trả người lao động', 338 => 'Phải trả khác', 341 => 'Vay và nợ thuê tài chính',
        411 => 'Vốn đầu tư của chủ sở hữu', 421 => 'Lợi nhuận sau thuế chưa phân phối',
        511 => 'Doanh thu bán hàng và cung cấp dịch vụ', 515 => 'Doanh thu tài chính',
        632 => 'Giá vốn hàng bán', 635 => 'Chi phí tài chính', 642 => 'Chi phí quản lý',
        711 => 'Thu nhập khác', 811 => 'Chi phí khác', 821 => 'Chi phí thuế TNDN', 911 => 'Xác định kết quả kinh doanh',
    ];

    public function __construct(private VietnamLedger $ledger)
    {
    }

    public function forMonth(object $book, object $period, string $tab, ?string $account): array
    {
        $accounts = self::ACCOUNTS;
        if ($book->regime === 'TT99') {
            $accounts[641] = 'Chi phí bán hàng';
            $accounts[642] = 'Chi phí quản lý doanh nghiệp';
            $accounts[521] = 'Các khoản giảm trừ doanh thu';
        }
        $accounts = collect($accounts)->sortKeys()->all();
        $movements = [];
        $balances = [];
        $partners = [];
        $series = [];
        $cash = ['in' => '0', 'out' => '0'];
        $income = ['revenue' => '0', 'cost' => '0', 'expenses' => '0'];
        $posted = DB::table('vn_entries')->whereNotNull('posted_at')->whereIn(
            'period_id',
            DB::table('vn_periods')->select('id')->where('book_id', $book->id)->where('month', '<=', $period->month)
        );
        $running = '0';
        $opening = '0';
        $positions = [];
        $isCash = static fn ($code) => in_array(substr((string) $code, 0, 3), ['111', '112'], true);
        foreach (OpeningBalances::approved($book->id) as $item) {
            $code = $item['account'];
            $group = substr($code, 0, 3);
            $partner = in_array($group, ['131', '331'], true) ? $item['partner'] : '';
            $index = $code . '|' . $partner;
            $positions[$index]['account'] = $code;
            $positions[$index]['partner'] = $partner;
            $positions[$index]['opening'] = bcadd($positions[$index]['opening'] ?? 0, $item['amount'], 0);
            $balances[$code]['opening'] = bcadd($balances[$code]['opening'] ?? 0, $item['amount'], 0);
            if ($partner !== '') {
                $partners[$group][$partner]['opening'] = bcadd($partners[$group][$partner]['opening'] ?? 0, $item['amount'], 0);
            }
            if (($tab === 'cash' && ! $account && $isCash($code)) || $account === $code) {
                $opening = $running = bcadd($running, $item['amount'], 0);
            }
        }
        foreach ($this->ledger->lines($posted)->cursor() as $row) {
            $current = (int) substr($row->date, 5, 2) === (int) $period->month;
            $amount = (string) $row->amount;
            $debit = (string) $row->debit;
            $credit = (string) $row->credit;
            $hkd = $book->regime === 'TT152';
            $in = $hkd ? $row->kind === 'receipt' : $isCash($debit);
            $out = $hkd ? $row->kind === 'expense' : $isCash($credit);
            if ($hkd && $row->reversal_of) {
                [$in, $out] = [$out, $in];
            }
            if ($current && $in !== $out) {
                $side = $in ? 'in' : 'out';
                $day = (int) substr($row->date, 8);
                $cash[$side] = bcadd($cash[$side], $amount, 0);
                $series[$day][$side] = bcadd($series[$day][$side] ?? '0', $amount, 0);
            }
            foreach (['debit' => $debit, 'credit' => $credit] as $side => $code) {
                if ($code === '') {
                    continue;
                }
                $group = substr($code, 0, 3);
                $signed = $side === 'debit' ? $amount : '-' . $amount;
                $key = $current ? $side : 'opening';
                $party = in_array($group, ['131', '331'], true) ? ($row->partner ?: 'Chưa gắn đối tượng') : '';
                $index = $code . '|' . $party;
                $positions[$index]['account']=$code;
                $positions[$index]['partner']=$party;
                $positions[$index][$key]=bcadd($positions[$index][$key] ?? 0, $current ? $amount : $signed, 0);
                $balances[$code][$key] = bcadd($balances[$code][$key] ?? '0', $current ? $amount : $signed, 0);
                if (in_array($group, ['131', '331'], true)) {
                    $partner = $row->partner ?: 'Chưa gắn đối tượng';
                    $partners[$group][$partner][$key] = bcadd($partners[$group][$partner][$key] ?? '0', $current ? $amount : $signed, 0);
                }
                if ($current && $row->kind !== 'closing' && $debit !== '911' && $credit !== '911') {
                    if (in_array($group, ['511', '521'], true)) {
                        $income['revenue'] = bcsub($income['revenue'], $signed, 0);
                    } elseif ($group === '632') {
                        $income['cost'] = bcadd($income['cost'], $signed, 0);
                    } elseif (in_array($group, ['641', '642'], true)) {
                        $income['expenses'] = bcadd($income['expenses'], $signed, 0);
                    }
                }
            }
            $matchIn = $tab === 'cash' && ! $account ? $in : $account && $debit === $account;
            $matchOut = $tab === 'cash' && ! $account ? $out : $account && $credit === $account;
            if ($matchIn !== $matchOut) {
                $running = bcadd($running, $matchIn ? $amount : '-' . $amount, 0);
                if (! $current) {
                    $opening = $running;
                } else {
                    $movements[] = [$row, $matchIn, $running];
                }
            }
        }
        ksort($balances);

        return compact('positions', 'balances', 'partners', 'series', 'cash', 'income', 'opening', 'running', 'movements', 'accounts');
    }
}
