<?php

namespace Polirium\Modules\VnAccounting\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OpeningBalances
{
    public function __construct(private VietnamLedger $ledger)
    {
    }

    public static function approved(int $book): array
    {
        $items = DB::table('vn_openings')->where('book_id', $book)->where('status', 'approved')->value('items');

        return $items ? json_decode($items, true, 512, JSON_THROW_ON_ERROR) : [];
    }

    private function check(bool $ok, string $why): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['opening' => $why]);
        }
    }

    public function parse(string $input): array
    {
        $items = [];
        foreach (preg_split('/\R/u', trim($input)) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = array_map('trim', preg_split('/[;\t]/u', $line));
            $error = 'Dòng ' . ($i + 1) . ' cần tài khoản, dư Nợ, dư Có và đối tượng nếu có. Nhập số nguyên VND không có dấu phân cách.';
            $this->check(count($parts) >= 3 && count($parts) <= 4, $error);
            [$account,$dr,$cr]=$parts;
            $this->check(preg_match('/^[1-4][0-9]{2,15}$/D', $account) &&
                preg_match('/^[0-9]{0,18}$/D', $dr) && preg_match('/^[0-9]{0,18}$/D', $cr), $error);
            $dr = ltrim($dr, '0') ?: '0';
            $cr = ltrim($cr, '0') ?: '0';
            $this->check(($dr === '0') !== ($cr === '0'), $error);
            $partner = $parts[3] ?? '';
            $this->check(mb_strlen($partner) <= 180, $error);
            $this->check(! in_array(substr($account, 0, 3), ['131', '331'], true) || $partner !== '', 'Dòng ' . ($i + 1) . ' thiếu khách hàng hoặc nhà cung cấp.');
            $key = $account . '|' . $partner;
            $this->check(! isset($items[$key]), 'Trùng tài khoản và đối tượng ở dòng ' . ($i + 1) . '.');
            $items[$key]=['account' => $account, 'partner' => $partner, 'amount' => bcsub($dr, $cr, 0)];
        }

        return array_values($items);
    }

    private function carry(object $book): array
    {
        $previous = $this->ledger->book($book->branch_id, $book->year - 1);
        $this->check(
            $previous && $previous->regime === $book->regime && $previous->entity === $book->entity,
            'Cần sổ năm trước của cùng đơn vị và cùng chế độ.'
        );
        $this->check(
            DB::table('vn_periods')->where('book_id', $previous->id)->whereNotNull('closed_at')->count() === 12,
            'Phải khóa đủ 12 tháng của năm trước.'
        );
        $december=$this->ledger->period($previous, 12)->firstOrFail();
        $report=(new JournalReport($this->ledger))->forMonth($previous, $december, 'balance', null);
        $items=[];
        foreach ($report['positions'] as $position) {
            $amount = self::ending($position);
            if ($amount === '0') {
                continue;
            }
            $this->check($position['partner'] !== 'Chưa gắn đối tượng', 'Còn công nợ chưa gắn đối tượng. Hãy đối chiếu và nhập bảng đã duyệt.');
            $this->check((int)$position['account'][0] <= 4, 'Còn số dư tài khoản ' . $position['account'] . '. Hãy kiểm tra kết chuyển hoặc nhập số dư đã duyệt thủ công.');
            $items[]=['account' => $position['account'], 'partner' => $position['partner'], 'amount' => $amount];
        }

        return $items;
    }

    public static function ending(array $row): string
    {
        return bcsub(bcadd($row['opening'] ?? 0, $row['debit'] ?? 0, 0), $row['credit'] ?? 0, 0);
    }

    public static function trial(array $positions): array
    {
        $rows=[];
        $sum=array_fill_keys(['startDr', 'startCr', 'debit', 'credit', 'endDr', 'endCr'], '0');
        foreach ($positions as $p) {
            $code = $p['account'];
            $values=['debit' => $p['debit'] ?? '0', 'credit' => $p['credit'] ?? '0'];
            foreach (['start' => $p['opening'] ?? '0', 'end' => self::ending($p)] as $prefix => $amount) {
                $values[$prefix . 'Dr']=str_starts_with($amount, '-') ? '0' : $amount;
                $values[$prefix . 'Cr']=str_starts_with($amount, '-') ? substr($amount, 1) : '0';
            }
            foreach ($sum as $key => $total) {
                $rows[$code][$key]=bcadd($rows[$code][$key] ?? 0, $values[$key], 0);
                $sum[$key]=bcadd($total, $values[$key], 0);
            }
        }
        ksort($rows);

        return [$rows, $sum];
    }

    public function change(object $book, int $actor, string $action, array $data): void
    {
        DB::transaction(function () use ($book, $actor, $action, $data) {
            DB::table('vn_books')->where('id', $book->id)->lockForUpdate()->firstOrFail();
            $this->check($book->regime !== 'TT152', 'Số dư đối ứng chỉ dùng cho sổ doanh nghiệp.');
            $this->check(! DB::table('vn_periods')->where('book_id', $book->id)->whereNotNull('closed_at')->exists(), 'Năm đã có tháng khóa. Không thể thay đổi số dư.');
            $batches=DB::table('vn_openings')->where('book_id', $book->id);
            $pending=(clone $batches)->where('status', 'pending')->first();
            if (in_array($action, ['submit', 'carry'], true)) {
                $this->check(! $pending, 'Đã có bảng số dư chờ duyệt.');
                $items=$action === 'carry' ? $this->carry($book) : $this->parse($data['rows']);
                $this->check(count($items) > 0, 'Không có số dư để chuyển.');
                $diff='0';
                foreach ($items as $item) {
                    $diff=bcadd($diff, $item['amount'], 0);
                }
                $this->check($diff === '0', 'Tổng Nợ trừ tổng Có còn lệch ' . $diff . ' VND.');
                DB::table('vn_openings')->insert(['book_id' => $book->id, 'items' => json_encode($items, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'reason' => $action === 'carry' ? 'Chuyển từ sổ năm ' . ($book->year - 1) : $data['reason'],
                    'created_by' => $actor, 'created_at' => now(), 'status' => 'pending']);

                return;
            }
            $this->check($pending && $pending->id == (int)$data['batch'], 'Bảng số dư đã thay đổi.');
            $this->check(in_array($action, ['approve', 'reject'], true), 'Thao tác không hợp lệ.');
            $approve=$action === 'approve';
            if ($approve) {
                $this->check($pending->created_by != $actor, 'Cần người khác duyệt số dư đầu năm.');
                (clone $batches)->where('status','approved')->update(['status' => 'replaced']);
            }
            $batches->where('id',$pending->id)->update(['status' => $approve ? 'approved' : 'rejected', 'reviewed_by' => $actor, 'reviewed_at' => now()]);
        });
    }
}
