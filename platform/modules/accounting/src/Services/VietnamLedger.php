<?php

namespace Polirium\Modules\Accounting\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class VietnamLedger
{
    public const REGIMES = [
        'TT99' => 'Doanh nghiệp · TT99/2025',
        'TT133' => 'Doanh nghiệp nhỏ và vừa · TT133/2016',
        'TT152' => 'Hộ, cá nhân kinh doanh · TT152/2025',
    ];

    public const KINDS = [
        'sale' => 'Bán hàng',
        'purchase' => 'Mua hàng',
        'receipt' => 'Thu tiền',
        'expense' => 'Chi tiền',
        'other' => 'Nghiệp vụ khác',
    ];

    public function book(int $branch, int $year): ?object
    {
        return DB::table('vn_books')->where(['branch_id' => $branch, 'year' => $year])->first();
    }

    public function open(int $branch, int $year, string $entity, string $regime, int $actor): void
    {
        DB::transaction(function () use ($branch, $year, $entity, $regime, $actor) {
            $book = DB::table('vn_books')->insertGetId([
                'branch_id' => $branch, 'year' => $year, 'entity' => $entity,
                'regime' => $regime, 'created_by' => $actor, 'created_at' => now(),
            ]);
            foreach (range(1, 12) as $month) {
                DB::table('vn_periods')->insert(['book_id' => $book, 'month' => $month]);
            }
        });
    }

    public function period(object $book, int $month): Builder
    {
        return DB::table('vn_periods')->where(['book_id' => $book->id, 'month' => $month]);
    }

    public function entries(int $period): Builder
    {
        return DB::table('vn_entries')->where('period_id', $period);
    }

    private function check(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['ledger' => $message]);
        }
    }

    // All writes for a month use the same lock, including period close.
    public function change(object $book, int $month, int $actor, string $action, array $data): void
    {
        DB::transaction(function () use ($book, $month, $actor, $action, $data) {
            $period = $this->period($book, $month)->lockForUpdate()->firstOrFail();
            $this->check(! $period->closed_at, 'Tháng này đã khóa sổ.');
            $entries = $this->entries($period->id);
            if ($action === 'close') {
                $this->check(! $entries->whereNull('posted_at')->whereNull('discarded_at')->exists(), 'Còn chứng từ chờ duyệt.');
                $this->check($this->differences($book, $period)?->doesntExist() ?? false, 'Cần đối chiếu hóa đơn bán hàng trước khi khóa.');
                $this->period($book, $month)->update(['closed_at' => now(), 'closed_by' => $actor]);

                return;
            }

            if ($action === 'draft' || $action === 'reverse') {
                $this->check(substr($data['date'], 0, 7) === sprintf('%04d-%02d', $book->year, $month), 'Ngày ngoài kỳ đã chọn.');
                $row = [
                    'period_id' => $period->id, 'date' => $data['date'],
                    'reference' => $data['reference'], 'description' => $data['description'],
                    'created_by' => $actor, 'created_at' => now(),
                ];
                if ($action === 'reverse') {
                    $original = DB::table('vn_entries')
                        ->whereIn('period_id', DB::table('vn_periods')->select('id')->where('book_id', $book->id))
                        ->whereNotNull('posted_at')->whereNull('reversal_of')
                        ->where('id', $data['entry'])->lockForUpdate()->firstOrFail();
                    $this->check($original->date <= $row['date'], 'Ngày điều chỉnh phải từ ngày chứng từ gốc.');
                    $row += ['kind' => $original->kind, 'amount' => $original->amount,
                        'debit' => $original->credit, 'credit' => $original->debit, 'reversal_of' => $original->id];
                } else {
                    $row += ['kind' => $data['kind'], 'amount' => $data['amount']];
                    if ($book->regime !== 'TT152') {
                        $this->check(! empty($data['debit']) && ! empty($data['credit']) && $data['debit'] !== $data['credit'], 'Cần hai tài khoản khác nhau.');
                        $row += ['debit' => $data['debit'], 'credit' => $data['credit']];
                    }
                    if ($row['kind'] === 'sale') {
                        $sale = DB::table('product_payments')->where('branch_id', $book->branch_id)
                            ->where('status', 'success')->where('id', $data['sale_id'])->lockForUpdate()->firstOrFail();
                        $this->check(substr($sale->created_at, 0, 10) === $row['date'] && (string) $sale->value === (string) $row['amount'], 'Ngày hoặc số tiền không khớp hóa đơn.');
                        $row += ['sale_id' => $sale->id, 'active_sale_id' => $sale->id, 'sale_code' => $sale->code];
                    }
                }
                DB::table('vn_entries')->insert($row);

                return;
            }

            $entry = $entries->where('id', $data['entry'])->lockForUpdate()->firstOrFail();
            $this->check(! $entry->posted_at && ! $entry->discarded_at, 'Chứng từ đã xử lý.');
            if ($action === 'discard') {
                DB::table('vn_entries')->where('id', $entry->id)->update([
                    'discarded_at' => now(), 'discarded_by' => $actor, 'active_sale_id' => null, 'reversal_of' => null,
                ]);

                return;
            }
            $this->check($action === 'post' && $entry->created_by != $actor, 'Cần người khác duyệt ghi sổ.');
            if ($entry->reversal_of) {
                DB::table('vn_entries')->where('id', $entry->reversal_of)
                    ->where('period_id', $period->id)->update(['active_sale_id' => null]);
            }
            if ($entry->sale_id) {
                $this->check(DB::table('product_payments')->where([
                    'id' => $entry->sale_id, 'branch_id' => $book->branch_id, 'status' => 'success',
                    'value' => $entry->amount, 'code' => $entry->sale_code,
                ])->whereDate('created_at', $entry->date)->lockForUpdate()->first() !== null, 'Hóa đơn đã thay đổi.');
            }
            DB::table('vn_entries')->where('id', $entry->id)->update(['posted_at' => now(), 'posted_by' => $actor]);
        });
    }

    // Check both directions: missing entries and stale/cancelled source sales.
    public function differences(object $book, object $period): ?Builder
    {
        if (! Schema::hasTable('product_payments')) {
            return null;
        }

        $start = sprintf('%04d-%02d-01', $book->year, $period->month);
        $end = date('Y-m-d', strtotime($start . ' +1 month'));
        $sales = DB::table('product_payments')->where('branch_id', $book->branch_id)
            ->where('status', 'success')->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->where('value', '>', 0);
        $posted = $this->entries($period->id)->whereNotNull('posted_at')->whereNotNull('sale_id')
            ->whereNotExists(fn ($q) => $q->from('vn_entries as r')->whereColumn('r.reversal_of', 'vn_entries.id')
                ->where('r.period_id', $period->id)->whereNotNull('r.posted_at'));

        $missing = DB::query()->fromSub(clone $sales, 's')->leftJoinSub(clone $posted, 'e', 'e.sale_id', '=', 's.id')
            ->whereNull('e.id')->selectRaw('s.id, s.code, s.created_at as sold, s.value, null as recorded');
        $stale = DB::query()->fromSub($posted, 'e')->leftJoinSub($sales, 's', 'e.sale_id', '=', 's.id')
            ->where(fn ($q) => $q->whereNull('s.id')->orWhereColumn('s.value', '<>', 'e.amount')
                ->orWhereColumn('s.code', '<>', 'e.sale_code')->orWhereRaw('DATE(s.created_at) <> e.date'))
            ->selectRaw('e.sale_id as id, e.sale_code as code, e.date as sold, s.value, e.amount as recorded');

        return DB::query()->fromSub($missing->unionAll($stale), 'differences')->orderBy('id');
    }
}
